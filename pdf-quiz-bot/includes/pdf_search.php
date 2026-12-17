<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Cari potongan teks PDF yang paling relevan menggunakan MySQL FULLTEXT,
 * lalu fallback ke LIKE jika hasil kurang.
 */
function searchRelevantChunks(string $query, string $pdfScope = 'all', int $limit = 6): array {
    $pdo = getDB();
    $query = trim($query);
    $results = [];

    $scopeSql = '';
    $scopeParams = [];
    if ($pdfScope !== 'all' && ctype_digit($pdfScope)) {
        $scopeSql = ' AND c.document_id = :doc_id ';
        $scopeParams[':doc_id'] = (int)$pdfScope;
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
 * Jika ada topicFilter, prioritaskan halaman relevan; jika kosong, ambil acak merata dari PDF.
 */
function sampleChunksForQuiz(string $pdfScope = 'all', ?string $topicFilter = null, int $chunkCount = 8): array {
    $pdo = getDB();
    $topicFilter = trim((string)$topicFilter);

    if ($topicFilter !== '') {
        $found = searchRelevantChunks($topicFilter, $pdfScope, $chunkCount);
        if (!empty($found)) {
            return $found;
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
