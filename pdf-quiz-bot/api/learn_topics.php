<?php
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$docId = isset($_GET['document_id']) && $_GET['document_id'] !== ''
    ? (int)$_GET['document_id']
    : null;
if ($docId !== null && $docId <= 0) {
    $docId = null;
}

$pdo = getDB();

try {
    // Scan early pages (Daftar Isi) and headings across the PDF
    $params = [];
    $sql = "SELECT c.page_number, c.content, d.filename
            FROM pdf_chunks c
            INNER JOIN pdf_documents d ON d.id = c.document_id
            WHERE 1=1 ";
    if ($docId !== null) {
        $sql .= " AND c.document_id = :doc_id ";
        $params[':doc_id'] = $docId;
    }
    $sql .= " ORDER BY c.document_id ASC, c.page_number ASC LIMIT 60";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $topics = [];
    $seen = [];

    foreach ($rows as $row) {
        $lines = preg_split('/\r\n|\r|\n/', $row['content']);
        foreach ($lines as $line) {
            $clean = trim(preg_replace('/\s+/', ' ', $line));
            // Strip trailing page numbers like ".... 12" or "12"
            $clean = preg_replace('/[\.\s]{2,}\d+\s*$/', '', $clean);
            $clean = trim($clean);

            $len = mb_strlen($clean, 'UTF-8');
            if ($len < 5 || $len > 90) {
                continue;
            }

            // Match BAB, Sub-bab, Tipe Soal, Materi, or numbered/lettered headings
            if (preg_match('/^(BAB\s+[IVX0-9]+|BAGIAN\s+[A-Z0-9]+|SUB\s*BAB|TIPE\s+SOAL|VARIASI|MATERI\s+[0-9]+|\d+\.\d*\s+[A-Z]|[A-Z]\.\s+[A-Z])/i', $clean)) {
                $key = mb_strtolower($clean, 'UTF-8');
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $topics[] = $clean;
                    if (count($topics) >= 50) {
                        break 2;
                    }
                }
            }
        }
    }

    jsonResponse([
        'success' => true,
        'data'    => [
            'topics' => $topics
        ]
    ]);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'error' => 'Server error: ' . $e->getMessage()], 500);
}
