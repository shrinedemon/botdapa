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
    // Scan early pages (Daftar Isi, e.g. pages 1-25) across the selected PDF(s)
    $params = [];
    $sql = "SELECT c.page_number, c.content, d.filename
            FROM pdf_chunks c
            INNER JOIN pdf_documents d ON d.id = c.document_id
            WHERE c.page_number <= 25 ";
    if ($docId !== null) {
        $sql .= " AND c.document_id = :doc_id ";
        $params[':doc_id'] = $docId;
    }
    $sql .= " ORDER BY c.document_id ASC, c.page_number ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $topics = [];
    $seen = [];

    foreach ($rows as $row) {
        $lines = preg_split('/\r\n|\r|\n/', $row['content']);
        foreach ($lines as $line) {
            $clean = trim(preg_replace('/\s+/', ' ', $line));
            // Strip trailing page numbers (e.g., "BAB I | Verbal 11" or ".... 12")
            $clean = preg_replace('/[\.\s]+\d{1,3}\s*$/', '', $clean);
            $clean = trim($clean);

            $len = mb_strlen($clean, 'UTF-8');
            if ($len < 5 || $len > 120) {
                continue;
            }

            // Skip standalone summary labels like "Subbab", "Tipe soal", "Variasi soal"
            if (preg_match('/^(sub\s*bab|tipe\s+soal|variasi\s+soal|bab)$/i', $clean)) {
                continue;
            }

            // Match Daftar Isi format:
            // - "BAB I | Verbal"
            // - "V1 | Silogisme", "N1 | ...", "F1 | ..."
            // - "V1.T1 | Hubungan kategoris..."
            // - "V1.T1.Var1 | Rantai universal"
            // - Or general BAB / BAGIAN / MATERI headings
            $isMatch = preg_match('/^(BAB\s+[IVX0-9]+|BAGIAN\s+[A-Z0-9]+|MATERI\s+[0-9]+|[A-Z]{1,3}\d+(?:\.[A-Z0-9]+)*\s*\|)/i', $clean)
                || preg_match('/^[A-Z0-9\.]+\s*\|\s*.{3,}/u', $clean);

            if ($isMatch) {
                $tag = 'PDF';
                if (stripos($row['filename'], 'TIU') !== false) {
                    $tag = 'TIU';
                } elseif (stripos($row['filename'], 'TWK') !== false) {
                    $tag = 'TWK';
                }
                $labeled = "[{$tag}] {$clean}";
                $key = mb_strtolower($labeled, 'UTF-8');
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $topics[] = $labeled;
                    if (count($topics) >= 300) {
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
