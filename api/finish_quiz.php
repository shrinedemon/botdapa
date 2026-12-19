<?php
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$input     = json_decode(file_get_contents('php://input'), true) ?? [];
$sessionId = (int)($input['session_id'] ?? 0);

if ($sessionId <= 0) {
    jsonResponse(['success' => false, 'error' => 'Session ID tidak valid.'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare("SELECT * FROM quiz_sessions WHERE id = ?");
$stmt->execute([$sessionId]);
$session = $stmt->fetch();

if (!$session) {
    jsonResponse(['success' => false, 'error' => 'Sesi kuis tidak ditemukan.'], 404);
}

$total   = max(1, (int)$session['total_questions']);
$correct = (int)$session['correct_count'];
$acc     = round(($correct / $total) * 100);

// Tentukan Rank Game berdasarkan akurasi
if ($acc >= 90) {
    $rank = 'S - Grandmaster';
} elseif ($acc >= 75) {
    $rank = 'A - Expert';
} elseif ($acc >= 60) {
    $rank = 'B - Scholar';
} elseif ($acc >= 40) {
    $rank = 'C - Explorer';
} else {
    $rank = 'D - Rookie';
}

$upd = $pdo->prepare("
    UPDATE quiz_sessions
    SET status = 'finished', rank_grade = ?, finished_at = NOW()
    WHERE id = ?
");
$upd->execute([$rank, $sessionId]);

// Ambil seluruh detail soal & referensi asli PDF untuk layar review akhir
$qStmt = $pdo->prepare("
    SELECT
        question_number, question_text,
        option_a, option_b, option_c, option_d, option_e,
        correct_option, user_option, is_correct,
        explanation, source_quote, source_file, source_page
    FROM quiz_questions
    WHERE session_id = ?
    ORDER BY question_number ASC
");
$qStmt->execute([$sessionId]);
$questions = $qStmt->fetchAll();

$review = array_map(function ($row) {
    $opts = [
        'A' => $row['option_a'],
        'B' => $row['option_b'],
        'C' => $row['option_c'],
        'D' => $row['option_d'],
        'E' => $row['option_e'] ?? '',
    ];
    $userText = ($row['user_option'] === '-') ? '(Lihat Jawaban)' : ($opts[$row['user_option']] ?? '-');
    return [
        'question_number' => (int)$row['question_number'],
        'question_text'   => $row['question_text'],
        'user_option'     => $row['user_option'],
        'user_text'       => $userText,
        'correct_option'  => $row['correct_option'],
        'correct_text'    => $opts[$row['correct_option']] ?? '-',
        'is_correct'      => (bool)$row['is_correct'],
        'explanation'     => $row['explanation'],
        'source_quote'    => $row['source_quote'],
        'source_file'     => $row['source_file'],
        'source_page'     => (int)$row['source_page']
    ];
}, $questions);

jsonResponse([
    'success' => true,
    'summary' => [
        'player_name'     => $session['player_name'],
        'total_questions' => $total,
        'correct_count'   => $correct,
        'wrong_count'     => $total - $correct,
        'accuracy'        => $acc,
        'score'           => (int)$session['score'],
        'max_streak'      => (int)$session['max_streak'],
        'rank_grade'      => $rank,
        'difficulty'      => $session['difficulty']
    ],
    'review' => $review
]);
