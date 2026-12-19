<?php
require_once __DIR__ . '/ai_helper.php';

/**
 * Truncate text cleanly to max length without breaking words mid-way if possible.
 */
function truncateChunkContent(string $text, int $maxLen = 1200): string {
    $text = trim(preg_replace('/\s+/', ' ', $text));
    if (mb_strlen($text, 'UTF-8') <= $maxLen) {
        return $text;
    }
    $cut = mb_substr($text, 0, $maxLen, 'UTF-8');
    $lastSpace = mb_strrpos($cut, ' ', 0, 'UTF-8');
    if ($lastSpace !== false && $lastSpace > ($maxLen * 0.7)) {
        $cut = mb_substr($cut, 0, $lastSpace, 'UTF-8');
    }
    return $cut . '...';
}

/**
 * Fetch Top-K relevant chunks for /learn, excluding already-covered chunk IDs.
 * Strategy:
 * 1. FULLTEXT NATURAL LANGUAGE MODE
 * 2. LIKE keyword fallback (if < 2 rows)
 * 3. Sequential/spaced page fallback (if still empty)
 */
function fetchRelevantChunksForLearn(
    PDO $pdo,
    string $topic,
    ?int $docId,
    array $excludeChunkIds,
    int $limit = 5
): array {
    $excludeIds = array_values(array_unique(array_filter(array_map('intval', $excludeChunkIds), fn($id) => $id > 0)));
    $results = [];
    $foundIds = [];

    $buildExclusionSql = function (array $ids, array &$params, string $prefix = 'ex'): string {
        if (empty($ids)) {
            return '';
        }
        $placeholders = [];
        foreach ($ids as $idx => $id) {
            $key = ':' . $prefix . $idx;
            $placeholders[] = $key;
            $params[$key] = $id;
        }
        return ' AND c.id NOT IN (' . implode(',', $placeholders) . ') ';
    };

    // 1. Primary: FULLTEXT search
    $params = [':topic' => $topic, ':topic2' => $topic];
    $sql = "SELECT c.id AS chunk_id, d.filename, c.page_number, c.content,
                   MATCH(c.content) AGAINST(:topic IN NATURAL LANGUAGE MODE) AS score
            FROM pdf_chunks c
            INNER JOIN pdf_documents d ON d.id = c.document_id
            WHERE MATCH(c.content) AGAINST(:topic2 IN NATURAL LANGUAGE MODE) ";
    if ($docId !== null && $docId > 0) {
        $sql .= " AND c.document_id = :doc_id ";
        $params[':doc_id'] = $docId;
    }
    $sql .= $buildExclusionSql($excludeIds, $params, 'ftex');
    $sql .= " ORDER BY score DESC, c.page_number ASC LIMIT " . (int)$limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as $row) {
        $cid = (int)$row['chunk_id'];
        $foundIds[] = $cid;
        $results[] = [
            'chunk_id'    => $cid,
            'filename'    => $row['filename'],
            'page_number' => (int)$row['page_number'],
            'content'     => truncateChunkContent($row['content'], 1200),
        ];
    }

    // 2. Fallback: LIKE keyword matching if FULLTEXT returned < 2 rows
    if (count($results) < 2) {
        $stopwords = [
            'dan', 'atau', 'yang', 'di', 'ke', 'dari', 'untuk', 'pada', 'dengan', 'adalah',
            'ini', 'itu', 'bab', 'materi', 'tentang', 'belajar', 'the', 'and', 'or', 'of',
            'in', 'to', 'for', 'with', 'is', 'are', 'on', 'a', 'an', 'overview', 'all'
        ];
        $tokens = preg_split('/[\s,.;:!?()\[\]"\'\/]+/', mb_strtolower($topic, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
        $keywords = array_values(array_filter($tokens, fn($w) => mb_strlen($w, 'UTF-8') >= 3 && !in_array($w, $stopwords, true)));

        if (!empty($keywords)) {
            $keywords = array_slice($keywords, 0, 5);
            $likeParams = [];
            $likeClauses = [];
            foreach ($keywords as $i => $kw) {
                $k = ':kw' . $i;
                $likeClauses[] = "c.content LIKE $k";
                $likeParams[$k] = '%' . $kw . '%';
            }

            $allExclude = array_merge($excludeIds, $foundIds);
            $sqlLike = "SELECT c.id AS chunk_id, d.filename, c.page_number, c.content
                        FROM pdf_chunks c
                        INNER JOIN pdf_documents d ON d.id = c.document_id
                        WHERE (" . implode(' OR ', $likeClauses) . ") ";
            if ($docId !== null && $docId > 0) {
                $sqlLike .= " AND c.document_id = :doc_id ";
                $likeParams[':doc_id'] = $docId;
            }
            $sqlLike .= $buildExclusionSql($allExclude, $likeParams, 'lkex');
            $remaining = $limit - count($results);
            $sqlLike .= " ORDER BY c.page_number ASC LIMIT " . (int)$remaining;

            $stmtLike = $pdo->prepare($sqlLike);
            $stmtLike->execute($likeParams);
            foreach ($stmtLike->fetchAll() as $row) {
                $cid = (int)$row['chunk_id'];
                $foundIds[] = $cid;
                $results[] = [
                    'chunk_id'    => $cid,
                    'filename'    => $row['filename'],
                    'page_number' => (int)$row['page_number'],
                    'content'     => truncateChunkContent($row['content'], 1200),
                ];
            }
        }
    }

    // 3. Final fallback: sequential/spaced pages from selected PDF(s)
    if (empty($results)) {
        $allExclude = array_merge($excludeIds, $foundIds);
        $fbParams = [];
        $sqlFb = "SELECT c.id AS chunk_id, d.filename, c.page_number, c.content
                  FROM pdf_chunks c
                  INNER JOIN pdf_documents d ON d.id = c.document_id
                  WHERE CHAR_LENGTH(c.content) > 100 ";
        if ($docId !== null && $docId > 0) {
            $sqlFb .= " AND c.document_id = :doc_id ";
            $fbParams[':doc_id'] = $docId;
        }
        $sqlFb .= $buildExclusionSql($allExclude, $fbParams, 'fbex');
        $sqlFb .= " ORDER BY c.document_id ASC, c.page_number ASC LIMIT " . (int)$limit;

        $stmtFb = $pdo->prepare($sqlFb);
        $stmtFb->execute($fbParams);
        foreach ($stmtFb->fetchAll() as $row) {
            $results[] = [
                'chunk_id'    => (int)$row['chunk_id'],
                'filename'    => $row['filename'],
                'page_number' => (int)$row['page_number'],
                'content'     => truncateChunkContent($row['content'], 1200),
            ];
        }
    }

    return $results;
}

/**
 * Build deterministic SHA-256 cache key for a /learn step.
 */
function buildLearnCacheKey(string $topic, ?int $docId, int $step, array $chunkIds): string {
    $normTopic = mb_strtolower(trim(preg_replace('/\s+/', ' ', $topic)), 'UTF-8');
    $ids = array_map('intval', $chunkIds);
    sort($ids);
    $raw = $normTopic . '|' . ($docId ?? 'all') . '|' . $step . '|' . implode(',', $ids);
    return hash('sha256', $raw);
}

/**
 * Retrieve cached lesson from MySQL and increment hit_count.
 */
function getCachedLesson(PDO $pdo, string $cacheKey): ?array {
    $stmt = $pdo->prepare("SELECT id, lesson_json FROM learn_cache WHERE cache_key = :ck LIMIT 1");
    $stmt->execute([':ck' => $cacheKey]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $upd = $pdo->prepare("UPDATE learn_cache SET hit_count = hit_count + 1 WHERE id = :id");
    $upd->execute([':id' => $row['id']]);

    $decoded = json_decode($row['lesson_json'], true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Save generated lesson into learn_cache.
 */
function saveCachedLesson(
    PDO $pdo,
    string $cacheKey,
    string $topic,
    ?int $docId,
    int $step,
    array $lesson
): void {
    $stmt = $pdo->prepare(
        "INSERT INTO learn_cache (cache_key, topic, document_id, step_number, lesson_json)
         VALUES (:ck, :topic, :doc_id, :step, :lesson)
         ON DUPLICATE KEY UPDATE
            lesson_json = VALUES(lesson_json),
            hit_count = hit_count + 1"
    );
    $stmt->execute([
        ':ck'     => $cacheKey,
        ':topic'  => mb_substr($topic, 0, 255, 'UTF-8'),
        ':doc_id' => $docId,
        ':step'   => $step,
        ':lesson' => json_encode($lesson, JSON_UNESCAPED_UNICODE),
    ]);
}

/**
 * Strip sensitive answer fields from checkpoint before sending to frontend.
 */
function sanitizeLessonForClient(array $lesson): array {
    $copy = $lesson;
    if (isset($copy['checkpoint']) && is_array($copy['checkpoint'])) {
        unset($copy['checkpoint']['correct_option']);
        unset($copy['checkpoint']['explanation']);
    }
    return $copy;
}

/**
 * Call Gemini API with strict System Instruction & JSON Schema for /learn.
 */
function generateStructuredLesson(
    string $topic,
    int $step,
    int $totalSteps,
    array $chunks,
    array $coveredSubtopics
): array {
    $excerptsText = '';
    foreach ($chunks as $idx => $c) {
        $num = $idx + 1;
        $excerptsText .= "[EXCERPT {$num} | File: {$c['filename']} | Page: {$c['page_number']}]\n{$c['content']}\n\n";
    }

    $coveredText = empty($coveredSubtopics)
        ? 'None (this is Step 1).'
        : implode("\n- ", array_merge([''], $coveredSubtopics));

    $systemInstruction = <<<SYS
You are an Elite Academic Tutor operating in /learn Micro-Learning Mode.
Your knowledge is STRICTLY BOUND to the provided PDF excerpts.

STRICT RULES:
1. ZERO FLUFF: Never include greetings, filler phrases ("In this lesson...", "Great question!"), or repetitive wrap-ups. Start directly with high-value substance.
2. ANTI-REPETITION: You will receive a list of ALREADY_COVERED_SUBTOPICS. You MUST NOT repeat, paraphrase, or re-explain concepts already covered there. Advance the learner deeper into the material.
3. GROUNDED & CITED: Every key claim and example MUST come directly from the provided PDF_EXCERPTS. Include exact file names and page numbers in the citations array. If the excerpts lack information, state only what is supported.
4. CRISP STRUCTURE:
   - "key_points": 3 to 4 sharp, scannable bullet points (max 20 words each).
   - "deep_explanation": 1 to 2 concise, high-clarity paragraphs explaining the "why" and "how".
   - "pdf_example": 1 concrete example, case, or quote drawn directly from the PDF excerpts.
   - "checkpoint": 1 sharp, 100% SELF-CONTAINED multiple-choice question (A, B, C, D, E) testing comprehension of THIS step only, with a brief 1-sentence explanation. If it is a logic/math/case problem (or taken from a PDF practice question), include ALL premises, rules, and numbers directly in "question". NEVER use vague references like "dengan ketentuan tertentu", "berdasarkan ilustrasi", or "seperti pada gambar".
5. LANGUAGE: Match the language of the user's topic (Indonesian if the topic is in Indonesian, English if in English).
6. OUTPUT FORMAT: Return ONLY valid JSON matching the required schema.
SYS;

    $schemaJson = <<<JSON
{
  "type": "OBJECT",
  "properties": {
    "module_title": { "type": "STRING" },
    "learning_objective": { "type": "STRING" },
    "key_points": {
      "type": "ARRAY",
      "items": { "type": "STRING" }
    },
    "deep_explanation": { "type": "STRING" },
    "pdf_example": { "type": "STRING" },
    "citations": {
      "type": "ARRAY",
      "items": {
        "type": "OBJECT",
        "properties": {
          "file": { "type": "STRING" },
          "page": { "type": "INTEGER" }
        },
        "required": ["file", "page"]
      }
    },
    "checkpoint": {
      "type": "OBJECT",
      "properties": {
        "question": { "type": "STRING" },
        "options": {
          "type": "OBJECT",
          "properties": {
            "A": { "type": "STRING" },
            "B": { "type": "STRING" },
            "C": { "type": "STRING" },
            "D": { "type": "STRING" },
            "E": { "type": "STRING" }
          },
          "required": ["A", "B", "C", "D", "E"]
        },
        "correct_option": { "type": "STRING", "enum": ["A", "B", "C", "D", "E"] },
        "explanation": { "type": "STRING" }
      },
      "required": ["question", "options", "correct_option", "explanation"]
    },
    "next_suggested_subtopics": {
      "type": "ARRAY",
      "items": { "type": "STRING" }
    }
  },
  "required": [
    "module_title",
    "learning_objective",
    "key_points",
    "deep_explanation",
    "pdf_example",
    "citations",
    "checkpoint",
    "next_suggested_subtopics"
  ]
}
JSON;

    $prompt = $systemInstruction . "\n\n"
        . "USER_TOPIC: {$topic}\n"
        . "CURRENT_STEP: {$step} of {$totalSteps}\n"
        . "ALREADY_COVERED_SUBTOPICS: {$coveredText}\n\n"
        . "PDF_EXCERPTS:\n{$excerptsText}\n"
        . "REQUIRED_JSON_SCHEMA:\n{$schemaJson}\n";

    $res = callGeminiAPI($prompt, true, 0.3);
    if (!$res['success']) {
        return $res;
    }

    $data = $res['data'] ?? [];
    if (empty($data['module_title']) || empty($data['checkpoint']['question']) || empty($data['checkpoint']['correct_option'])) {
        return [
            'success' => false,
            'error'   => 'Struktur JSON lesson dari AI tidak lengkap.'
        ];
    }

    return [
        'success' => true,
        'data'    => $data
    ];
}
