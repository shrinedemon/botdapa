<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/pdf_search.php';
require_once __DIR__ . '/../includes/ai_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$input       = json_decode(file_get_contents('php://input'), true) ?? [];
$playerName  = trim($input['player_name'] ?? 'Pemain');
$numQuest    = (int)($input['num_questions'] ?? 5);
$pdfScope    = trim($input['pdf_scope'] ?? 'all');
$topicFilter = trim($input['topic_filter'] ?? '');
$difficulty  = ($input['difficulty'] ?? 'normal') === 'hard' ? 'hard' : 'normal';
$focusMode   = trim($input['focus_mode'] ?? 'all');

if ($playerName === '') {
    $playerName = 'Pemain';
}
$playerName = mb_substr($playerName, 0, 60);
$numQuest   = max(1, min(10, $numQuest));

// Ambil materi dari 2 PDF di SQL
$chunkSampleCount = min(MAX_QUIZ_CONTEXT_CHUNKS, max(4, $numQuest + 2));
$chunks = sampleChunksForQuiz($pdfScope, $topicFilter, $chunkSampleCount);

if (empty($chunks)) {
    jsonResponse([
        'success' => false,
        'error'   => 'Database PDF masih kosong! Jalankan run_import_pdf.bat (atau php cli/seed_demo.php untuk uji coba) terlebih dahulu.'
    ], 400);
}

$contextText = formatChunksForPrompt($chunks, 2000);
$diffInstruction = $difficulty === 'hard'
    ? 'Buat pertanyaan tingkat SULIT (analitis, detail spesifik, pengecoh pilihan ganda sangat mirip dan menantang).'
    : 'Buat pertanyaan tingkat NORMAL (pemahaman konsep utama, jelas, dan informatif).';
$focusInstruction = ($focusMode === 'syntax')
    ? "\nFOKUS KHUSUS SINTAKS: Buat pertanyaan yang HANYA menanyakan tentang sintaks kode, fungsi, variabel, parameter, query, atau cara kerja potongan kode yang ada di dalam dokumen."
    : '';

$prompt = <<<PROMPT
Kamu adalah pembuat soal kuis game edukatif profesional berbasis dokumen PDF.
Buat TEPAT {$numQuest} soal pilihan ganda (A, B, C, D, E) yang 100% bersumber dari teks PDF di bawah ini.

Aturan wajib:
1. {$diffInstruction}{$focusInstruction}
2. Gunakan Bahasa Indonesia yang baik dan enak dibaca. Jika soal memiliki poin bernomor (seperti 1), 2), 3) atau (1), (2), (3)), pisahkan setiap poin ke baris baru (\n) agar rapi dan mudah dibaca (kecuali "ayat (3)").
3. SOAL HARUS LENGKAP & MANDIRI (SELF-CONTAINED):
   - Jika di PDF sudah terdapat soal latihan lengkap (beserta premis/syarat/angka/kasus), ambil atau adaptasi langsung soal tersebut secara utuh.
   - DILARANG KERAS mengarang atau menyingkat syarat soal dengan frasa menggantung seperti "dengan ketentuan tertentu", "berdasarkan ilustrasi di atas", "berdasarkan gambar/tabel berikut", atau "sesuai langkah pembahasan".
   - Semua premis, aturan posisi, angka, syarat logika, atau data kasus yang dibutuhkan untuk menjawab WAJIB ditulis lengkap di dalam teks "question" agar pembaca bisa menjawab tanpa melihat halaman PDF.
   - Jika suatu bagian PDF hanya berisi gambar/diagram yang teks syaratnya tidak terbaca lengkap di teks, JANGAN jadikan soal; pilih materi atau soal lain dari teks PDF yang informasinya lengkap.
4. KHUSUS SOAL TKP (Tes Karakteristik Pribadi): jika soal berasal dari materi TKP, WAJIB awali teks "question" dengan keterangan aspek/bab-nya dalam tanda kurung siku, misalnya: "[Pelayanan Publik] ...", "[Jejaring Kerja] ...", "[Sosial Budaya] ...", "[TIK] ...", "[Profesionalisme] ...", atau "[Anti Radikalisme] ...".
5. Setiap soal HARUS menyertakan kutipan kalimat asli singkat dari PDF (source_quote), nama file persis sesuai header SUMBER (source_file), dan nomor halaman persis sesuai header HALAMAN (source_page).
6. Kunci jawaban (correct_option) hanya boleh huruf kapital: "A", "B", "C", "D", atau "E". Variasikan posisi kunci jawaban agar acak.
7. Keluarkan HANYA JSON valid dengan struktur persis berikut:
{
  "study_note": "Ringkasan materi singkat (2-4 kalimat) langsung dari teks PDF sesuai topik/bab yang dipilih sebagai pembelajaran sebelum menjawab soal.",
  "questions": [
    {
      "question": "Teks pertanyaan?",
      "options": {
        "A": "Pilihan A",
        "B": "Pilihan B",
        "C": "Pilihan C",
        "D": "Pilihan D",
        "E": "Pilihan E"
      },
      "correct_option": "B",
      "explanation": "Penjelasan singkat mengapa jawaban ini benar berdasarkan PDF.",
      "source_quote": "Kutipan kalimat asli dari PDF yang membuktikan jawaban.",
      "source_file": "NamaFile.pdf",
      "source_page": 12
    }
  ]
}

=== SUMBER MATERI PDF ===
{$contextText}
PROMPT;

$aiRes = callGeminiAPI($prompt, true, 0.5);
if (!$aiRes['success']) {
    jsonResponse(['success' => false, 'error' => $aiRes['error']], 500);
}

$questionsData = $aiRes['data']['questions'] ?? [];
if (!is_array($questionsData) || empty($questionsData)) {
    jsonResponse(['success' => false, 'error' => 'AI tidak mengembalikan daftar soal yang valid. Coba ulangi.'], 500);
}

// Batasi tepat sesuai permintaan
$questionsData = array_slice($questionsData, 0, $numQuest);

$pdo = getDB();
$pdo->beginTransaction();

try {
    $stmtSession = $pdo->prepare("
        INSERT INTO quiz_sessions (player_name, pdf_scope, topic_filter, difficulty, total_questions)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmtSession->execute([
        $playerName,
        $pdfScope,
        $topicFilter !== '' ? $topicFilter : null,
        $difficulty,
        count($questionsData)
    ]);
    $sessionId = (int)$pdo->lastInsertId();

    $stmtQ = $pdo->prepare("
        INSERT INTO quiz_questions (
            session_id, question_number, question_text,
            option_a, option_b, option_c, option_d, option_e,
            correct_option, explanation, source_quote, source_file, source_page
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $clientQuestions = [];
    $qNum = 1;

    foreach ($questionsData as $q) {
        $opts = $q['options'] ?? [];
        $correct = strtoupper(trim($q['correct_option'] ?? 'A'));
        if (!in_array($correct, ['A', 'B', 'C', 'D', 'E'], true)) {
            $correct = 'A';
        }

        $qText = trim($q['question'] ?? 'Pertanyaan tidak tersedia');
        $optA  = trim($opts['A'] ?? '-');
        $optB  = trim($opts['B'] ?? '-');
        $optC  = trim($opts['C'] ?? '-');
        $optD  = trim($opts['D'] ?? '-');
        $optE  = trim($opts['E'] ?? '-');
        $expl  = trim($q['explanation'] ?? '');
        $quote = trim($q['source_quote'] ?? '');
        $sFile = trim($q['source_file'] ?? ($chunks[0]['filename'] ?? 'Dokumen.pdf'));
        $sPage = max(1, (int)($q['source_page'] ?? ($chunks[0]['page_number'] ?? 1)));

        $stmtQ->execute([
            $sessionId, $qNum, $qText,
            $optA, $optB, $optC, $optD, $optE,
            $correct, $expl, $quote, $sFile, $sPage
        ]);
        $qId = (int)$pdo->lastInsertId();

        // Kirim ke frontend TANPA kunci jawaban agar tidak bisa dicurangi via Inspect Element
        $clientQuestions[] = [
            'id'              => $qId,
            'question_number' => $qNum,
            'question_text'   => $qText,
            'source_file'     => $srcFile,
            'source_page'     => $srcPage,
            'options'         => [
                'A' => $optA,
                'B' => $optB,
                'C' => $optC,
                'D' => $optD,
                'E' => $optE
            ]
        ];
        $qNum++;
    }

    $pdo->commit();

    jsonResponse([
        'success'         => true,
        'session_id'      => $sessionId,
        'study_note'      => trim($aiRes['data']['study_note'] ?? ''),
        'player_name'     => $playerName,
        'total_questions' => count($clientQuestions),
        'difficulty'      => $difficulty,
        'questions'       => $clientQuestions
    ]);
} catch (Throwable $e) {
    $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => 'Gagal menyimpan sesi kuis: ' . $e->getMessage()], 500);
}
