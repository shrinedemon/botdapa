<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/learn_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    jsonResponse(['success' => false, 'error' => 'Invalid JSON body'], 400);
}

$token = trim((string)($input['session_token'] ?? ''));
$preferredSubtopic = isset($input['preferred_subtopic']) ? trim((string)$input['preferred_subtopic']) : '';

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

    // Load all previous progress for anti-repetition & completion summary
    $stmtAll = $pdo->prepare(
        "SELECT step_number, subtopic_title, chunk_ids_json, checkpoint_answered, checkpoint_correct
         FROM learn_progress
         WHERE session_id = :sid
         ORDER BY step_number ASC"
    );
    $stmtAll->execute([':sid' => $sessionId]);
    $allProgress = $stmtAll->fetchAll();

    $usedChunkIds = [];
    $coveredSubtopics = [];
    $correctCount = 0;
    $answeredCount = 0;

    foreach ($allProgress as $p) {
        $coveredSubtopics[] = $p['subtopic_title'];
        $cids = json_decode($p['chunk_ids_json'], true);
        if (is_array($cids)) {
            $usedChunkIds = array_merge($usedChunkIds, $cids);
        }
        if ((int)$p['checkpoint_answered'] === 1) {
            $answeredCount++;
            if ((int)$p['checkpoint_correct'] === 1) {
                $correctCount++;
            }
        }
    }

    // If session reached final step, mark completed and return summary
    if ($currentStep >= $totalSteps || $session['status'] === 'completed') {
        $updDone = $pdo->prepare("UPDATE learn_sessions SET status = 'completed' WHERE id = :sid");
        $updDone->execute([':sid' => $sessionId]);

        $accuracy = $answeredCount > 0 ? round(($correctCount / $answeredCount) * 100) : 0;

        jsonResponse([
            'success' => true,
            'data'    => [
                'completed'         => true,
                'topic'             => $session['topic'],
                'total_steps'       => $totalSteps,
                'total_xp'          => (int)$session['xp_earned'],
                'accuracy'          => $accuracy,
                'correct_count'     => $correctCount,
                'answered_count'    => $answeredCount,
                'covered_subtopics' => $coveredSubtopics,
            ]
        ]);
    }

    $nextStep = $currentStep + 1;
    $searchTopic = $preferredSubtopic !== ''
        ? ($session['topic'] . ' ' . $preferredSubtopic)
        : $session['topic'];
    $docId = $session['document_id'] !== null ? (int)$session['document_id'] : null;

    // Fetch fresh chunks excluding already used chunk_ids
    $chunks = fetchRelevantChunksForLearn($pdo, $searchTopic, $docId, $usedChunkIds, 5);
    if (empty($chunks)) {
        // Fallback: allow reusing chunks only if PDF is exhausted
        $chunks = fetchRelevantChunksForLearn($pdo, $searchTopic, $docId, [], 5);
    }

    $chunkIds = array_map(fn($c) => (int)$c['chunk_id'], $chunks);
    $cacheKey = buildLearnCacheKey($searchTopic, $docId, $nextStep, $chunkIds);

    $cached = false;
    $lesson = getCachedLesson($pdo, $cacheKey);
    if ($lesson !== null) {
        $cached = true;
    } else {
        $gen = generateStructuredLesson($searchTopic, $nextStep, $totalSteps, $chunks, $coveredSubtopics);
        if (!$gen['success']) {
            jsonResponse(['success' => false, 'error' => $gen['error'] ?? 'Gagal membuat lesson berikutnya.'], 500);
        }
        $lesson = $gen['data'];
        saveCachedLesson($pdo, $cacheKey, $searchTopic, $docId, $nextStep, $lesson);
    }

    $subtopicTitle = mb_substr((string)($lesson['module_title'] ?? ("Step " . $nextStep)), 0, 255, 'UTF-8');
    $subtopicHash  = hash('sha256', mb_strtolower(trim($subtopicTitle), 'UTF-8'));

    $pdo->beginTransaction();
    $stmtProg = $pdo->prepare(
        "INSERT INTO learn_progress (session_id, step_number, subtopic_title, subtopic_hash, chunk_ids_json, lesson_json)
         VALUES (:sid, :step, :title, :hash, :cids, :lesson)
         ON DUPLICATE KEY UPDATE
            subtopic_title = VALUES(subtopic_title),
            subtopic_hash = VALUES(subtopic_hash),
            chunk_ids_json = VALUES(chunk_ids_json),
            lesson_json = VALUES(lesson_json)"
    );
    $stmtProg->execute([
        ':sid'    => $sessionId,
        ':step'   => $nextStep,
        ':title'  => $subtopicTitle,
        ':hash'   => $subtopicHash,
        ':cids'   => json_encode($chunkIds),
        ':lesson' => json_encode($lesson, JSON_UNESCAPED_UNICODE),
    ]);

    $stmtUpd = $pdo->prepare("UPDATE learn_sessions SET current_step = :step WHERE id = :sid");
    $stmtUpd->execute([
        ':step' => $nextStep,
        ':sid'  => $sessionId,
    ]);
    $pdo->commit();

    jsonResponse([
        'success' => true,
        'data'    => [
            'completed'     => false,
            'session_token' => $token,
            'topic'         => $session['topic'],
            'current_step'  => $nextStep,
            'total_steps'   => $totalSteps,
            'xp_earned'     => (int)$session['xp_earned'],
            'cached'        => $cached,
            'lesson'        => sanitizeLessonForClient($lesson),
        ]
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    jsonResponse(['success' => false, 'error' => 'Server error: ' . $e->getMessage()], 500);
}
