<?php
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$input         = json_decode(file_get_contents('php://input'), true) ?? [];
$sessionId     = (int)($input['session_id'] ?? 0);
$questionId    = (int)($input['question_id'] ?? 0);
$rawSelected   = $input['selected_option'] ?? '';
$selected      = is_string($rawSelected) ? strtoupper(trim($rawSelected)) : '';
$currentStreak = max(0, (int)($input['current_streak'] ?? 0));

if ($sessionId <= 0 || $questionId <= 0 || !in_array($selected, ['A', 'B', 'C', 'D', 'E', 'PEEK'], true)) {
    jsonResponse(['success' => false, 'error' => 'Parameter jawaban tidak valid.'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare("
    SELECT q.*, s.difficulty
    FROM quiz_questions q
    INNER JOIN quiz_sessions s ON s.id = q.session_id
    WHERE q.id = ? AND q.session_id = ?
");
$stmt->execute([$questionId, $sessionId]);
$q = $stmt->fetch();

if (!$q) {
    jsonResponse(['success' => false, 'error' => 'Soal tidak ditemukan.'], 404);
}

// Mode intip kunci jawaban (PEEK): jangan kunci soal di DB agar user tetap bisa klik opsi jawaban
if ($selected === 'PEEK') {
    $optMap = [
        'A' => $q['option_a'],
        'B' => $q['option_b'],
        'C' => $q['option_c'],
        'D' => $q['option_d'],
        'E' => $q['option_e'] ?? '',
    ];
    jsonResponse([
        'success'        => true,
        'peek_only'      => true,
        'correct_option' => $q['correct_option'],
        'correct_text'   => $optMap[$q['correct_option']] ?? '',
    ]);
}

// Cegah menjawab ulang soal yang sama
if ($q['user_option'] !== null) {
    $optMap = [
        'A' => $q['option_a'],
        'B' => $q['option_b'],
        'C' => $q['option_c'],
        'D' => $q['option_d'],
        'E' => $q['option_e'] ?? '',
    ];
    $sp = (int)$q['source_page'];
    $pembImg = (stripos((string)$q['source_file'], 'TIU') !== false && $sp >= 413 && $sp <= 544)
        ? sprintf('uploads/pages/tiu_p-%03d.png', $sp + 1)
        : '';
    jsonResponse([
        'success'              => true,
        'already_answered'     => true,
        'is_correct'           => (bool)$q['is_correct'],
        'correct_option'       => $q['correct_option'],
        'correct_text'         => $optMap[$q['correct_option']] ?? '',
        'points_earned'        => 0,
        'new_streak'           => $currentStreak,
        'explanation'          => $q['explanation'],
        'source_quote'         => $q['source_quote'],
        'source_file'          => $q['source_file'],
        'source_page'          => $sp,
        'pembahasan_image_url' => $pembImg
    ]);
}

$isCorrect = ($selected === $q['correct_option']);
$newStreak = $isCorrect ? ($currentStreak + 1) : 0;

// Sistem poin game: 100 poin dasar (150 jika Hard) + bonus combo streak
$basePoint    = ($q['difficulty'] === 'hard') ? 150 : 100;
$comboBonus   = $isCorrect ? (($newStreak - 1) * 25) : 0;
$pointsEarned = $isCorrect ? ($basePoint + $comboBonus) : 0;

$pdo->beginTransaction();
try {
    $updQ = $pdo->prepare("
        UPDATE quiz_questions
        SET user_option = ?, is_correct = ?, answered_at = NOW()
        WHERE id = ?
    ");
    $dbOption = ($selected === 'PEEK') ? '-' : $selected;
    $updQ->execute([$dbOption, $isCorrect ? 1 : 0, $questionId]);

    $updS = $pdo->prepare("
        UPDATE quiz_sessions
        SET correct_count = correct_count + ?,
            score = score + ?,
            max_streak = GREATEST(max_streak, ?)
        WHERE id = ?
    ");
    $updS->execute([$isCorrect ? 1 : 0, $pointsEarned, $newStreak, $sessionId]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => 'Gagal menyimpan jawaban: ' . $e->getMessage()], 500);
}

$optMap = [
    'A' => $q['option_a'],
    'B' => $q['option_b'],
    'C' => $q['option_c'],
    'D' => $q['option_d'],
    'E' => $q['option_e'] ?? '',
];

$sp = (int)$q['source_page'];
$pembImg = (stripos((string)$q['source_file'], 'TIU') !== false && $sp >= 413 && $sp <= 544)
    ? sprintf('uploads/pages/tiu_p-%03d.png', $sp + 1)
    : '';

jsonResponse([
    'success'              => true,
    'is_correct'           => $isCorrect,
    'correct_option'       => $q['correct_option'],
    'correct_text'         => $optMap[$q['correct_option']] ?? '',
    'points_earned'        => $pointsEarned,
    'combo_bonus'          => $comboBonus,
    'new_streak'           => $newStreak,
    'explanation'          => $q['explanation'],
    'source_quote'         => $q['source_quote'],
    'source_file'          => $q['source_file'],
    'source_page'          => $sp,
    'pembahasan_image_url' => $pembImg
]);
