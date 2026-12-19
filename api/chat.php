<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/pdf_search.php';
require_once __DIR__ . '/../includes/ai_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$input    = json_decode(file_get_contents('php://input'), true) ?? [];
$question = trim($input['question'] ?? '');
$pdfScope = trim($input['pdf_scope'] ?? 'all');

if ($question === '') {
    jsonResponse(['success' => false, 'error' => 'Pertanyaan tidak boleh kosong.'], 400);
}

$chunks = searchRelevantChunks($question, $pdfScope, MAX_BOT_CHUNKS);
if (empty($chunks)) {
    jsonResponse([
        'success' => true,
        'answer'  => 'Maaf, saya tidak menemukan informasi yang cocok di dalam file PDF yang tersimpan di database. Coba gunakan kata kunci lain yang lebih spesifik sesuai isi PDF.',
        'sources' => []
    ]);
}

$contextText = formatChunksForPrompt($chunks, 2400);

$prompt = <<<PROMPT
Kamu adalah asisten AI cerdas yang HANYA boleh menjawab berdasarkan kutipan dokumen PDF di bawah ini.
Aturan ketat:
1. Jawab pertanyaan pengguna dengan bahasa Indonesia yang jelas, terstruktur, dan akurat.
2. DILARANG mengarang fakta di luar konteks PDF yang diberikan. Jika informasi tidak cukup, katakan jujur bagian mana yang tidak ditemukan.
3. Di dalam jawaban, sebutkan sumber file dan nomor halaman setiap kali mengutip fakta (contoh: [NamaFile.pdf, Hal. 45]).

=== KONTEN REFERENSI DARI PDF ===
{$contextText}

=== PERTANYAAN PENGGUNA ===
{$question}
PROMPT;

$aiRes = callGeminiAPI($prompt, false, 0.3);
if (!$aiRes['success']) {
    jsonResponse(['success' => false, 'error' => $aiRes['error']], 500);
}

$sources = array_map(function ($c) {
    return [
        'filename' => $c['filename'],
        'page'     => (int)$c['page_number'],
        'snippet'  => mb_substr(trim($c['content']), 0, 180) . '...'
    ];
}, $chunks);

// Simpan riwayat chat ke SQL
$pdo = getDB();
$stmt = $pdo->prepare("
    INSERT INTO bot_history (pdf_scope, user_question, bot_answer, sources_json)
    VALUES (?, ?, ?, ?)
");
$stmt->execute([
    $pdfScope,
    $question,
    $aiRes['text'],
    json_encode($sources, JSON_UNESCAPED_UNICODE)
]);

jsonResponse([
    'success' => true,
    'answer'  => $aiRes['text'],
    'sources' => $sources
]);
