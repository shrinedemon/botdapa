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

$topic = trim((string)($input['topic'] ?? ''));
if ($topic === '') {
    jsonResponse(['success' => false, 'error' => 'Topik belajar wajib diisi.'], 400);
}

$docId = isset($input['document_id']) && $input['document_id'] !== '' && $input['document_id'] !== null
    ? (int)$input['document_id']
    : null;
if ($docId !== null && $docId <= 0) {
    $docId = null;
}

$totalSteps = (int)($input['total_steps'] ?? 5);
if ($totalSteps < 1 || $totalSteps > 10) {
    $totalSteps = 5;
}

$pdo = getDB();

try {
    // 1. Fetch Top-5 relevant chunks
    $chunks = fetchRelevantChunksForLearn($pdo, $topic, $docId, [], 5);
    if (empty($chunks)) {
        jsonResponse([
            'success' => false,
            'error'   => 'Tidak ditemukan materi PDF yang relevan. Pastikan PDF sudah di-upload/di-index.'
        ], 404);
    }

    $chunkIds = array_map(fn($c) => (int)$c['chunk_id'], $chunks);
    $cacheKey = buildLearnCacheKey($topic, $docId, 1, $chunkIds);

    // 2. Check MySQL Lesson Cache
    $cached = false;
    $lesson = getCachedLesson($pdo, $cacheKey);
    if ($lesson !== null) {
        $cached = true;
    } else {
        $gen = generateStructuredLesson($topic, 1, $totalSteps, $chunks, []);
        if (!$gen['success']) {
            jsonResponse(['success' => false, 'error' => $gen['error'] ?? 'Gagal membuat lesson.'], 500);
        }
        $lesson = $gen['data'];
        saveCachedLesson($pdo, $cacheKey, $topic, $docId, 1, $lesson);
    }

    // 3. Create learn_sessions & learn_progress
    $sessionToken = bin2hex(random_bytes(16));
    $pdo->beginTransaction();

    $stmtSess = $pdo->prepare(
        "INSERT INTO learn_sessions (session_token, topic, document_id, current_step, total_steps, xp_earned, status)
         VALUES (:token, :topic, :doc_id, 1, :total_steps, 0, 'active')"
    );
    $stmtSess->execute([
        ':token'       => $sessionToken,
        ':topic'       => mb_substr($topic, 0, 255, 'UTF-8'),
        ':doc_id'      => $docId,
        ':total_steps' => $totalSteps,
    ]);
    $sessionId = (int)$pdo->lastInsertId();

    $subtopicTitle = mb_substr((string)($lesson['module_title'] ?? $topic), 0, 255, 'UTF-8');
    $subtopicHash  = hash('sha256', mb_strtolower(trim($subtopicTitle), 'UTF-8'));

    $stmtProg = $pdo->prepare(
        "INSERT INTO learn_progress (session_id, step_number, subtopic_title, subtopic_hash, chunk_ids_json, lesson_json)
         VALUES (:sid, 1, :title, :hash, :cids, :lesson)"
    );
    $stmtProg->execute([
        ':sid'    => $sessionId,
        ':title'  => $subtopicTitle,
        ':hash'   => $subtopicHash,
        ':cids'   => json_encode($chunkIds),
        ':lesson' => json_encode($lesson, JSON_UNESCAPED_UNICODE),
    ]);

    $pdo->commit();

    jsonResponse([
        'success' => true,
        'data'    => [
            'session_token' => $sessionToken,
            'topic'         => $topic,
            'document_id'   => $docId,
            'current_step'  => 1,
            'total_steps'   => $totalSteps,
            'xp_earned'     => 0,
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
