<?php
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    jsonResponse(['success' => false, 'error' => 'Invalid JSON body'], 400);
}

$token = trim((string)($input['session_token'] ?? ''));
$stepNumber = (int)($input['step_number'] ?? 0);
$rawSelected = $input['selected_option'] ?? '';
$selected = is_string($rawSelected) ? strtoupper(trim($rawSelected)) : '';

if ($token === '' || $stepNumber < 1 || !in_array($selected, ['A', 'B', 'C', 'D', 'E', 'PEEK'], true)) {
    jsonResponse(['success' => false, 'error' => 'Parameter checkpoint tidak valid.'], 400);
}

$pdo = getDB();

try {
    $stmt = $pdo->prepare(
        "SELECT s.id AS session_id, s.xp_earned, p.id AS progress_id, p.lesson_json, p.checkpoint_answered, p.checkpoint_correct
         FROM learn_sessions s
         INNER JOIN learn_progress p ON p.session_id = s.id AND p.step_number = :step
         WHERE s.session_token = :token
         LIMIT 1"
    );
    $stmt->execute([
        ':token' => $token,
        ':step'  => $stepNumber,
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        jsonResponse(['success' => false, 'error' => 'Sesi atau step belajar tidak ditemukan.'], 404);
    }

    $lesson = json_decode($row['lesson_json'], true);
    $correctOption = strtoupper(trim((string)($lesson['checkpoint']['correct_option'] ?? '')));
    $explanation   = (string)($lesson['checkpoint']['explanation'] ?? '');

    if ($selected === 'PEEK') {
        jsonResponse([
            'success' => true,
            'data'    => [
                'peek_only'      => true,
                'correct_option' => $correctOption,
                'explanation'    => $explanation,
            ]
        ]);
    }

    $isCorrect     = ($selected === $correctOption);

    $xpAwarded = 0;
    $totalXp   = (int)$row['xp_earned'];

    if ((int)$row['checkpoint_answered'] === 0) {
        $xpAwarded = ($selected === 'PEEK') ? 0 : ($isCorrect ? 25 : 10);
        $totalXp  += $xpAwarded;

        $pdo->beginTransaction();
        $updProg = $pdo->prepare(
            "UPDATE learn_progress
             SET checkpoint_answered = 1, checkpoint_correct = :correct
             WHERE id = :pid"
        );
        $updProg->execute([
            ':correct' => $isCorrect ? 1 : 0,
            ':pid'     => $row['progress_id'],
        ]);

        $updSess = $pdo->prepare(
            "UPDATE learn_sessions SET xp_earned = :xp WHERE id = :sid"
        );
        $updSess->execute([
            ':xp'  => $totalXp,
            ':sid' => $row['session_id'],
        ]);
        $pdo->commit();
    }

    jsonResponse([
        'success' => true,
        'data'    => [
            'is_correct'     => $isCorrect,
            'correct_option' => $correctOption,
            'explanation'    => $explanation,
            'xp_awarded'     => $xpAwarded,
            'total_xp'       => $totalXp,
        ]
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['success' => false, 'error' => 'Server error: ' . $e->getMessage()], 500);
}
