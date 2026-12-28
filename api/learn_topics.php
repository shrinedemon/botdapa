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
$mode = trim((string)($_GET['mode'] ?? ''));

$pdo = getDB();

try {
    // Scan early pages (Daftar Isi, e.g. pages 1-20) across the selected PDF(s)
    $params = [];
    $sql = "SELECT c.page_number, c.content, d.filename
            FROM pdf_chunks c
            INNER JOIN pdf_documents d ON d.id = c.document_id
            WHERE c.page_number <= 20 ";
    if ($docId !== null) {
        $sql .= " AND c.document_id = :doc_id ";
        $params[':doc_id'] = $docId;
    } elseif ($mode === 'skd') {
        $sql .= " AND LOWER(d.filename) NOT LIKE '%catatan_bedah%' AND LOWER(d.filename) NOT LIKE '%kode%' ";
    }
    $sql .= " ORDER BY c.document_id ASC, c.page_number ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $topics = [];
    $seen = [];

    $addTopic = function (string $filename, string $labelText) use (&$topics, &$seen): void {
        $tag = 'PDF';
        if (stripos($filename, 'TIU') !== false) {
            $tag = 'TIU';
        } elseif (stripos($filename, 'TKP') !== false) {
            $tag = 'TKP';
        } elseif (stripos($filename, 'TWK') !== false) {
            $tag = 'TWK';
        }
        $labeled = "[{$tag}] {$labelText}";
        $key = mb_strtolower($labeled, 'UTF-8');
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $topics[] = $labeled;
        }
    };

    foreach ($rows as $row) {
        // Skip "Cara memakai modul / Membaca kode" instructional page so example codes aren't listed as chapters
        if (stripos($row['content'], 'Membaca kode') !== false) {
            continue;
        }

        $rawLines = preg_split('/\r\n|\r|\n/', $row['content']);
        $cleanLines = [];
        foreach ($rawLines as $rl) {
            $cl = trim(preg_replace('/\s+/', ' ', $rl));
            if ($cl !== '') {
                $cleanLines[] = $cl;
            }
        }

        $lineCount = count($cleanLines);
        for ($i = 0; $i < $lineCount; $i++) {
            $line = $cleanLines[$i];

            // 1) Draft 23 two-line TOC code + next-line title (e.g., "V1" -> "Silogisme", "PP1" -> "Prinsip dan standar pelayanan")
            if (preg_match('/^([A-Z]{1,4}\d+(?:\.[MT]\d+(?:\.Var\d+)?)?)$/', $line, $cm)) {
                $code = $cm[1];
                $nextLine = $cleanLines[$i + 1] ?? '';
                $nextClean = trim(preg_replace('/[\.\s]+\d{1,3}\s*$/', '', $nextLine));
                if (
                    $nextClean !== ''
                    && !preg_match('/^\d+$/', $nextClean)
                    && !preg_match('/^(Cheat sheet|Indeks|Daftar isi|Bab\s)/i', $nextClean)
                    && mb_strlen($nextClean, 'UTF-8') >= 3
                    && mb_strlen($nextClean, 'UTF-8') <= 100
                ) {
                    $addTopic($row['filename'], "{$code} | {$nextClean}");
                    $i++;
                    continue;
                }
            }

            $clean = trim(preg_replace('/[\.\s]+\d{1,3}\s*$/', '', $line));
            $len = mb_strlen($clean, 'UTF-8');
            if ($len < 5 || $len > 120) {
                continue;
            }

            if (preg_match('/^(sub\s*bab|tipe\s+soal|variasi\s+soal|bab)$/i', $clean)) {
                continue;
            }

            // 2) Strict Bab / Bagian / single-line pipe headings (prevent matching prose like "bab itu.")
            $isBab = preg_match('/^Bab\s+(?:I|II|III|IV|V|VI|VII|VIII|IX|X|\d+)\s*[\.\|\-:]\s*\S+/u', $clean)
                || preg_match('/^BAB\s+(?:I|II|III|IV|V|VI|VII|VIII|IX|X|\d+)\b\s*[\.\|\-:]?\s*\S+/u', $clean);
            $isBagian = preg_match('/^(?:BAGIAN\s+[A-Z0-9]+|MATERI\s+\d+)\s*[\.\|\-:—]/u', $clean);
            $isPipeCode = preg_match('/^[A-Z]{1,4}\d+(?:\.[A-Za-z0-9]+)*\s*\|\s*.{3,}/u', $clean);

            if ($isBab || $isBagian || $isPipeCode) {
                $addTopic($row['filename'], $clean);
            }

            if (count($topics) >= 500) {
                break 2;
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
