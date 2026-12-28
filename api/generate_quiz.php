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

// Ambil materi dari PDF atau Bank Soal Figural bergambar (PNG)
$figuralBankPath = dirname(__DIR__) . '/database/figural_bank.json';
$cleanFilter = trim(preg_replace('/^\[(TIU|TKP|TWK|PDF)\]\s*/iu', '', $topicFilter));
$isFiguralTopic = ($focusMode !== 'syntax') && (bool)preg_match(
    '/\b(figural|F[123](?:\.|\s|\||$)|serial\s+figural|analogi\s+figural|penalaran\s+matriks|ketidaksamaan\s+figural)\b/iu',
    $cleanFilter
);

// Jika user memilih TIU tanpa filter topik spesifik, berikan peluang ~28% keluar soal Figural bergambar asli
if (!$isFiguralTopic && $cleanFilter === '' && $focusMode !== 'syntax' && ctype_digit($pdfScope)) {
    $pdoCheck = getDB();
    $stDoc = $pdoCheck->prepare("SELECT filename FROM pdf_documents WHERE id = ? LIMIT 1");
    $stDoc->execute([(int)$pdfScope]);
    $docFn = (string)($stDoc->fetchColumn() ?: '');
    if (stripos($docFn, 'TIU') !== false && mt_rand(1, 100) <= 28) {
        $isFiguralTopic = true;
    }
}

if ($isFiguralTopic && file_exists($figuralBankPath)) {
    $bankAll = json_decode((string)file_get_contents($figuralBankPath), true);
    if (is_array($bankAll) && !empty($bankAll)) {
        // Filter bank sesuai subbab/kode jika user memilih F1, F2, F3, atau kode spesifik
        $filteredBank = $bankAll;
        if (preg_match('/\b(F[123]\.T\d+\.Var\d+)\b/i', $cleanFilter, $mCode)) {
            $targetCode = strtoupper($mCode[1]);
            $filteredBank = array_values(array_filter($bankAll, fn($it) => strtoupper($it['code']) === $targetCode));
        } elseif (preg_match('/\b(F[123]\.T\d+)\b/i', $cleanFilter, $mTipe)) {
            $targetTipe = strtoupper($mTipe[1]) . '.';
            $filteredBank = array_values(array_filter($bankAll, fn($it) => stripos($it['code'], $targetTipe) === 0));
        } elseif (preg_match('/\bF1\b|serial\s+figural/iu', $cleanFilter)) {
            $filteredBank = array_values(array_filter($bankAll, fn($it) => stripos($it['code'], 'F1.') === 0));
        } elseif (preg_match('/\bF2\b|analogi\s+figural/iu', $cleanFilter)) {
            $filteredBank = array_values(array_filter($bankAll, fn($it) => stripos($it['code'], 'F2.') === 0));
        } elseif (preg_match('/\bF3\b|penalaran\s+matriks|ketidaksamaan\s+figural/iu', $cleanFilter)) {
            $filteredBank = array_values(array_filter($bankAll, fn($it) => stripos($it['code'], 'F3.') === 0));
        }
        if (empty($filteredBank)) {
            $filteredBank = $bankAll;
        }

        // Lacak soal Figural yang sudah keluar agar tidak berulang sampai seluruh soal habis
        $stateFile = dirname(__DIR__) . '/uploads/quiz_rotation_state.json';
        $rotState = ['used_figural' => []];
        if (file_exists($stateFile)) {
            $dec = json_decode((string)@file_get_contents($stateFile), true);
            if (is_array($dec)) {
                $rotState = array_merge($rotState, $dec);
            }
        }
        $usedCodes = is_array($rotState['used_figural'] ?? null) ? $rotState['used_figural'] : [];
        $candidates = array_values(array_filter($filteredBank, fn($it) => !in_array($it['code'], $usedCodes, true)));
        if (empty($candidates)) {
            // Reset hanya kode yang termasuk di filter ini
            $filterCodes = array_map(fn($it) => $it['code'], $filteredBank);
            $usedCodes = array_values(array_diff($usedCodes, $filterCodes));
            $candidates = $filteredBank;
        }

        shuffle($candidates);
        $pickedItems = array_slice($candidates, 0, $numQuest);
        foreach ($pickedItems as $pi) {
            $usedCodes[] = $pi['code'];
        }
        $rotState['used_figural'] = array_values(array_unique($usedCodes));
        @file_put_contents($stateFile, json_encode($rotState));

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
                $topicFilter !== '' ? $topicFilter : '[TIU] BAB III | Figural',
                $difficulty,
                count($pickedItems)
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
            foreach ($pickedItems as $it) {
                $opts = $it['options'];
                $sFile = $it['source_file'] ?? 'TIU 2026 by Hansu Draft 23.pdf';
                $sPage = (int)($it['source_page'] ?? 415);
                $stmtQ->execute([
                    $sessionId, $qNum, $it['question'],
                    $opts['A'], $opts['B'], $opts['C'], $opts['D'], $opts['E'],
                    $it['correct_option'], $it['explanation'], $it['source_quote'],
                    $sFile, $sPage
                ]);
                $qId = (int)$pdo->lastInsertId();

                $clientQuestions[] = [
                    'id'              => $qId,
                    'question_number' => $qNum,
                    'question_text'   => $it['question'],
                    'is_figural'      => true,
                    'image_url'       => sprintf('uploads/pages/tiu_p-%03d.png', $sPage),
                    'source_file'     => $sFile,
                    'source_page'     => $sPage,
                    'options'         => $opts
                ];
                $qNum++;
            }

            $pdo->commit();
            jsonResponse([
                'success'         => true,
                'session_id'      => $sessionId,
                'study_note'      => $pickedItems[0]['study_note'] ?? '',
                'player_name'     => $playerName,
                'total_questions' => count($clientQuestions),
                'questions'       => $clientQuestions
            ]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'error' => 'Gagal menyimpan sesi Figural: ' . $e->getMessage()], 500);
        }
    }
}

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
            'source_file'     => $sFile,
            'source_page'     => $sPage,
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
