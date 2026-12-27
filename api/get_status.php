<?php
require_once __DIR__ . '/../config/database.php';

$pdo = getDB();

$docs = $pdo->query("
    SELECT id, filename, title, total_pages, file_size_kb, imported_at
    FROM pdf_documents
    ORDER BY id ASC
")->fetchAll();

$totalPages = 0;
foreach ($docs as $d) {
    $totalPages += (int)$d['total_pages'];
}

$leaderboard = $pdo->query("
    SELECT qs.player_name, qs.pdf_scope, qs.total_questions, qs.correct_count, qs.score, qs.max_streak, qs.rank_grade, qs.finished_at,
           TIMESTAMPDIFF(SECOND, qs.started_at, qs.finished_at) AS duration_sec,
           COALESCE((SELECT qq.source_file FROM quiz_questions qq WHERE qq.session_id = qs.id LIMIT 1), '') AS source_file
    FROM quiz_sessions qs
    INNER JOIN (
        SELECT player_name, MAX(score) AS best_score
        FROM quiz_sessions
        WHERE status = 'finished'
          AND finished_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        GROUP BY player_name
    ) best ON best.player_name = qs.player_name AND best.best_score = qs.score
    WHERE qs.status = 'finished'
      AND qs.finished_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
    GROUP BY qs.player_name
    ORDER BY qs.score DESC, qs.max_streak DESC, qs.finished_at DESC
    LIMIT 20
")->fetchAll();

$apiKeyReady = (!empty(GEMINI_API_KEY) && GEMINI_API_KEY !== 'MASUKKAN_GEMINI_API_KEY_ANDA_DISINI');

jsonResponse([
    'success'       => true,
    'api_key_ready' => $apiKeyReady,
    'documents'     => $docs,
    'total_docs'    => count($docs),
    'total_pages'   => $totalPages,
    'leaderboard'   => $leaderboard
]);
