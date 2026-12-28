<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Cari potongan teks PDF yang paling relevan menggunakan MySQL FULLTEXT,
 * lalu fallback ke LIKE jika hasil kurang.
 */
function searchRelevantChunks(string $query, string $pdfScope = 'all', int $limit = 6, bool $excludeFigural = false): array {
    $pdo = getDB();
    // Bersihkan prefix tag UI seperti [TIU], [TKP], [TWK], [PDF] dan tanda |
    $query = preg_replace('/^\[(TIU|TKP|TWK|PDF|SKRIPSI)\]\s*/iu', '', trim($query));
    $query = trim(str_replace('|', ' ', $query));
    $results = [];

    $scopeSql = '';
    $scopeParams = [];
    if ($pdfScope !== 'all' && ctype_digit($pdfScope)) {
        $scopeSql = ' AND c.document_id = :doc_id ';
        $scopeParams[':doc_id'] = (int)$pdfScope;
    }
    if ($excludeFigural) {
        $scopeSql .= " AND NOT (UPPER(d.filename) LIKE '%TIU%' AND c.page_number >= 407) ";
    }

    // 1. Coba FULLTEXT SEARCH (sangat cepat untuk 600+ halaman)
    if (mb_strlen($query) >= 3) {
        $sql = "
            SELECT
                c.id,
                c.document_id,
                d.filename,
                d.title,
                c.page_number,
                c.content,
                MATCH(c.content) AGAINST (:q IN NATURAL LANGUAGE MODE) AS relevance
            FROM pdf_chunks c
            INNER JOIN pdf_documents d ON d.id = c.document_id
            WHERE MATCH(c.content) AGAINST (:q2 IN NATURAL LANGUAGE MODE)
            {$scopeSql}
            ORDER BY relevance DESC
            LIMIT :lim
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':q', $query, PDO::PARAM_STR);
        $stmt->bindValue(':q2', $query, PDO::PARAM_STR);
        foreach ($scopeParams as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll();
    }

    // 2. Fallback LIKE berdasarkan kata kunci terpanjang jika hasil FULLTEXT kosong
    if (empty($results)) {
        $words = preg_split('/[\s,.;:?!]+/u', $query, -1, PREG_SPLIT_NO_EMPTY);
        $keywords = array_values(array_filter($words, fn($w) => mb_strlen($w) >= 3));
        usort($keywords, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $keywords = array_slice($keywords, 0, 4);

        if (!empty($keywords)) {
            $likeParts = [];
            foreach ($keywords as $idx => $kw) {
                $likeParts[] = "c.content LIKE :kw{$idx}";
            }
            $whereLike = '(' . implode(' OR ', $likeParts) . ')';

            $sql = "
                SELECT
                    c.id,
                    c.document_id,
                    d.filename,
                    d.title,
                    c.page_number,
                    c.content,
                    1 AS relevance
                FROM pdf_chunks c
                INNER JOIN pdf_documents d ON d.id = c.document_id
                WHERE {$whereLike}
                {$scopeSql}
                ORDER BY c.word_count DESC
                LIMIT :lim
            ";
            $stmt = $pdo->prepare($sql);
            foreach ($keywords as $idx => $kw) {
                $stmt->bindValue(":kw{$idx}", '%' . $kw . '%', PDO::PARAM_STR);
            }
            foreach ($scopeParams as $k => $v) {
                $stmt->bindValue($k, $v, PDO::PARAM_INT);
            }
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $results = $stmt->fetchAll();
        }
    }

    return $results;
}

/**
 * Ambil sampel halaman yang representatif untuk pembuatan soal kuis (1-10 soal).
 * - Jika ada topicFilter, prioritaskan halaman relevan.
 * - Jika pdfScope === 'all' dan tanpa topicFilter, rotasi konsisten: TIU -> TKP -> TWK
 *   dan melacak halaman yang sudah keluar agar semua halaman terbaca tanpa berulang.
 */
function sampleChunksForQuiz(string $pdfScope = 'all', ?string $topicFilter = null, int $chunkCount = 8): array {
    $pdo = getDB();
    $topicFilter = trim((string)$topicFilter);

    if ($topicFilter !== '') {
        $found = searchRelevantChunks($topicFilter, $pdfScope, $chunkCount, true);
        if (!empty($found)) {
            return $found;
        }
    }

    // Rotasi TIU -> TKP -> TWK + anti-ulang halaman saat mode acak semua PDF
    if ($pdfScope === 'all') {
        $docs = $pdo->query("SELECT id, filename FROM pdf_documents ORDER BY id ASC")->fetchAll();
        if (!empty($docs)) {
            $stateFile = dirname(__DIR__) . '/uploads/quiz_rotation_state.json';
            $state = ['next_cat' => 0, 'used_chunks' => []];
            if (file_exists($stateFile)) {
                $decoded = json_decode((string)@file_get_contents($stateFile), true);
                if (is_array($decoded)) {
                    $state = array_merge($state, $decoded);
                }
            }

            // Kelompokkan dokumen ke TIU, TKP, TWK
            $cats = ['TIU' => [], 'TKP' => [], 'TWK' => [], 'OTHER' => []];
            foreach ($docs as $d) {
                $fn = strtoupper($d['filename']);
                if (strpos($fn, 'TIU') !== false) {
                    $cats['TIU'][] = (int)$d['id'];
                } elseif (strpos($fn, 'TKP') !== false) {
                    $cats['TKP'][] = (int)$d['id'];
                } elseif (strpos($fn, 'TWK') !== false) {
                    $cats['TWK'][] = (int)$d['id'];
                } else {
                    $cats['OTHER'][] = (int)$d['id'];
                }
            }

            $order = ['TIU', 'TKP', 'TWK'];
            $availableOrder = array_values(array_filter($order, fn($k) => !empty($cats[$k])));
            if (empty($availableOrder)) {
                $availableOrder = ['OTHER'];
            }

            $catIdx = ((int)($state['next_cat'] ?? 0)) % count($availableOrder);
            $chosenCat = $availableOrder[$catIdx];
            $targetDocIds = $cats[$chosenCat];
            $state['next_cat'] = ($catIdx + 1) % count($availableOrder);

            $docId = $targetDocIds[array_rand($targetDocIds)];
            $usedIds = array_map('intval', $state['used_chunks'][$docId] ?? []);

            $excludeSql = '';
            if (!empty($usedIds)) {
                $excludeSql = ' AND c.id NOT IN (' . implode(',', $usedIds) . ') ';
            }

            $sqlRot = "
                SELECT c.id, c.document_id, d.filename, d.title, c.page_number, c.content
                FROM pdf_chunks c
                INNER JOIN pdf_documents d ON d.id = c.document_id
                WHERE c.document_id = :doc_id AND c.word_count >= 30
                  AND NOT (UPPER(d.filename) LIKE '%TIU%' AND c.page_number >= 407)
                  {$excludeSql}
                ORDER BY RAND()
                LIMIT :lim
            ";
            $stmtRot = $pdo->prepare($sqlRot);
            $stmtRot->bindValue(':doc_id', $docId, PDO::PARAM_INT);
            $stmtRot->bindValue(':lim', $chunkCount, PDO::PARAM_INT);
            $stmtRot->execute();
            $rows = $stmtRot->fetchAll();

            // Jika semua halaman di dokumen ini sudah terpakai, reset siklus untuk dokumen ini
            if (empty($rows)) {
                $state['used_chunks'][$docId] = [];
                $stmtReset = $pdo->prepare("
                    SELECT c.id, c.document_id, d.filename, d.title, c.page_number, c.content
                    FROM pdf_chunks c
                    INNER JOIN pdf_documents d ON d.id = c.document_id
                    WHERE c.document_id = :doc_id AND c.word_count >= 30
                      AND NOT (UPPER(d.filename) LIKE '%TIU%' AND c.page_number >= 407)
                    ORDER BY RAND()
                    LIMIT :lim
                ");
                $stmtReset->bindValue(':doc_id', $docId, PDO::PARAM_INT);
                $stmtReset->bindValue(':lim', $chunkCount, PDO::PARAM_INT);
                $stmtReset->execute();
                $rows = $stmtReset->fetchAll();
            }

            if (!empty($rows)) {
                foreach ($rows as $r) {
                    $state['used_chunks'][$docId][] = (int)$r['id'];
                }
                $state['used_chunks'][$docId] = array_values(array_unique($state['used_chunks'][$docId]));
                @file_put_contents($stateFile, json_encode($state));
                return $rows;
            }
        }
    }

    // Ambil halaman acak yang memiliki teks cukup informatif (>= 40 kata)
    $scopeSql = '';
    if ($pdfScope !== 'all' && ctype_digit($pdfScope)) {
        $scopeSql = ' AND c.document_id = :doc_id ';
    }

    $sql = "
        SELECT
            c.id,
            c.document_id,
            d.filename,
            d.title,
            c.page_number,
            c.content
        FROM pdf_chunks c
        INNER JOIN pdf_documents d ON d.id = c.document_id
        WHERE c.word_count >= 30
          AND NOT (UPPER(d.filename) LIKE '%TIU%' AND c.page_number >= 407)
        {$scopeSql}
        ORDER BY RAND()
        LIMIT :lim
    ";
    $stmt = $pdo->prepare($sql);
    if ($pdfScope !== 'all' && ctype_digit($pdfScope)) {
        $stmt->bindValue(':doc_id', (int)$pdfScope, PDO::PARAM_INT);
    }
    $stmt->bindValue(':lim', $chunkCount, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // Jika halaman pendek semua (misal file uji), ambil tanpa syarat word_count
    if (empty($rows)) {
        $sqlFallback = "
            SELECT c.id, c.document_id, d.filename, d.title, c.page_number, c.content
            FROM pdf_chunks c
            INNER JOIN pdf_documents d ON d.id = c.document_id
            WHERE 1=1 {$scopeSql}
            ORDER BY RAND()
            LIMIT :lim
        ";
        $stmt2 = $pdo->prepare($sqlFallback);
        if ($pdfScope !== 'all' && ctype_digit($pdfScope)) {
            $stmt2->bindValue(':doc_id', (int)$pdfScope, PDO::PARAM_INT);
        }
        $stmt2->bindValue(':lim', $chunkCount, PDO::PARAM_INT);
        $stmt2->execute();
        $rows = $stmt2->fetchAll();
    }

    return $rows;
}

/**
 * Format potongan teks PDF untuk dimasukkan ke prompt AI
 */
function formatChunksForPrompt(array $chunks, int $maxCharsPerChunk = 2500): string {
    $blocks = [];
    foreach ($chunks as $chunk) {
        $text = trim($chunk['content']);
        if (mb_strlen($text) > $maxCharsPerChunk) {
            $text = mb_substr($text, 0, $maxCharsPerChunk) . '... [terpotong]';
        }
        $blocks[] = sprintf(
            "=== SUMBER: %s | HALAMAN: %d ===\n%s\n",
            $chunk['filename'],
            $chunk['page_number'],
            $text
        );
    }
    return implode("\n", $blocks);
}
