<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/learn_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$token = trim((string)($_GET['session_token'] ?? ''));
if ($token === '') {
    jsonResponse(['success' => false, 'error' => 'session_token wajib diisi.'], 400);
}

$pdo = getDB();

try {
    $stmtSess = $pdo->prepare("SELECT * FROM learn_sessions WHERE session_token = :token LIMIT 1");
    $stmtSess->execute([':token' => $token]);
    $session = $stmtSess->fetch();

    if (!$session) {
        jsonResponse(['success' => false, 'error' => 'Sesi belajar tidak ditemukan.'], 404);
    }

    $sessionId   = (int)$session['id'];
    $currentStep = (int)$session['current_step'];
    $totalSteps  = (int)$session['total_steps'];

    if ($session['status'] === 'completed') {
        $stmtAll = $pdo->prepare(
            "SELECT subtopic_title, checkpoint_answered, checkpoint_correct
             FROM learn_progress WHERE session_id = :sid ORDER BY step_number ASC"
        );
        $stmtAll->execute([':sid' => $sessionId]);
        $rows = $stmtAll->fetchAll();

        $covered = [];
        $correct = 0;
        $answered = 0;
        foreach ($rows as $r) {
            $covered[] = $r['subtopic_title'];
            if ((int)$r['checkpoint_answered'] === 1) {
                $answered++;
                if ((int)$r['checkpoint_correct'] === 1) {
                    $correct++;
                }
            }
        }
        $accuracy = $answered > 0 ? round(($correct / $answered) * 100) : 0;

        jsonResponse([
            'success' => true,
            'data'    => [
                'completed'         => true,
                'session_token'     => $token,
                'topic'             => $session['topic'],
                'total_steps'       => $totalSteps,
                'total_xp'          => (int)$session['xp_earned'],
                'accuracy'          => $accuracy,
                'correct_count'     => $correct,
                'answered_count'    => $answered,
                'covered_subtopics' => $covered,
            ]
        ]);
    }

    $stmtStep = $pdo->prepare(
        "SELECT lesson_json, checkpoint_answered, checkpoint_correct
         FROM learn_progress
         WHERE session_id = :sid AND step_number = :step
         LIMIT 1"
    );
    $stmtStep->execute([
        ':sid'  => $sessionId,
        ':step' => $currentStep,
    ]);
    $prog = $stmtStep->fetch();

    if (!$prog) {
        jsonResponse(['success' => false, 'error' => 'Data step tidak ditemukan.'], 404);
    }

    $lesson = json_decode($prog['lesson_json'], true);
    $isAnswered = ((int)$prog['checkpoint_answered'] === 1);

    $payloadLesson = $isAnswered ? $lesson : sanitizeLessonForClient($lesson);

    jsonResponse([
        'success' => true,
        'data'    => [
            'completed'           => false,
            'session_token'       => $token,
            'topic'               => $session['topic'],
            'document_id'         => $session['document_id'] !== null ? (int)$session['document_id'] : null,
            'current_step'        => $currentStep,
            'total_steps'         => $totalSteps,
            'xp_earned'           => (int)$session['xp_earned'],
            'checkpoint_answered' => $isAnswered,
            'checkpoint_correct'  => $prog['checkpoint_correct'] !== null ? ((int)$prog['checkpoint_correct'] === 1) : null,
            'lesson'              => $payloadLesson,
        ]
    ]);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'Server error: ' . $e->getMessage()], 500);
}
