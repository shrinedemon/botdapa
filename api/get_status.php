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
    SELECT player_name, total_questions, correct_count, score, max_streak, rank_grade, finished_at,
           TIMESTAMPDIFF(SECOND, started_at, finished_at) AS duration_sec
    FROM quiz_sessions
    WHERE status = 'finished'
    ORDER BY score DESC, max_streak DESC, finished_at DESC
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
