@echo off
setlocal
chcp 65001 >nul
title Setup Project PDF Quest (PHP Native + MySQL + Game UI)

echo ============================================================================
echo   SETUP OTOMATIS PROJECT: PDF QUEST (PHP NATIVE + MYSQL + GAME UI)
echo   Bot Tanya Jawab & Kuis 1-10 Soal Berbasis 2 File PDF (600+ Halaman)
echo ============================================================================
echo.
echo Tips: Letakkan file .bat ini di C:\xampp\htdocs atau C:\laragon\www
echo       (atau folder kerja bebas lalu jalankan start_local_server.bat).
echo.

set "PROJECT_NAME=pdf-quiz-bot"
set /p "INPUT_NAME=Nama folder project [Tekan Enter untuk default: pdf-quiz-bot]: "
if not "%INPUT_NAME%"=="" set "PROJECT_NAME=%INPUT_NAME%"

set "TARGET_DIR=%CD%\%PROJECT_NAME%"
set "BAT_FILE=%~f0"

echo.
echo [1/3] Membuat struktur folder di:
echo       "%TARGET_DIR%"
echo.

mkdir "%TARGET_DIR%" 2>nul
mkdir "%TARGET_DIR%\config" 2>nul
mkdir "%TARGET_DIR%\database" 2>nul
mkdir "%TARGET_DIR%\includes" 2>nul
mkdir "%TARGET_DIR%\cli" 2>nul
mkdir "%TARGET_DIR%\api" 2>nul
mkdir "%TARGET_DIR%\uploads\pdf" 2>nul
mkdir "%TARGET_DIR%\assets\css" 2>nul
mkdir "%TARGET_DIR%\assets\js" 2>nul

echo [2/3] Menulis seluruh file PHP Native, SQL, CSS, JS, dan Helper Scripts...
echo.

powershell -NoProfile -ExecutionPolicy Bypass -Command "$lines = [System.IO.File]::ReadAllLines($env:BAT_FILE, [System.Text.Encoding]::UTF8); $cur = $null; $buf = New-Object System.Collections.Generic.List[string]; $enc = New-Object System.Text.UTF8Encoding($false); foreach($l in $lines){ if($l -match '^###__FILE:(.*)__###$'){ $rel = $Matches[1].Trim(); $cur = Join-Path $env:TARGET_DIR $rel; $buf.Clear(); } elseif($l -eq '###__ENDFILE__###' -and $cur){ $dir = Split-Path $cur -Parent; if(!(Test-Path $dir)){ New-Item -ItemType Directory -Path $dir -Force | Out-Null }; [System.IO.File]::WriteAllLines($cur, $buf.ToArray(), $enc); Write-Host ('  [OK] ' + $rel); $cur = $null; } elseif($cur){ $buf.Add($l); } }"

if errorlevel 1 (
    echo.
    echo [ERROR] Gagal mengekstrak file melalui PowerShell.
    pause
    exit /b 1
)

echo.
echo [3/3] Selesai! Seluruh struktur project berhasil dibuat.
echo.
echo ============================================================================
echo   LANGKAH PERAKITAN STEP-BY-STEP SELANJUTNYA:
echo ============================================================================
echo  1. Nyalakan Apache + MySQL (XAMPP/Laragon) lalu impor:
echo     %PROJECT_NAME%\database\schema.sql  ke phpMyAdmin.
echo  2. Buka %PROJECT_NAME%\config\config.php dan masukkan GEMINI_API_KEY Anda.
echo  3. Copy 2 file PDF (300 halaman) ke folder:
echo     %PROJECT_NAME%\uploads\pdf\
echo  4. Install library PDF parser via 'composer install' di dalam folder project
echo     (atau pastikan 'pdftotext' Poppler terpasang di Windows PATH).
echo  5. Klik ganda %PROJECT_NAME%\run_import_pdf.bat untuk ekstraksi ke MySQL.
echo     (Atau klik %PROJECT_NAME%\run_seed_demo.bat untuk langsung tes data contoh)
echo  6. Buka http://localhost/%PROJECT_NAME%/ atau jalankan start_local_server.bat
echo ============================================================================
echo.
pause
exit /b 0

REM ============================================================================
REM  EMBEDDED PROJECT FILES (JANGAN HAPUS MARKER DI BAWAH INI)
REM ============================================================================

###__FILE:.htaccess__###
# Lindungi folder sensitif dari akses langsung browser
Options -Indexes

<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(config|database|cli|includes|uploads)/ - [F,L]
</IfModule>

<FilesMatch "\.(sql|json|md|bat|lock)$">
    Require all denied
</FilesMatch>
###__ENDFILE__###

###__FILE:composer.json__###
{
    "name": "local/pdf-quiz-bot",
    "description": "PHP Native + MySQL PDF Quiz Game & Q&A Bot untuk 2 PDF (600 halaman)",
    "require": {
        "php": ">=7.4",
        "smalot/pdfparser": "^2.10"
    }
}
###__ENDFILE__###

###__FILE:database/schema.sql__###
-- ============================================================
-- DATABASE SCHEMA: PDF QUIZ GAME & BOT (PHP NATIVE + MYSQL)
-- Mendukung 2+ file PDF (masing-masing 300+ halaman)
-- ============================================================

CREATE DATABASE IF NOT EXISTS pdf_quiz_bot
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE pdf_quiz_bot;

-- 1. Daftar File PDF yang Diimpor
CREATE TABLE IF NOT EXISTS pdf_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    filename VARCHAR(255) NOT NULL UNIQUE,
    title VARCHAR(255) NOT NULL,
    total_pages INT NOT NULL DEFAULT 0,
    file_size_kb INT NOT NULL DEFAULT 0,
    imported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Potongan Teks per Halaman PDF (Fulltext Search Ready)
CREATE TABLE IF NOT EXISTS pdf_chunks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    document_id INT NOT NULL,
    page_number INT NOT NULL,
    content LONGTEXT NOT NULL,
    word_count INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_chunks_doc
        FOREIGN KEY (document_id) REFERENCES pdf_documents(id)
        ON DELETE CASCADE,
    UNIQUE KEY uniq_doc_page (document_id, page_number),
    INDEX idx_doc_page (document_id, page_number),
    FULLTEXT KEY ft_content (content)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Sesi Permainan Kuis (1 - 10 Soal)
CREATE TABLE IF NOT EXISTS quiz_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_name VARCHAR(100) NOT NULL DEFAULT 'Pemain',
    pdf_scope VARCHAR(50) NOT NULL DEFAULT 'all',
    topic_filter VARCHAR(150) DEFAULT NULL,
    difficulty ENUM('normal', 'hard') NOT NULL DEFAULT 'normal',
    total_questions INT NOT NULL DEFAULT 5,
    correct_count INT NOT NULL DEFAULT 0,
    score INT NOT NULL DEFAULT 0,
    max_streak INT NOT NULL DEFAULT 0,
    rank_grade VARCHAR(30) DEFAULT NULL,
    status ENUM('playing', 'finished') NOT NULL DEFAULT 'playing',
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    finished_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_status_score (status, score DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Detail Soal Kuis, Kunci Jawaban, Jawaban User, & Referensi Asli PDF
CREATE TABLE IF NOT EXISTS quiz_questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    question_number INT NOT NULL,
    question_text TEXT NOT NULL,
    option_a TEXT NOT NULL,
    option_b TEXT NOT NULL,
    option_c TEXT NOT NULL,
    option_d TEXT NOT NULL,
    correct_option CHAR(1) NOT NULL,
    user_option CHAR(1) DEFAULT NULL,
    is_correct TINYINT(1) DEFAULT NULL,
    explanation TEXT NOT NULL,
    source_quote TEXT NOT NULL,
    source_file VARCHAR(255) NOT NULL,
    source_page INT NOT NULL DEFAULT 1,
    answered_at TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_questions_session
        FOREIGN KEY (session_id) REFERENCES quiz_sessions(id)
        ON DELETE CASCADE,
    INDEX idx_session_qnum (session_id, question_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Riwayat Bot Tanya Jawab
CREATE TABLE IF NOT EXISTS bot_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pdf_scope VARCHAR(50) NOT NULL DEFAULT 'all',
    user_question TEXT NOT NULL,
    bot_answer LONGTEXT NOT NULL,
    sources_json JSON DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
###__ENDFILE__###

###__FILE:config/config.php__###
<?php
// ============================================================
// KONFIGURASI UTAMA APLIKASI PDF QUIZ GAME & BOT
// Edit file ini sesuai environment lokal (XAMPP / Laragon)
// ============================================================

// 1. Konfigurasi Database MySQL
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'pdf_quiz_bot');
define('DB_USER', 'root');
define('DB_PASS', ''); // Default XAMPP/Laragon biasanya kosong

// 2. Konfigurasi API AI (Google Gemini API)
// Dapatkan API Key gratis di: https://aistudio.google.com/apikey
define('GEMINI_API_KEY', 'MASUKKAN_GEMINI_API_KEY_ANDA_DISINI');
define('GEMINI_MODEL', 'gemini-2.5-flash');

// 3. Pengaturan cURL SSL untuk Lokal Windows (XAMPP)
// Jika muncul error "SSL certificate problem: unable to get local issuer certificate",
// ubah nilai di bawah menjadi false (KHUSUS untuk development lokal).
define('CURL_VERIFY_SSL', false);

// 4. Pengaturan Ekstraksi PDF (Opsional: path pdftotext.exe dari Poppler)
// Jika Poppler ada di PATH Windows, cukup 'pdftotext'.
// Jika tidak ada, script akan otomatis memakai library Composer smalot/pdfparser.
define('PDFTOTEXT_BIN', 'pdftotext');

// 5. Folder penyimpanan PDF
define('PDF_UPLOAD_DIR', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'pdf');

// 6. Batas Konteks untuk AI
define('MAX_BOT_CHUNKS', 6);       // Jumlah halaman referensi untuk mode Bot Chat
define('MAX_QUIZ_CONTEXT_CHUNKS', 10); // Jumlah halaman sampel untuk membuat soal kuis

// Timezone Indonesia Barat
date_default_timezone_set('Asia/Jakarta');
###__ENDFILE__###

###__FILE:config/database.php__###
<?php
require_once __DIR__ . '/config.php';

/**
 * Mengembalikan koneksi PDO singleton ke MySQL
 */
function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error'   => 'Koneksi database gagal: ' . $e->getMessage()
        ]);
        exit;
    }

    return $pdo;
}

/**
 * Helper mengirim response JSON konsisten
 */
function jsonResponse(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}
###__ENDFILE__###

###__FILE:includes/pdf_search.php__###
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
###__ENDFILE__###

###__FILE:includes/ai_helper.php__###
<?php
require_once __DIR__ . '/../config/config.php';

/**
 * Memanggil Google Gemini API menggunakan PHP Native cURL.
 * Jika $expectJson = true, memaksa output JSON terstruktur.
 */
function callGeminiAPI(string $prompt, bool $expectJson = false, float $temperature = 0.4): array {
    if (empty(GEMINI_API_KEY) || GEMINI_API_KEY === 'MASUKKAN_GEMINI_API_KEY_ANDA_DISINI') {
        return [
            'success' => false,
            'error'   => 'GEMINI_API_KEY belum diisi di file config/config.php.'
        ];
    }

    $url = sprintf(
        'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
        urlencode(GEMINI_MODEL),
        urlencode(GEMINI_API_KEY)
    );

    $generationConfig = [
        'temperature' => $temperature,
    ];
    if ($expectJson) {
        $generationConfig['responseMimeType'] = 'application/json';
    }

    $payload = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $prompt]
                ]
            ]
        ],
        'generationConfig' => $generationConfig
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_SSL_VERIFYPEER => CURL_VERIFY_SSL,
    ]);

    $response = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErr) {
        return [
            'success' => false,
            'error'   => 'cURL Error: ' . $curlErr
        ];
    }

    $decoded = json_decode($response, true);
    if ($httpCode < 200 || $httpCode >= 300) {
        $apiMsg = $decoded['error']['message'] ?? ('HTTP ' . $httpCode);
        return [
            'success' => false,
            'error'   => 'Gemini API Error: ' . $apiMsg
        ];
    }

    $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if ($text === '') {
        return [
            'success' => false,
            'error'   => 'AI tidak mengembalikan jawaban teks.'
        ];
    }

    if ($expectJson) {
        $clean = trim($text);
        $clean = preg_replace('/^```json\s*/i', '', $clean);
        $clean = preg_replace('/^```\s*/', '', $clean);
        $clean = preg_replace('/\s*```$/', '', $clean);
        $json = json_decode($clean, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'success' => false,
                'error'   => 'Gagal parse JSON dari AI: ' . json_last_error_msg(),
                'raw'     => $text
            ];
        }
        return [
            'success' => true,
            'data'    => $json
        ];
    }

    return [
        'success' => true,
        'text'    => $text
    ];
}
###__ENDFILE__###

###__FILE:cli/import_pdf.php__###
<?php
/**
 * ============================================================
 * CLI PDF IMPORTER (Tahan untuk 2+ PDF x 300 Halaman)
 * Jalankan via terminal / run_import_pdf.bat:
 *   php cli/import_pdf.php
 * ============================================================
 */

if (PHP_SAPI !== 'cli') {
    exit("Jalankan script ini melalui Command Prompt (CLI): php cli/import_pdf.php\n");
}

ini_set('memory_limit', '1024M');
set_time_limit(0);

require_once __DIR__ . '/../config/database.php';

$autoload = __DIR__ . '/../vendor/autoload.php';
$hasPdfParser = file_exists($autoload);
if ($hasPdfParser) {
    require_once $autoload;
}

echo "============================================================\n";
echo "  PDF IMPORTER KE MYSQL - PDF QUIZ GAME & BOT\n";
echo "============================================================\n\n";

$pdfDir = PDF_UPLOAD_DIR;
if (!is_dir($pdfDir)) {
    mkdir($pdfDir, 0777, true);
}

$pdfFiles = glob($pdfDir . DIRECTORY_SEPARATOR . '*.pdf');
if (empty($pdfFiles)) {
    echo "[!] Tidak ada file .pdf di folder:\n";
    echo "    {$pdfDir}\n\n";
    echo "LANGKAH:\n";
    echo "1. Copy 2 file PDF Anda (masing-masing ~300 halaman) ke folder uploads\\pdf\\\n";
    echo "2. Jalankan ulang run_import_pdf.bat\n";
    exit(1);
}

/**
 * Cek apakah pdftotext (Poppler) tersedia di sistem Windows
 */
function hasPdftotext(): bool {
    $cmd = (stripos(PHP_OS, 'WIN') === 0) ? 'where ' . escapeshellarg(PDFTOTEXT_BIN) . ' 2>nul' : 'which ' . escapeshellarg(PDFTOTEXT_BIN) . ' 2>/dev/null';
    $out = [];
    $ret = 1;
    exec($cmd, $out, $ret);
    return ($ret === 0 && !empty($out));
}

/**
 * Ekstrak PDF menjadi array [nomor_halaman => teks]
 */
function extractPdfPages(string $filePath, bool $usePdftotext, bool $hasPdfParser): array {
    $pages = [];

    if ($usePdftotext) {
        echo "    -> Engine: pdftotext (cepat untuk 300+ halaman)...\n";
        $tmpTxt = tempnam(sys_get_temp_dir(), 'pdf_');
        $cmd = sprintf(
            '%s -enc UTF-8 %s %s',
            escapeshellcmd(PDFTOTEXT_BIN),
            escapeshellarg($filePath),
            escapeshellarg($tmpTxt)
        );
        exec($cmd, $out, $ret);
        if ($ret === 0 && file_exists($tmpTxt)) {
            $raw = file_get_contents($tmpTxt);
            @unlink($tmpTxt);
            // pdftotext memisahkan halaman dengan karakter form-feed (\f)
            $rawPages = explode("\f", $raw);
            foreach ($rawPages as $idx => $txt) {
                $clean = cleanPdfText($txt);
                if ($clean !== '') {
                    $pages[$idx + 1] = $clean;
                }
            }
            return $pages;
        }
        @unlink($tmpTxt);
        echo "    -> pdftotext gagal, mencoba fallback ke smalot/pdfparser...\n";
    }

    if ($hasPdfParser) {
        echo "    -> Engine: smalot/pdfparser (PHP Pure, mohon tunggu untuk 300 halaman)...\n";
        $parser = new \Smalot\PdfParser\Parser();
        $pdf = $parser->parseFile($filePath);
        $pdfPages = $pdf->getPages();
        foreach ($pdfPages as $idx => $page) {
            $clean = cleanPdfText($page->getText());
            if ($clean !== '') {
                $pages[$idx + 1] = $clean;
            }
        }
        return $pages;
    }

    throw new RuntimeException(
        "Tidak ada engine ekstraksi PDF! Install salah satu:\n" .
        "  Opsi A (Disarankan, sangat cepat): Install Poppler for Windows (pdftotext)\n" .
        "  Opsi B (Mudah via Composer): Jalankan 'composer install' di folder project ini."
    );
}

function cleanPdfText(string $text): string {
    $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $text);
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = preg_replace('/\R{3,}/', "\n\n", $text);
    return trim($text);
}

$usePdftotext = hasPdftotext();
$pdo = getDB();

foreach ($pdfFiles as $filePath) {
    $filename = basename($filePath);
    $title    = pathinfo($filename, PATHINFO_FILENAME);
    $sizeKb   = (int)round(filesize($filePath) / 1024);

    echo "[+] Memproses: {$filename} ({$sizeKb} KB)\n";
    $startTime = microtime(true);

    try {
        $pages = extractPdfPages($filePath, $usePdftotext, $hasPdfParser);
    } catch (Throwable $e) {
        echo "    [ERROR] " . $e->getMessage() . "\n\n";
        exit(1);
    }

    $totalPages = count($pages);
    if ($totalPages === 0) {
        echo "    [!] Peringatan: Tidak ada teks yang bisa diekstrak (PDF mungkin berupa hasil scan gambar).\n\n";
        continue;
    }

    echo "    -> Ditemukan {$totalPages} halaman berisi teks. Menyimpan ke MySQL...\n";

    $pdo->beginTransaction();
    try {
        // Hapus data lama jika filename sama (re-import aman)
        $del = $pdo->prepare("DELETE FROM pdf_documents WHERE filename = ?");
        $del->execute([$filename]);

        $insDoc = $pdo->prepare(
            "INSERT INTO pdf_documents (filename, title, total_pages, file_size_kb) VALUES (?, ?, ?, ?)"
        );
        $insDoc->execute([$filename, $title, $totalPages, $sizeKb]);
        $docId = (int)$pdo->lastInsertId();

        $insChunk = $pdo->prepare(
            "INSERT INTO pdf_chunks (document_id, page_number, content, word_count) VALUES (?, ?, ?, ?)"
        );

        $count = 0;
        foreach ($pages as $pageNum => $content) {
            $wordCount = str_word_count(strip_tags($content));
            $insChunk->execute([$docId, $pageNum, $content, $wordCount]);
            $count++;
            if ($count % 50 === 0) {
                echo "       ... {$count}/{$totalPages} halaman tersimpan\n";
            }
        }

        $pdo->commit();
        $elapsed = round(microtime(true) - $startTime, 2);
        echo "    [OK] Selesai! {$count} halaman masuk ke MySQL dalam {$elapsed} detik.\n\n";
    } catch (Throwable $e) {
        $pdo->rollBack();
        echo "    [ERROR DB] " . $e->getMessage() . "\n\n";
    }
}

echo "============================================================\n";
echo "  SELESAI! Website siap digunakan di browser.\n";
echo "============================================================\n";
###__ENDFILE__###

###__FILE:cli/seed_demo.php__###
<?php
/**
 * Script OPSIONAL untuk mengisi data contoh (2 PDF simulasi)
 * agar Anda bisa langsung mengetes UI Game & Bot sebelum impor PDF asli 600 halaman.
 * Jalankan: php cli/seed_demo.php
 */

if (PHP_SAPI !== 'cli') {
    exit("Jalankan lewat CLI: php cli/seed_demo.php\n");
}

require_once __DIR__ . '/../config/database.php';
$pdo = getDB();

$demoDocs = [
    [
        'filename' => 'Modul_1_Dasar_Sistem.pdf',
        'title'    => 'Modul 1 - Dasar Sistem & Database',
        'pages'    => [
            12  => "Normalisasi database adalah proses mengorganisasi kolom dan tabel dalam basis data relasional untuk mengurangi redundansi data dan meningkatkan integritas data. Bentuk normal pertama (1NF) mensyaratkan setiap kolom hanya berisi nilai atomik dan tidak ada grup berulang.",
            45  => "Index pada MySQL mempercepat pencarian data menggunakan struktur B-Tree atau Fulltext. FULLTEXT INDEX sangat efektif untuk pencarian berbasis teks panjang seperti dokumen ratusan halaman menggunakan perintah MATCH() AGAINST().",
            128 => "Transaksi database menganut prinsip ACID yang terdiri dari Atomicity, Consistency, Isolation, dan Durability. Dengan transaksi, operasi batch besar seperti impor 300 halaman PDF akan disimpan utuh atau dibatalkan seluruhnya jika terjadi kegagalan."
        ]
    ],
    [
        'filename' => 'Modul_2_Arsitektur_Web.pdf',
        'title'    => 'Modul 2 - Arsitektur Web & AI Integration',
        'pages'    => [
            27  => "Retrieval-Augmented Generation (RAG) adalah teknik menggabungkan pencarian dokumen dari database lokal dengan Large Language Model (LLM). Dengan RAG, AI menjawab berdasarkan fakta dokumen sumber sehingga mengurangi halusinasi.",
            154 => "PHP PDO (PHP Data Objects) menyediakan lapisan abstraksi akses database yang aman. Penggunaan Prepared Statements pada PDO mencegah serangan SQL Injection karena query dan parameter data dikirim secara terpisah ke server MySQL.",
            289 => "Fetch API pada JavaScript memungkinkan aplikasi web berkomunikasi secara asinkron dengan backend PHP dalam format JSON tanpa me-reload seluruh halaman, sehingga cocok membangun antarmuka interaktif seperti kuis bergaya game."
        ]
    ]
];

$pdo->beginTransaction();
try {
    foreach ($demoDocs as $doc) {
        $del = $pdo->prepare("DELETE FROM pdf_documents WHERE filename = ?");
        $del->execute([$doc['filename']]);

        $insDoc = $pdo->prepare("INSERT INTO pdf_documents (filename, title, total_pages, file_size_kb) VALUES (?, ?, ?, ?)");
        $insDoc->execute([$doc['filename'], $doc['title'], count($doc['pages']), 512]);
        $docId = (int)$pdo->lastInsertId();

        $insChunk = $pdo->prepare("INSERT INTO pdf_chunks (document_id, page_number, content, word_count) VALUES (?, ?, ?, ?)");
        foreach ($doc['pages'] as $pageNum => $text) {
            $insChunk->execute([$docId, $pageNum, $text, str_word_count($text)]);
        }
    }
    $pdo->commit();
    echo "[OK] Data demo 2 PDF berhasil dimasukkan ke MySQL!\n";
    echo "Catatan: Saat siap pakai PDF asli, jalankan 'php cli/import_pdf.php' atau hapus data demo di phpMyAdmin.\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    echo "[ERROR] " . $e->getMessage() . "\n";
}
###__ENDFILE__###

###__FILE:api/get_status.php__###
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
    SELECT player_name, total_questions, correct_count, score, max_streak, rank_grade, finished_at
    FROM quiz_sessions
    WHERE status = 'finished'
    ORDER BY score DESC, finished_at DESC
    LIMIT 8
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
###__ENDFILE__###

###__FILE:api/chat.php__###
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/pdf_search.php';
require_once __DIR__ . '/../includes/ai_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$input    = json_decode(file_get_contents('php://input'), true) ?? [];
$question = trim($input['question'] ?? '');
$pdfScope = trim($input['pdf_scope'] ?? 'all');

if ($question === '') {
    jsonResponse(['success' => false, 'error' => 'Pertanyaan tidak boleh kosong.'], 400);
}

$chunks = searchRelevantChunks($question, $pdfScope, MAX_BOT_CHUNKS);
if (empty($chunks)) {
    jsonResponse([
        'success' => true,
        'answer'  => 'Maaf, saya tidak menemukan informasi yang cocok di dalam file PDF yang tersimpan di database. Coba gunakan kata kunci lain yang lebih spesifik sesuai isi PDF.',
        'sources' => []
    ]);
}

$contextText = formatChunksForPrompt($chunks, 2400);

$prompt = <<<PROMPT
Kamu adalah asisten AI cerdas yang HANYA boleh menjawab berdasarkan kutipan dokumen PDF di bawah ini.
Aturan ketat:
1. Jawab pertanyaan pengguna dengan bahasa Indonesia yang jelas, terstruktur, dan akurat.
2. DILARANG mengarang fakta di luar konteks PDF yang diberikan. Jika informasi tidak cukup, katakan jujur bagian mana yang tidak ditemukan.
3. Di dalam jawaban, sebutkan sumber file dan nomor halaman setiap kali mengutip fakta (contoh: [NamaFile.pdf, Hal. 45]).

=== KONTEN REFERENSI DARI PDF ===
{$contextText}

=== PERTANYAAN PENGGUNA ===
{$question}
PROMPT;

$aiRes = callGeminiAPI($prompt, false, 0.3);
if (!$aiRes['success']) {
    jsonResponse(['success' => false, 'error' => $aiRes['error']], 500);
}

$sources = array_map(function ($c) {
    return [
        'filename' => $c['filename'],
        'page'     => (int)$c['page_number'],
        'snippet'  => mb_substr(trim($c['content']), 0, 180) . '...'
    ];
}, $chunks);

// Simpan riwayat chat ke SQL
$pdo = getDB();
$stmt = $pdo->prepare("
    INSERT INTO bot_history (pdf_scope, user_question, bot_answer, sources_json)
    VALUES (?, ?, ?, ?)
");
$stmt->execute([
    $pdfScope,
    $question,
    $aiRes['text'],
    json_encode($sources, JSON_UNESCAPED_UNICODE)
]);

jsonResponse([
    'success' => true,
    'answer'  => $aiRes['text'],
    'sources' => $sources
]);
###__ENDFILE__###

###__FILE:api/generate_quiz.php__###
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/pdf_search.php';
require_once __DIR__ . '/../includes/ai_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$input       = json_decode(file_get_contents('php://input'), true) ?? [];
$playerName  = trim($input['player_name'] ?? 'Pemain');
$numQuest    = (int)($input['num_questions'] ?? 5);
$pdfScope    = trim($input['pdf_scope'] ?? 'all');
$topicFilter = trim($input['topic_filter'] ?? '');
$difficulty  = ($input['difficulty'] ?? 'normal') === 'hard' ? 'hard' : 'normal';

if ($playerName === '') {
    $playerName = 'Pemain';
}
$playerName = mb_substr($playerName, 0, 60);
$numQuest   = max(1, min(10, $numQuest));

// Ambil materi dari 2 PDF di SQL
$chunkSampleCount = min(MAX_QUIZ_CONTEXT_CHUNKS, max(4, $numQuest + 2));
$chunks = sampleChunksForQuiz($pdfScope, $topicFilter, $chunkSampleCount);

if (empty($chunks)) {
    jsonResponse([
        'success' => false,
        'error'   => 'Database PDF masih kosong! Jalankan run_import_pdf.bat (atau php cli/seed_demo.php untuk uji coba) terlebih dahulu.'
    ], 400);
}

$contextText = formatChunksForPrompt($chunks, 2000);
$diffInstruction = $difficulty === 'hard'
    ? 'Buat pertanyaan tingkat SULIT (analitis, detail spesifik, pengecoh pilihan ganda sangat mirip dan menantang).'
    : 'Buat pertanyaan tingkat NORMAL (pemahaman konsep utama, jelas, dan informatif).';

$prompt = <<<PROMPT
Kamu adalah pembuat soal kuis game edukatif profesional berbasis dokumen PDF.
Buat TEPAT {$numQuest} soal pilihan ganda (A, B, C, D) yang 100% bersumber dari teks PDF di bawah ini.

Aturan wajib:
1. {$diffInstruction}
2. Gunakan Bahasa Indonesia yang baik dan enak dibaca.
3. Setiap soal HARUS menyertakan kutipan kalimat asli singkat dari PDF (source_quote), nama file persis sesuai header SUMBER (source_file), dan nomor halaman persis sesuai header HALAMAN (source_page).
4. Kunci jawaban (correct_option) hanya boleh huruf kapital: "A", "B", "C", atau "D". Variasikan posisi kunci jawaban agar acak.
5. Keluarkan HANYA JSON valid dengan struktur persis berikut:
{
  "questions": [
    {
      "question": "Teks pertanyaan?",
      "options": {
        "A": "Pilihan A",
        "B": "Pilihan B",
        "C": "Pilihan C",
        "D": "Pilihan D"
      },
      "correct_option": "B",
      "explanation": "Penjelasan singkat mengapa jawaban ini benar berdasarkan PDF.",
      "source_quote": "Kutipan kalimat asli dari PDF yang membuktikan jawaban.",
      "source_file": "NamaFile.pdf",
      "source_page": 12
    }
  ]
}

=== SUMBER MATERI PDF ===
{$contextText}
PROMPT;

$aiRes = callGeminiAPI($prompt, true, 0.5);
if (!$aiRes['success']) {
    jsonResponse(['success' => false, 'error' => $aiRes['error']], 500);
}

$questionsData = $aiRes['data']['questions'] ?? [];
if (!is_array($questionsData) || empty($questionsData)) {
    jsonResponse(['success' => false, 'error' => 'AI tidak mengembalikan daftar soal yang valid. Coba ulangi.'], 500);
}

// Batasi tepat sesuai permintaan
$questionsData = array_slice($questionsData, 0, $numQuest);

$pdo = getDB();
$pdo->beginTransaction();

try {
    $stmtSession = $pdo->prepare("
        INSERT INTO quiz_sessions (player_name, pdf_scope, topic_filter, difficulty, total_questions)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmtSession->execute([
        $playerName,
        $pdfScope,
        $topicFilter !== '' ? $topicFilter : null,
        $difficulty,
        count($questionsData)
    ]);
    $sessionId = (int)$pdo->lastInsertId();

    $stmtQ = $pdo->prepare("
        INSERT INTO quiz_questions (
            session_id, question_number, question_text,
            option_a, option_b, option_c, option_d,
            correct_option, explanation, source_quote, source_file, source_page
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $clientQuestions = [];
    $qNum = 1;

    foreach ($questionsData as $q) {
        $opts = $q['options'] ?? [];
        $correct = strtoupper(trim($q['correct_option'] ?? 'A'));
        if (!in_array($correct, ['A', 'B', 'C', 'D'], true)) {
            $correct = 'A';
        }

        $qText = trim($q['question'] ?? 'Pertanyaan tidak tersedia');
        $optA  = trim($opts['A'] ?? '-');
        $optB  = trim($opts['B'] ?? '-');
        $optC  = trim($opts['C'] ?? '-');
        $optD  = trim($opts['D'] ?? '-');
        $expl  = trim($q['explanation'] ?? '');
        $quote = trim($q['source_quote'] ?? '');
        $sFile = trim($q['source_file'] ?? ($chunks[0]['filename'] ?? 'Dokumen.pdf'));
        $sPage = max(1, (int)($q['source_page'] ?? ($chunks[0]['page_number'] ?? 1)));

        $stmtQ->execute([
            $sessionId, $qNum, $qText,
            $optA, $optB, $optC, $optD,
            $correct, $expl, $quote, $sFile, $sPage
        ]);
        $qId = (int)$pdo->lastInsertId();

        // Kirim ke frontend TANPA kunci jawaban agar tidak bisa dicurangi via Inspect Element
        $clientQuestions[] = [
            'id'              => $qId,
            'question_number' => $qNum,
            'question_text'   => $qText,
            'options'         => [
                'A' => $optA,
                'B' => $optB,
                'C' => $optC,
                'D' => $optD
            ]
        ];
        $qNum++;
    }

    $pdo->commit();

    jsonResponse([
        'success'         => true,
        'session_id'      => $sessionId,
        'player_name'     => $playerName,
        'total_questions' => count($clientQuestions),
        'difficulty'      => $difficulty,
        'questions'       => $clientQuestions
    ]);
} catch (Throwable $e) {
    $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => 'Gagal menyimpan sesi kuis: ' . $e->getMessage()], 500);
}
###__ENDFILE__###

###__FILE:api/check_answer.php__###
<?php
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$input         = json_decode(file_get_contents('php://input'), true) ?? [];
$sessionId     = (int)($input['session_id'] ?? 0);
$questionId    = (int)($input['question_id'] ?? 0);
$selected      = strtoupper(trim($input['selected_option'] ?? ''));
$currentStreak = max(0, (int)($input['current_streak'] ?? 0));

if ($sessionId <= 0 || $questionId <= 0 || !in_array($selected, ['A', 'B', 'C', 'D'], true)) {
    jsonResponse(['success' => false, 'error' => 'Parameter jawaban tidak valid.'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare("
    SELECT q.*, s.difficulty
    FROM quiz_questions q
    INNER JOIN quiz_sessions s ON s.id = q.session_id
    WHERE q.id = ? AND q.session_id = ?
");
$stmt->execute([$questionId, $sessionId]);
$q = $stmt->fetch();

if (!$q) {
    jsonResponse(['success' => false, 'error' => 'Soal tidak ditemukan.'], 404);
}

// Cegah menjawab ulang soal yang sama
if ($q['user_option'] !== null) {
    $optMap = [
        'A' => $q['option_a'],
        'B' => $q['option_b'],
        'C' => $q['option_c'],
        'D' => $q['option_d'],
    ];
    jsonResponse([
        'success'         => true,
        'already_answered'=> true,
        'is_correct'      => (bool)$q['is_correct'],
        'correct_option'  => $q['correct_option'],
        'correct_text'    => $optMap[$q['correct_option']] ?? '',
        'points_earned'   => 0,
        'new_streak'      => $currentStreak,
        'explanation'     => $q['explanation'],
        'source_quote'    => $q['source_quote'],
        'source_file'     => $q['source_file'],
        'source_page'     => (int)$q['source_page']
    ]);
}

$isCorrect = ($selected === $q['correct_option']);
$newStreak = $isCorrect ? ($currentStreak + 1) : 0;

// Sistem poin game: 100 poin dasar (150 jika Hard) + bonus combo streak
$basePoint    = ($q['difficulty'] === 'hard') ? 150 : 100;
$comboBonus   = $isCorrect ? (($newStreak - 1) * 25) : 0;
$pointsEarned = $isCorrect ? ($basePoint + $comboBonus) : 0;

$pdo->beginTransaction();
try {
    $updQ = $pdo->prepare("
        UPDATE quiz_questions
        SET user_option = ?, is_correct = ?, answered_at = NOW()
        WHERE id = ?
    ");
    $updQ->execute([$selected, $isCorrect ? 1 : 0, $questionId]);

    $updS = $pdo->prepare("
        UPDATE quiz_sessions
        SET correct_count = correct_count + ?,
            score = score + ?,
            max_streak = GREATEST(max_streak, ?)
        WHERE id = ?
    ");
    $updS->execute([$isCorrect ? 1 : 0, $pointsEarned, $newStreak, $sessionId]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    jsonResponse(['success' => false, 'error' => 'Gagal menyimpan jawaban: ' . $e->getMessage()], 500);
}

$optMap = [
    'A' => $q['option_a'],
    'B' => $q['option_b'],
    'C' => $q['option_c'],
    'D' => $q['option_d'],
];

jsonResponse([
    'success'        => true,
    'is_correct'     => $isCorrect,
    'correct_option' => $q['correct_option'],
    'correct_text'   => $optMap[$q['correct_option']] ?? '',
    'points_earned'  => $pointsEarned,
    'combo_bonus'    => $comboBonus,
    'new_streak'     => $newStreak,
    'explanation'    => $q['explanation'],
    'source_quote'   => $q['source_quote'],
    'source_file'    => $q['source_file'],
    'source_page'    => (int)$q['source_page']
]);
###__ENDFILE__###

###__FILE:api/finish_quiz.php__###
<?php
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$input     = json_decode(file_get_contents('php://input'), true) ?? [];
$sessionId = (int)($input['session_id'] ?? 0);

if ($sessionId <= 0) {
    jsonResponse(['success' => false, 'error' => 'Session ID tidak valid.'], 400);
}

$pdo = getDB();
$stmt = $pdo->prepare("SELECT * FROM quiz_sessions WHERE id = ?");
$stmt->execute([$sessionId]);
$session = $stmt->fetch();

if (!$session) {
    jsonResponse(['success' => false, 'error' => 'Sesi kuis tidak ditemukan.'], 404);
}

$total   = max(1, (int)$session['total_questions']);
$correct = (int)$session['correct_count'];
$acc     = round(($correct / $total) * 100);

// Tentukan Rank Game berdasarkan akurasi
if ($acc >= 90) {
    $rank = 'S - Grandmaster';
} elseif ($acc >= 75) {
    $rank = 'A - Expert';
} elseif ($acc >= 60) {
    $rank = 'B - Scholar';
} elseif ($acc >= 40) {
    $rank = 'C - Explorer';
} else {
    $rank = 'D - Rookie';
}

$upd = $pdo->prepare("
    UPDATE quiz_sessions
    SET status = 'finished', rank_grade = ?, finished_at = NOW()
    WHERE id = ?
");
$upd->execute([$rank, $sessionId]);

// Ambil seluruh detail soal & referensi asli PDF untuk layar review akhir
$qStmt = $pdo->prepare("
    SELECT
        question_number, question_text,
        option_a, option_b, option_c, option_d,
        correct_option, user_option, is_correct,
        explanation, source_quote, source_file, source_page
    FROM quiz_questions
    WHERE session_id = ?
    ORDER BY question_number ASC
");
$qStmt->execute([$sessionId]);
$questions = $qStmt->fetchAll();

$review = array_map(function ($row) {
    $opts = [
        'A' => $row['option_a'],
        'B' => $row['option_b'],
        'C' => $row['option_c'],
        'D' => $row['option_d'],
    ];
    return [
        'question_number' => (int)$row['question_number'],
        'question_text'   => $row['question_text'],
        'user_option'     => $row['user_option'],
        'user_text'       => $opts[$row['user_option']] ?? '-',
        'correct_option'  => $row['correct_option'],
        'correct_text'    => $opts[$row['correct_option']] ?? '-',
        'is_correct'      => (bool)$row['is_correct'],
        'explanation'     => $row['explanation'],
        'source_quote'    => $row['source_quote'],
        'source_file'     => $row['source_file'],
        'source_page'     => (int)$row['source_page']
    ];
}, $questions);

jsonResponse([
    'success' => true,
    'summary' => [
        'player_name'     => $session['player_name'],
        'total_questions' => $total,
        'correct_count'   => $correct,
        'wrong_count'     => $total - $correct,
        'accuracy'        => $acc,
        'score'           => (int)$session['score'],
        'max_streak'      => (int)$session['max_streak'],
        'rank_grade'      => $rank,
        'difficulty'      => $session['difficulty']
    ],
    'review' => $review
]);
###__ENDFILE__###

###__FILE:index.php__###
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PDF Quest — Bot & Game Kuis Berbasis 2 PDF</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="bg-orb orb-1"></div>
    <div class="bg-orb orb-2"></div>

    <div class="app-shell">
        <!-- HEADER NAV -->
        <header class="topbar">
            <div class="brand">
                <div class="brand-icon">⚡</div>
                <div>
                    <h1>PDF Quest</h1>
                    <p class="brand-sub">AI Quiz Arena & Bot Referensi 2 PDF</p>
                </div>
            </div>

            <nav class="mode-switch">
                <button class="mode-btn active" data-tab="quiz" id="tabQuizBtn">🎮 Mode Kuis Game</button>
                <button class="mode-btn" data-tab="bot" id="tabBotBtn">🤖 Bot Tanya Jawab</button>
            </nav>

            <div class="topbar-actions">
                <button id="soundToggleBtn" class="icon-pill" title="Suara Efek Game">🔊 SFX ON</button>
                <div id="dbStatusBadge" class="status-pill loading">Memeriksa DB...</div>
            </div>
        </header>

        <!-- ALERT BANNER (Jika API Key atau PDF belum siap) -->
        <div id="setupAlert" class="setup-alert hidden"></div>

        <!-- ==================== TAB 1: MODE KUIS GAME ==================== -->
        <main id="quizTab" class="tab-panel active">

            <!-- VIEW A: LOBBY KUIS -->
            <section id="lobbyView" class="grid-lobby">
                <div class="card hero-card">
                    <div class="card-badge">ARENA PERSIAPAN</div>
                    <h2>Uji Pemahaman dari 2 File PDF</h2>
                    <p class="muted">
                        Soal akan dibuat langsung dari isi PDF di database MySQL, muncul <strong>satu per satu</strong> seperti game, lengkap dengan poin combo, skor akhir, dan kutipan halaman asli.
                    </p>

                    <form id="quizSetupForm" class="setup-form">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="playerName">Nama Pemain</label>
                                <input type="text" id="playerName" placeholder="Masukkan namamu..." value="Challenger" maxlength="40" required>
                            </div>
                            <div class="form-group">
                                <label for="pdfScope">Sumber PDF</label>
                                <select id="pdfScope">
                                    <option value="all">Semua File PDF (Gabungan)</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Jumlah Pertanyaan: <strong id="qCountDisplay" class="accent-text">5 Soal</strong></label>
                            <div class="quest-selector" id="questSelector">
                                <button type="button" class="q-chip" data-val="1">1</button>
                                <button type="button" class="q-chip" data-val="2">2</button>
                                <button type="button" class="q-chip" data-val="3">3</button>
                                <button type="button" class="q-chip" data-val="4">4</button>
                                <button type="button" class="q-chip active" data-val="5">5</button>
                                <button type="button" class="q-chip" data-val="6">6</button>
                                <button type="button" class="q-chip" data-val="7">7</button>
                                <button type="button" class="q-chip" data-val="8">8</button>
                                <button type="button" class="q-chip" data-val="9">9</button>
                                <button type="button" class="q-chip" data-val="10">10</button>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="topicFilter">Filter Topik / Bab (Opsional)</label>
                                <input type="text" id="topicFilter" placeholder="Kosongkan untuk acak seluruh halaman...">
                            </div>
                            <div class="form-group">
                                <label>Tingkat Kesulitan</label>
                                <div class="diff-toggle">
                                    <button type="button" class="diff-btn active" data-diff="normal">⭐ Normal (100 XP)</button>
                                    <button type="button" class="diff-btn" data-diff="hard">🔥 Hard (150 XP)</button>
                                </div>
                            </div>
                        </div>

                        <button type="submit" id="startQuizBtn" class="btn-primary btn-glow">
                            🚀 MULAI PERMAINAN
                        </button>
                    </form>
                </div>

                <!-- SIDEBAR INFO PDF & LEADERBOARD -->
                <div class="side-stack">
                    <div class="card">
                        <h3>📚 Dokumen Terindeks di MySQL</h3>
                        <div id="docList" class="doc-list">
                            <p class="muted small">Memuat daftar PDF...</p>
                        </div>
                    </div>

                    <div class="card">
                        <h3>🏆 Papan Skor Terakhir</h3>
                        <div id="leaderboardList" class="leaderboard-list">
                            <p class="muted small">Belum ada riwayat permainan.</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- VIEW B: LOADING ARENA -->
            <section id="loadingView" class="card center-card hidden">
                <div class="spinner-ring"></div>
                <h3>Meracik Soal dari Database PDF...</h3>
                <p class="muted" id="loadingSubtext">Mengambil halaman relevan & menyusun pertanyaan + referensi asli.</p>
            </section>

            <!-- VIEW C: ARENA BERMAIN (SOAL SATU PER SATU) -->
            <section id="arenaView" class="arena-wrap hidden">
                <div class="hud-bar">
                    <div class="hud-item">
                        <span class="hud-label">PROGRES</span>
                        <span class="hud-value" id="hudProgress">1 / 5</span>
                    </div>
                    <div class="hud-progress-track">
                        <div class="hud-progress-fill" id="hudProgressBar" style="width: 20%;"></div>
                    </div>
                    <div class="hud-item">
                        <span class="hud-label">SKOR</span>
                        <span class="hud-value gold" id="hudScore">0</span>
                    </div>
                    <div class="hud-item">
                        <span class="hud-label">STREAK</span>
                        <span class="hud-value fire" id="hudStreak">🔥 0</span>
                    </div>
                    <div class="hud-item">
                        <span class="hud-label">WAKTU</span>
                        <span class="hud-value" id="hudTimer">00:00</span>
                    </div>
                </div>

                <div class="card question-card" id="questionCard">
                    <div class="q-meta">
                        <span class="q-badge" id="qBadge">SOAL #1</span>
                        <span class="q-hint">Shortcut keyboard: A / B / C / D</span>
                    </div>

                    <h2 id="questionText" class="q-text">Memuat soal...</h2>

                    <div class="options-grid" id="optionsGrid">
                        <!-- Diisi JS -->
                    </div>

                    <!-- FEEDBACK INSTAN SETELAH MENJAWAB -->
                    <div id="answerFeedback" class="feedback-box hidden">
                        <div class="feedback-head">
                            <span id="feedbackTitle" class="feedback-title"></span>
                            <span id="feedbackPoints" class="feedback-points"></span>
                        </div>
                        <p id="feedbackExplanation" class="feedback-expl"></p>
                        <div class="source-callout">
                            <div class="source-tag" id="feedbackSourceMeta">📄 Sumber PDF</div>
                            <blockquote id="feedbackQuote"></blockquote>
                        </div>
                        <div class="feedback-actions">
                            <button id="nextQuestionBtn" class="btn-primary">Soal Berikutnya →</button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- VIEW D: LAYAR HASIL AKHIR & REVIEW JAWABAN ASLI -->
            <section id="resultView" class="hidden">
                <div class="card result-hero">
                    <div class="rank-pill" id="resRank">S - Grandmaster</div>
                    <h2 id="resHeadline">Misi Selesai!</h2>

                    <div class="stats-grid">
                        <div class="stat-box">
                            <span class="stat-label">SKOR AKHIR</span>
                            <strong class="stat-val gold" id="resScore">0</strong>
                        </div>
                        <div class="stat-box">
                            <span class="stat-label">AKURASI</span>
                            <strong class="stat-val green" id="resAccuracy">0%</strong>
                        </div>
                        <div class="stat-box">
                            <span class="stat-label">BENAR / SALAH</span>
                            <strong class="stat-val" id="resCorrectWrong">0 / 0</strong>
                        </div>
                        <div class="stat-box">
                            <span class="stat-label">MAX COMBO</span>
                            <strong class="stat-val fire" id="resStreak">🔥 0</strong>
                        </div>
                    </div>

                    <div class="result-actions">
                        <button id="playAgainBtn" class="btn-primary btn-glow">🔄 Main Lagi</button>
                    </div>
                </div>

                <div class="card review-section">
                    <h3>📖 Pembahasan & Jawaban Asli Berdasarkan 2 PDF</h3>
                    <div id="reviewList" class="review-list">
                        <!-- Diisi JS -->
                    </div>
                </div>
            </section>

        </main>

        <!-- ==================== TAB 2: BOT TANYA JAWAB ==================== -->
        <main id="botTab" class="tab-panel">
            <section class="card chat-shell">
                <div class="chat-header">
                    <div>
                        <h2>🤖 Bot Referensi 2 PDF</h2>
                        <p class="muted small">Ajukan pertanyaan apa pun — bot mencari halaman relevan di MySQL lalu menjawab disertai sitasi halaman asli.</p>
                    </div>
                    <select id="botPdfScope" class="compact-select">
                        <option value="all">Cari di Semua PDF</option>
                    </select>
                </div>

                <div id="chatMessages" class="chat-messages">
                    <div class="msg bot">
                        <div class="msg-bubble">
                            Halo! Saya siap membantu menjawab pertanyaan berdasarkan 2 file PDF yang sudah diindeks di MySQL. Silakan ketik pertanyaanmu di bawah.
                        </div>
                    </div>
                </div>

                <form id="chatForm" class="chat-input-bar">
                    <input type="text" id="chatInput" placeholder="Tanyakan isi dokumen PDF... (misal: Jelaskan konsep utama pada bab 2)" autocomplete="off" required>
                    <button type="submit" id="chatSendBtn" class="btn-primary">Kirim ➤</button>
                </form>
            </section>
        </main>
    </div>

    <script src="assets/js/app.js"></script>
</body>
</html>
###__ENDFILE__###

###__FILE:assets/css/style.css__###
/* ============================================================
   PDF QUEST — COZY DARK ARCADE UI (Enak di Mata & Responsif)
   ============================================================ */
:root {
    --bg-main: #0f1424;
    --bg-card: rgba(24, 31, 56, 0.88);
    --bg-card-solid: #181f38;
    --bg-elevated: #212b4d;
    --border: rgba(148, 163, 214, 0.16);
    --text-main: #eef2ff;
    --text-muted: #9aa7c7;
    --accent: #6c8cff;
    --accent-2: #a855f7;
    --green: #34d399;
    --red: #fb7185;
    --gold: #fbbf24;
    --fire: #fb923c;
    --radius: 18px;
    --shadow: 0 18px 42px rgba(5, 8, 20, 0.45);
}

* { box-sizing: border-box; margin: 0; padding: 0; }

body {
    font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    background: var(--bg-main);
    color: var(--text-main);
    min-height: 100vh;
    line-height: 1.55;
    overflow-x: hidden;
}

/* Soft ambient background orbs */
.bg-orb {
    position: fixed;
    border-radius: 50%;
    filter: blur(95px);
    opacity: 0.25;
    z-index: -1;
    pointer-events: none;
}
.orb-1 { width: 420px; height: 420px; background: #4f46e5; top: -120px; left: -100px; }
.orb-2 { width: 380px; height: 380px; background: #0ea5e9; bottom: -120px; right: -80px; }

.app-shell {
    max-width: 1120px;
    margin: 0 auto;
    padding: 20px 18px 48px;
}

/* TOPBAR */
.topbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 14px 20px;
    backdrop-filter: blur(12px);
    box-shadow: var(--shadow);
    margin-bottom: 20px;
}

.brand { display: flex; align-items: center; gap: 12px; }
.brand-icon {
    width: 44px; height: 44px;
    border-radius: 13px;
    background: linear-gradient(135deg, var(--accent), var(--accent-2));
    display: grid; place-items: center;
    font-size: 22px;
    box-shadow: 0 6px 18px rgba(108, 140, 255, 0.35);
}
.brand h1 { font-size: 1.25rem; letter-spacing: 0.3px; }
.brand-sub { font-size: 0.8rem; color: var(--text-muted); }

.mode-switch {
    display: flex;
    background: rgba(15, 20, 36, 0.7);
    padding: 4px;
    border-radius: 12px;
    border: 1px solid var(--border);
}
.mode-btn {
    border: none;
    background: transparent;
    color: var(--text-muted);
    padding: 9px 16px;
    border-radius: 9px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}
.mode-btn.active {
    background: linear-gradient(135deg, var(--accent), var(--accent-2));
    color: #fff;
    box-shadow: 0 4px 14px rgba(108, 140, 255, 0.35);
}

.topbar-actions { display: flex; align-items: center; gap: 10px; }
.icon-pill, .status-pill {
    font-size: 0.8rem;
    font-weight: 600;
    padding: 7px 12px;
    border-radius: 999px;
    border: 1px solid var(--border);
    background: var(--bg-elevated);
    color: var(--text-main);
}
.icon-pill { cursor: pointer; }
.status-pill.ok { border-color: rgba(52, 211, 153, 0.45); color: var(--green); }
.status-pill.warn { border-color: rgba(251, 191, 36, 0.45); color: var(--gold); }

/* ALERT */
.setup-alert {
    background: rgba(251, 191, 36, 0.12);
    border: 1px solid rgba(251, 191, 36, 0.45);
    color: #fde68a;
    padding: 14px 18px;
    border-radius: 14px;
    margin-bottom: 18px;
    font-size: 0.92rem;
}

.hidden { display: none !important; }
.tab-panel { display: none; }
.tab-panel.active { display: block; animation: fadeIn 0.25s ease; }

/* CARDS & LAYOUT */
.card {
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 24px;
    box-shadow: var(--shadow);
    backdrop-filter: blur(10px);
}
.muted { color: var(--text-muted); }
.small { font-size: 0.86rem; }
.accent-text { color: var(--accent); }

.grid-lobby {
    display: grid;
    grid-template-columns: 1.45fr 1fr;
    gap: 20px;
}
.side-stack { display: flex; flex-direction: column; gap: 20px; }

.card-badge {
    display: inline-block;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 1px;
    color: var(--accent);
    background: rgba(108, 140, 255, 0.14);
    padding: 4px 10px;
    border-radius: 999px;
    margin-bottom: 10px;
}
.hero-card h2 { font-size: 1.55rem; margin-bottom: 8px; }

/* FORMS */
.setup-form { margin-top: 20px; display: flex; flex-direction: column; gap: 16px; }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.form-group { display: flex; flex-direction: column; gap: 7px; }
.form-group label { font-size: 0.86rem; font-weight: 600; color: #cbd5f5; }

input[type="text"], select {
    background: rgba(15, 20, 36, 0.85);
    border: 1px solid var(--border);
    color: var(--text-main);
    padding: 11px 14px;
    border-radius: 12px;
    font-size: 0.95rem;
    outline: none;
    transition: border-color 0.2s;
}
input[type="text"]:focus, select:focus { border-color: var(--accent); }

/* 1-10 QUESTION CHIPS */
.quest-selector {
    display: grid;
    grid-template-columns: repeat(10, 1fr);
    gap: 7px;
}
.q-chip {
    padding: 10px 0;
    border-radius: 11px;
    border: 1px solid var(--border);
    background: rgba(15, 20, 36, 0.75);
    color: var(--text-muted);
    font-weight: 700;
    cursor: pointer;
    transition: all 0.18s ease;
}
.q-chip:hover { border-color: var(--accent); color: #fff; transform: translateY(-2px); }
.q-chip.active {
    background: linear-gradient(135deg, var(--accent), var(--accent-2));
    color: #fff;
    border-color: transparent;
    box-shadow: 0 5px 15px rgba(108, 140, 255, 0.4);
}

.diff-toggle { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.diff-btn {
    padding: 10px;
    border-radius: 11px;
    border: 1px solid var(--border);
    background: rgba(15, 20, 36, 0.75);
    color: var(--text-muted);
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
}
.diff-btn.active {
    background: rgba(108, 140, 255, 0.2);
    border-color: var(--accent);
    color: #fff;
}

.btn-primary {
    border: none;
    background: linear-gradient(135deg, var(--accent), var(--accent-2));
    color: #fff;
    font-weight: 700;
    font-size: 1rem;
    padding: 13px 22px;
    border-radius: 13px;
    cursor: pointer;
    transition: transform 0.15s ease, box-shadow 0.2s ease;
}
.btn-primary:hover { transform: translateY(-2px); box-shadow: 0 10px 26px rgba(108, 140, 255, 0.45); }
.btn-primary:disabled { opacity: 0.55; cursor: not-allowed; transform: none; }

/* DOC LIST & LEADERBOARD */
.card h3 { font-size: 1.05rem; margin-bottom: 12px; }
.doc-item, .lb-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 12px;
    border-radius: 11px;
    background: rgba(15, 20, 36, 0.65);
    border: 1px solid var(--border);
    margin-bottom: 8px;
    font-size: 0.88rem;
}
.doc-pages { color: var(--green); font-weight: 700; font-size: 0.82rem; }
.lb-score { color: var(--gold); font-weight: 700; }

/* LOADING */
.center-card { text-align: center; padding: 54px 24px; }
.spinner-ring {
    width: 54px; height: 54px;
    border: 5px solid rgba(108, 140, 255, 0.2);
    border-top-color: var(--accent);
    border-radius: 50%;
    margin: 0 auto 18px;
    animation: spin 0.85s linear infinite;
}

/* ARENA HUD */
.hud-bar {
    display: flex;
    align-items: center;
    gap: 18px;
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 14px 20px;
    margin-bottom: 18px;
}
.hud-item { display: flex; flex-direction: column; min-width: 70px; }
.hud-label { font-size: 0.68rem; letter-spacing: 0.9px; color: var(--text-muted); font-weight: 700; }
.hud-value { font-size: 1.12rem; font-weight: 800; }
.gold { color: var(--gold); }
.green { color: var(--green); }
.fire { color: var(--fire); }

.hud-progress-track {
    flex: 1;
    height: 12px;
    background: rgba(15, 20, 36, 0.9);
    border-radius: 999px;
    overflow: hidden;
    border: 1px solid var(--border);
}
.hud-progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #38bdf8, #818cf8, #c084fc);
    border-radius: 999px;
    transition: width 0.35s ease;
}

/* QUESTION CARD */
.question-card { animation: slideUp 0.28s ease; }
.q-meta { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
.q-badge {
    background: rgba(108, 140, 255, 0.2);
    color: var(--accent);
    font-weight: 800;
    font-size: 0.78rem;
    padding: 5px 12px;
    border-radius: 999px;
}
.q-hint { font-size: 0.78rem; color: var(--text-muted); }
.q-text { font-size: 1.32rem; margin-bottom: 22px; line-height: 1.5; }

.options-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 13px; }
.opt-btn {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    text-align: left;
    padding: 16px;
    border-radius: 14px;
    border: 1px solid var(--border);
    background: rgba(15, 20, 36, 0.75);
    color: var(--text-main);
    font-size: 0.98rem;
    cursor: pointer;
    transition: all 0.18s ease;
}
.opt-btn:hover:not(:disabled) {
    border-color: var(--accent);
    background: rgba(108, 140, 255, 0.14);
    transform: translateY(-2px);
}
.opt-btn:disabled { cursor: default; }
.opt-key {
    min-width: 30px; height: 30px;
    border-radius: 9px;
    background: var(--bg-elevated);
    display: grid; place-items: center;
    font-weight: 800;
    color: var(--accent);
}
.opt-btn.correct {
    border-color: var(--green);
    background: rgba(52, 211, 153, 0.18);
}
.opt-btn.correct .opt-key { background: var(--green); color: #06281c; }
.opt-btn.wrong {
    border-color: var(--red);
    background: rgba(251, 113, 133, 0.18);
    animation: shake 0.35s ease;
}
.opt-btn.wrong .opt-key { background: var(--red); color: #360812; }

/* FEEDBACK BOX */
.feedback-box {
    margin-top: 22px;
    padding: 18px 20px;
    border-radius: 15px;
    background: rgba(15, 20, 36, 0.85);
    border: 1px solid var(--border);
    animation: fadeIn 0.25s ease;
}
.feedback-box.is-correct { border-color: rgba(52, 211, 153, 0.55); }
.feedback-box.is-wrong { border-color: rgba(251, 113, 133, 0.55); }
.feedback-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
.feedback-title { font-weight: 800; font-size: 1.05rem; }
.feedback-points { font-weight: 800; color: var(--gold); }
.feedback-expl { margin-bottom: 12px; color: #dbe4ff; }

.source-callout {
    background: rgba(108, 140, 255, 0.08);
    border-left: 3px solid var(--accent);
    padding: 10px 14px;
    border-radius: 0 10px 10px 0;
    margin-bottom: 16px;
}
.source-tag { font-size: 0.78rem; font-weight: 700; color: var(--accent); margin-bottom: 4px; }
.source-callout blockquote { font-size: 0.88rem; color: var(--text-muted); font-style: italic; }
.feedback-actions { display: flex; justify-content: flex-end; }

/* RESULT VIEW */
.result-hero { text-align: center; margin-bottom: 20px; }
.rank-pill {
    display: inline-block;
    padding: 8px 20px;
    border-radius: 999px;
    background: linear-gradient(135deg, #f59e0b, #ec4899);
    color: #fff;
    font-weight: 800;
    font-size: 1.05rem;
    margin-bottom: 12px;
    box-shadow: 0 8px 24px rgba(245, 158, 11, 0.35);
}
.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin: 22px 0;
}
.stat-box {
    background: rgba(15, 20, 36, 0.75);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 16px;
}
.stat-label { display: block; font-size: 0.72rem; color: var(--text-muted); font-weight: 700; }
.stat-val { font-size: 1.5rem; font-weight: 800; }

.review-item {
    background: rgba(15, 20, 36, 0.72);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 16px 18px;
    margin-bottom: 14px;
}
.review-item.ok { border-left: 4px solid var(--green); }
.review-item.bad { border-left: 4px solid var(--red); }
.review-q { font-weight: 700; margin-bottom: 8px; }
.review-ans { font-size: 0.9rem; margin-bottom: 8px; }

/* BOT CHAT */
.chat-shell { display: flex; flex-direction: column; height: 74vh; min-height: 520px; padding: 0; overflow: hidden; }
.chat-header {
    display: flex; justify-content: space-between; align-items: center; gap: 12px;
    padding: 18px 22px;
    border-bottom: 1px solid var(--border);
}
.compact-select { padding: 8px 12px; font-size: 0.85rem; }
.chat-messages {
    flex: 1;
    overflow-y: auto;
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.msg { display: flex; flex-direction: column; max-width: 82%; }
.msg.user { align-self: flex-end; }
.msg.bot { align-self: flex-start; }
.msg-bubble {
    padding: 13px 16px;
    border-radius: 16px;
    white-space: pre-wrap;
    font-size: 0.94rem;
}
.msg.user .msg-bubble {
    background: linear-gradient(135deg, var(--accent), var(--accent-2));
    color: #fff;
    border-bottom-right-radius: 4px;
}
.msg.bot .msg-bubble {
    background: rgba(15, 20, 36, 0.88);
    border: 1px solid var(--border);
    border-bottom-left-radius: 4px;
}
.chat-sources {
    display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px;
}
.src-chip {
    font-size: 0.75rem;
    padding: 4px 10px;
    border-radius: 999px;
    background: rgba(108, 140, 255, 0.16);
    color: #c7d2fe;
    border: 1px solid rgba(108, 140, 255, 0.3);
}
.chat-input-bar {
    display: flex; gap: 10px;
    padding: 14px 18px;
    border-top: 1px solid var(--border);
    background: rgba(15, 20, 36, 0.6);
}
.chat-input-bar input { flex: 1; }

@keyframes spin { to { transform: rotate(360deg); } }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
@keyframes slideUp { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: translateY(0); } }
@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-6px); }
    75% { transform: translateX(6px); }
}

@media (max-width: 840px) {
    .grid-lobby, .options-grid, .form-row, .stats-grid { grid-template-columns: 1fr; }
    .quest-selector { grid-template-columns: repeat(5, 1fr); }
    .hud-bar { flex-wrap: wrap; }
}
###__ENDFILE__###

###__FILE:assets/js/app.js__###
/**
 * ============================================================
 * PDF QUEST FRONTEND ENGINE (Vanilla JS + Web Audio Game SFX)
 * ============================================================
 */

const state = {
    soundOn: true,
    selectedCount: 5,
    difficulty: 'normal',
    sessionId: null,
    questions: [],
    currentIndex: 0,
    score: 0,
    streak: 0,
    answeredCurrent: false,
    timerInterval: null,
    elapsedSeconds: 0
};

// ---------------- WEB AUDIO GAME SFX (Tanpa file MP3) ----------------
let audioCtx = null;
function playTone(freq, duration = 0.12, type = 'sine', gainVal = 0.08, delay = 0) {
    if (!state.soundOn) return;
    try {
        if (!audioCtx) {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            audioCtx = new Ctx();
        }
        const now = audioCtx.currentTime + delay;
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.type = type;
        osc.frequency.setValueAtTime(freq, now);
        gain.gain.setValueAtTime(gainVal, now);
        gain.gain.exponentialRampToValueAtTime(0.001, now + duration);
        osc.connect(gain);
        gain.connect(audioCtx.destination);
        osc.start(now);
        osc.stop(now + duration);
    } catch (_) {}
}

const sfx = {
    click: () => playTone(520, 0.06, 'triangle', 0.05),
    correct: () => {
        playTone(523.25, 0.11, 'triangle', 0.09, 0);
        playTone(659.25, 0.14, 'triangle', 0.09, 0.09);
        playTone(783.99, 0.22, 'triangle', 0.09, 0.18);
    },
    wrong: () => {
        playTone(230, 0.16, 'sawtooth', 0.07, 0);
        playTone(170, 0.24, 'sawtooth', 0.07, 0.12);
    },
    victory: () => {
        [523.25, 659.25, 783.99, 1046.5].forEach((f, i) => playTone(f, 0.22, 'triangle', 0.09, i * 0.11));
    }
};

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

// ---------------- INIT & STATUS DB ----------------
document.addEventListener('DOMContentLoaded', () => {
    bindEvents();
    loadStatus();
});

async function loadStatus() {
    const badge = document.getElementById('dbStatusBadge');
    const alertBox = document.getElementById('setupAlert');
    const docList = document.getElementById('docList');
    const lbList = document.getElementById('leaderboardList');
    const pdfScope = document.getElementById('pdfScope');
    const botPdfScope = document.getElementById('botPdfScope');

    try {
        const res = await fetch('api/get_status.php');
        const data = await res.json();

        if (!data.success) throw new Error(data.error || 'Gagal memuat status');

        const warnings = [];
        if (!data.api_key_ready) {
            warnings.push('⚠️ <strong>GEMINI_API_KEY</strong> belum diisi di <code>config/config.php</code>.');
        }
        if (data.total_docs === 0) {
            warnings.push('⚠️ Belum ada PDF di MySQL. Taruh 2 file PDF di <code>uploads/pdf/</code> lalu klik <code>run_import_pdf.bat</code> (atau jalankan <code>php cli/seed_demo.php</code> untuk uji coba).');
        }

        if (warnings.length > 0) {
            alertBox.innerHTML = warnings.join('<br>');
            alertBox.classList.remove('hidden');
            badge.textContent = `DB: ${data.total_docs} PDF`;
            badge.className = 'status-pill warn';
        } else {
            alertBox.classList.add('hidden');
            badge.textContent = `✓ ${data.total_docs} PDF (${data.total_pages} Hal)`;
            badge.className = 'status-pill ok';
        }

        // Render daftar PDF & dropdown
        pdfScope.innerHTML = '<option value="all">Semua File PDF (Gabungan)</option>';
        botPdfScope.innerHTML = '<option value="all">Cari di Semua PDF</option>';

        if (data.documents.length === 0) {
            docList.innerHTML = '<p class="muted small">Belum ada file PDF yang diimpor.</p>';
        } else {
            docList.innerHTML = data.documents.map(doc => {
                const opt = `<option value="${doc.id}">${escapeHtml(doc.filename)} (${doc.total_pages} hal)</option>`;
                pdfScope.insertAdjacentHTML('beforeend', opt);
                botPdfScope.insertAdjacentHTML('beforeend', opt);
                return `
                    <div class="doc-item">
                        <span>📄 ${escapeHtml(doc.filename)}</span>
                        <span class="doc-pages">${doc.total_pages} Hal</span>
                    </div>
                `;
            }).join('');
        }

        // Render Leaderboard
        if (data.leaderboard.length === 0) {
            lbList.innerHTML = '<p class="muted small">Belum ada skor tercatat. Jadilah yang pertama!</p>';
        } else {
            lbList.innerHTML = data.leaderboard.map((row, idx) => `
                <div class="lb-item">
                    <span><strong>#${idx + 1}</strong> ${escapeHtml(row.player_name)} <span class="muted">(${row.correct_count}/${row.total_questions})</span></span>
                    <span class="lb-score">${row.score} XP</span>
                </div>
            `).join('');
        }
    } catch (err) {
        badge.textContent = 'DB Error';
        badge.className = 'status-pill warn';
        alertBox.innerHTML = `❌ Gagal terhubung ke backend/MySQL: <code>${escapeHtml(err.message)}</code>. Pastikan Apache & MySQL di XAMPP/Laragon menyala dan <code>database/schema.sql</code> sudah diimpor.`;
        alertBox.classList.remove('hidden');
    }
}

// ---------------- EVENT BINDINGS ----------------
function bindEvents() {
    // Switch Tab (Kuis vs Bot)
    document.querySelectorAll('.mode-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            sfx.click();
            document.querySelectorAll('.mode-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            const tab = btn.dataset.tab;
            document.getElementById('quizTab').classList.toggle('active', tab === 'quiz');
            document.getElementById('botTab').classList.toggle('active', tab === 'bot');
        });
    });

    // Sound Toggle
    document.getElementById('soundToggleBtn').addEventListener('click', (e) => {
        state.soundOn = !state.soundOn;
        e.target.textContent = state.soundOn ? '🔊 SFX ON' : '🔇 SFX OFF';
        if (state.soundOn) sfx.click();
    });

    // Pilih jumlah soal 1 - 10
    document.querySelectorAll('.q-chip').forEach(chip => {
        chip.addEventListener('click', () => {
            sfx.click();
            document.querySelectorAll('.q-chip').forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            state.selectedCount = parseInt(chip.dataset.val, 10);
            document.getElementById('qCountDisplay').textContent = `${state.selectedCount} Soal`;
        });
    });

    // Pilih kesulitan
    document.querySelectorAll('.diff-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            sfx.click();
            document.querySelectorAll('.diff-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            state.difficulty = btn.dataset.diff;
        });
    });

    // Mulai Kuis
    document.getElementById('quizSetupForm').addEventListener('submit', startQuiz);

    // Soal Berikutnya
    document.getElementById('nextQuestionBtn').addEventListener('click', handleNextQuestion);

    // Main Lagi
    document.getElementById('playAgainBtn').addEventListener('click', () => {
        sfx.click();
        showQuizView('lobbyView');
        loadStatus();
    });

    // Keyboard shortcut A/B/C/D & Enter saat bermain
    document.addEventListener('keydown', (e) => {
        const arenaVisible = !document.getElementById('arenaView').classList.contains('hidden');
        if (!arenaVisible) return;

        const key = e.key.toUpperCase();
        if (!state.answeredCurrent && ['A', 'B', 'C', 'D'].includes(key)) {
            const btn = document.querySelector(`.opt-btn[data-opt="${key}"]`);
            if (btn && !btn.disabled) btn.click();
        } else if (state.answeredCurrent && e.key === 'Enter') {
            document.getElementById('nextQuestionBtn').click();
        }
    });

    // Bot Chat Form
    document.getElementById('chatForm').addEventListener('submit', sendBotMessage);
}

function showQuizView(viewId) {
    ['lobbyView', 'loadingView', 'arenaView', 'resultView'].forEach(id => {
        document.getElementById(id).classList.toggle('hidden', id !== viewId);
    });
}

// ---------------- GAME LOOP: START QUIZ ----------------
async function startQuiz(e) {
    e.preventDefault();
    sfx.click();

    const payload = {
        player_name: document.getElementById('playerName').value.trim() || 'Challenger',
        num_questions: state.selectedCount,
        pdf_scope: document.getElementById('pdfScope').value,
        topic_filter: document.getElementById('topicFilter').value.trim(),
        difficulty: state.difficulty
    };

    showQuizView('loadingView');
    document.getElementById('loadingSubtext').textContent =
        `Menyiapkan ${payload.num_questions} soal dari database PDF & menyusun referensi halaman asli...`;

    try {
        const res = await fetch('api/generate_quiz.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (!data.success) {
            throw new Error(data.error || 'Gagal membuat soal.');
        }

        state.sessionId = data.session_id;
        state.questions = data.questions;
        state.currentIndex = 0;
        state.score = 0;
        state.streak = 0;
        state.elapsedSeconds = 0;

        startTimer();
        showQuizView('arenaView');
        renderCurrentQuestion();
    } catch (err) {
        alert('Gagal memulai kuis:\n' + err.message);
        showQuizView('lobbyView');
    }
}

function startTimer() {
    stopTimer();
    const timerEl = document.getElementById('hudTimer');
    timerEl.textContent = '00:00';
    state.timerInterval = setInterval(() => {
        state.elapsedSeconds++;
        const m = String(Math.floor(state.elapsedSeconds / 60)).padStart(2, '0');
        const s = String(state.elapsedSeconds % 60).padStart(2, '0');
        timerEl.textContent = `${m}:${s}`;
    }, 1000);
}

function stopTimer() {
    if (state.timerInterval) {
        clearInterval(state.timerInterval);
        state.timerInterval = null;
    }
}

// ---------------- RENDER SOAL SATU PER SATU ----------------
function renderCurrentQuestion() {
    const q = state.questions[state.currentIndex];
    const total = state.questions.length;
    state.answeredCurrent = false;

    // Update HUD
    document.getElementById('hudProgress').textContent = `${state.currentIndex + 1} / ${total}`;
    document.getElementById('hudProgressBar').style.width = `${((state.currentIndex + 1) / total) * 100}%`;
    document.getElementById('hudScore').textContent = state.score;
    document.getElementById('hudStreak').textContent = `🔥 ${state.streak}`;

    // Re-trigger animasi kartu soal
    const card = document.getElementById('questionCard');
    card.style.animation = 'none';
    card.offsetHeight;
    card.style.animation = null;

    document.getElementById('qBadge').textContent = `SOAL #${q.question_number}`;
    document.getElementById('questionText').textContent = q.question_text;

    const optionsGrid = document.getElementById('optionsGrid');
    optionsGrid.innerHTML = ['A', 'B', 'C', 'D'].map(letter => `
        <button type="button" class="opt-btn" data-opt="${letter}">
            <span class="opt-key">${letter}</span>
            <span>${escapeHtml(q.options[letter])}</span>
        </button>
    `).join('');

    optionsGrid.querySelectorAll('.opt-btn').forEach(btn => {
        btn.addEventListener('click', () => submitAnswer(q.id, btn.dataset.opt));
    });

    const fb = document.getElementById('answerFeedback');
    fb.classList.add('hidden');
    fb.classList.remove('is-correct', 'is-wrong');
}

async function submitAnswer(questionId, selectedOption) {
    if (state.answeredCurrent) return;
    state.answeredCurrent = true;

    const buttons = document.querySelectorAll('.opt-btn');
    buttons.forEach(b => (b.disabled = true));

    try {
        const res = await fetch('api/check_answer.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                session_id: state.sessionId,
                question_id: questionId,
                selected_option: selectedOption,
                current_streak: state.streak
            })
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.error);

        const selectedBtn = document.querySelector(`.opt-btn[data-opt="${selectedOption}"]`);
        const correctBtn = document.querySelector(`.opt-btn[data-opt="${data.correct_option}"]`);

        if (data.is_correct) {
            selectedBtn.classList.add('correct');
            sfx.correct();
        } else {
            selectedBtn.classList.add('wrong');
            if (correctBtn) correctBtn.classList.add('correct');
            sfx.wrong();
        }

        state.score += data.points_earned;
        state.streak = data.new_streak;
        document.getElementById('hudScore').textContent = state.score;
        document.getElementById('hudStreak').textContent = `🔥 ${state.streak}`;

        // Tampilkan feedback + jawaban asli & sumber PDF
        const fb = document.getElementById('answerFeedback');
        fb.classList.remove('hidden');
        fb.classList.add(data.is_correct ? 'is-correct' : 'is-wrong');

        document.getElementById('feedbackTitle').textContent = data.is_correct
            ? '✅ TEPAT SEKALI!'
            : `❌ Kurang Tepat — Jawaban Asli: ${data.correct_option}`;
        document.getElementById('feedbackPoints').textContent = data.points_earned > 0
            ? `+${data.points_earned} XP` + (data.combo_bonus > 0 ? ` (Combo +${data.combo_bonus})` : '')
            : '+0 XP';
        document.getElementById('feedbackExplanation').textContent = data.explanation;
        document.getElementById('feedbackSourceMeta').textContent =
            `📄 Sumber Asli: ${data.source_file} — Halaman ${data.source_page}`;
        document.getElementById('feedbackQuote').textContent = `"${data.source_quote}"`;

        const isLast = (state.currentIndex === state.questions.length - 1);
        document.getElementById('nextQuestionBtn').textContent = isLast
            ? '🏁 Lihat Skor & Review Akhir'
            : 'Soal Berikutnya →';
    } catch (err) {
        alert('Error validasi jawaban: ' + err.message);
        state.answeredCurrent = false;
        buttons.forEach(b => (b.disabled = false));
    }
}

async function handleNextQuestion() {
    sfx.click();
    if (state.currentIndex < state.questions.length - 1) {
        state.currentIndex++;
        renderCurrentQuestion();
    } else {
        await finishQuiz();
    }
}

async function finishQuiz() {
    stopTimer();
    showQuizView('loadingView');
    document.getElementById('loadingSubtext').textContent = 'Menghitung skor akhir & merangkum jawaban asli dari 2 PDF...';

    try {
        const res = await fetch('api/finish_quiz.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ session_id: state.sessionId })
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.error);

        const s = data.summary;
        document.getElementById('resRank').textContent = s.rank_grade;
        document.getElementById('resHeadline').textContent = `Kerja Bagus, ${s.player_name}!`;
        document.getElementById('resScore').textContent = `${s.score} XP`;
        document.getElementById('resAccuracy').textContent = `${s.accuracy}%`;
        document.getElementById('resCorrectWrong').textContent = `${s.correct_count} / ${s.wrong_count}`;
        document.getElementById('resStreak').textContent = `🔥 ${s.max_streak}`;

        const reviewList = document.getElementById('reviewList');
        reviewList.innerHTML = data.review.map(item => `
            <div class="review-item ${item.is_correct ? 'ok' : 'bad'}">
                <div class="review-q">${item.is_correct ? '✅' : '❌'} Soal #${item.question_number}: ${escapeHtml(item.question_text)}</div>
                <div class="review-ans">
                    <div>Jawabanmu: <strong>${escapeHtml(item.user_option || '-')}. ${escapeHtml(item.user_text)}</strong></div>
                    <div>Jawaban Asli: <strong class="green">${escapeHtml(item.correct_option)}. ${escapeHtml(item.correct_text)}</strong></div>
                </div>
                <p class="small muted" style="margin-bottom:8px;">${escapeHtml(item.explanation)}</p>
                <div class="source-callout" style="margin-bottom:0;">
                    <div class="source-tag">📄 ${escapeHtml(item.source_file)} — Halaman ${item.source_page}</div>
                    <blockquote>"${escapeHtml(item.source_quote)}"</blockquote>
                </div>
            </div>
        `).join('');

        sfx.victory();
        showQuizView('resultView');
    } catch (err) {
        alert('Gagal menyelesaikan sesi: ' + err.message);
        showQuizView('lobbyView');
    }
}

// ---------------- BOT TANYA JAWAB ----------------
async function sendBotMessage(e) {
    e.preventDefault();
    const input = document.getElementById('chatInput');
    const sendBtn = document.getElementById('chatSendBtn');
    const question = input.value.trim();
    if (!question) return;

    sfx.click();
    appendChatBubble('user', question);
    input.value = '';
    input.disabled = true;
    sendBtn.disabled = true;

    const thinkingNode = appendChatBubble('bot', '⏳ Mencari referensi di database 2 PDF & merangkum jawaban...');

    try {
        const res = await fetch('api/chat.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                question,
                pdf_scope: document.getElementById('botPdfScope').value
            })
        });
        const data = await res.json();
        thinkingNode.remove();

        if (!data.success) {
            appendChatBubble('bot', '❌ ' + (data.error || 'Terjadi kesalahan.'));
        } else {
            appendChatBubble('bot', data.answer, data.sources || []);
        }
    } catch (err) {
        thinkingNode.remove();
        appendChatBubble('bot', '❌ Gagal menghubungi server: ' + err.message);
    } finally {
        input.disabled = false;
        sendBtn.disabled = false;
        input.focus();
    }
}

function appendChatBubble(role, text, sources = []) {
    const container = document.getElementById('chatMessages');
    const wrap = document.createElement('div');
    wrap.className = `msg ${role}`;

    let sourcesHtml = '';
    if (sources.length > 0) {
        const chips = sources.map(s =>
            `<span class="src-chip" title="${escapeHtml(s.snippet)}">📄 ${escapeHtml(s.filename)} (Hal. ${s.page})</span>`
        ).join('');
        sourcesHtml = `<div class="chat-sources">${chips}</div>`;
    }

    wrap.innerHTML = `<div class="msg-bubble">${escapeHtml(text)}</div>${sourcesHtml}`;
    container.appendChild(wrap);
    container.scrollTop = container.scrollHeight;
    return wrap;
}
###__ENDFILE__###

###__FILE:run_import_pdf.bat__###
@echo off
title Impor 2 PDF ke MySQL - PDF Quest
echo ============================================================
echo   IMPOR PDF (300+ HALAMAN) KE DATABASE MYSQL
echo ============================================================
echo Pastikan:
echo  1. MySQL di XAMPP / Laragon sudah aktif.
echo  2. 2 file PDF sudah dicopy ke folder: uploads\pdf\
echo.
pause
php cli\import_pdf.php
echo.
pause
###__ENDFILE__###

###__FILE:run_seed_demo.bat__###
@echo off
title Seed Data Demo - PDF Quest
echo Mengisi data contoh 2 PDF simulasi ke MySQL untuk uji coba...
php cli\seed_demo.php
echo.
pause
###__ENDFILE__###

###__FILE:start_local_server.bat__###
@echo off
title PDF Quest Local Server (http://localhost:8000)
echo ============================================================
echo   MENJALANKAN SERVER LOKAL PHP DI http://localhost:8000
echo   (Pastikan service MySQL di XAMPP / Laragon sudah berjalan)
echo   Tekan Ctrl+C untuk menghentikan server.
echo ============================================================
start "" http://localhost:8000
php -S localhost:8000
###__ENDFILE__###

###__FILE:README.md__###
# PDF Quest — Bot & Game Kuis Berbasis 2 PDF (PHP Native + MySQL)

## Panduan Perakitan Step-by-Step di Local (XAMPP / Laragon)

### Langkah 1: Persiapkan Database MySQL
1. Nyalakan **Apache** dan **MySQL** di XAMPP atau Laragon.
2. Buka `http://localhost/phpmyadmin`.
3. Klik tab **Import** (atau **SQL**), lalu impor file `database/schema.sql`.
4. Database `pdf_quiz_bot` beserta 5 tabel (`pdf_documents`, `pdf_chunks`, `quiz_sessions`, `quiz_questions`, `bot_history`) otomatis terbuat.

### Langkah 2: Isi Konfigurasi & API Key AI
1. Buka `config/config.php` dengan VS Code / Notepad++.
2. Sesuaikan `DB_USER` / `DB_PASS` jika MySQL lokal Anda memakai password.
3. Dapatkan API Key gratis di https://aistudio.google.com/apikey lalu tempel ke `GEMINI_API_KEY`.

### Langkah 3: Siapkan Engine Ekstraksi PDF (Untuk 2 File x 300 Halaman)
Pilih salah satu:
- **Opsi A (Paling Cepat untuk 600 Halaman):** Install **Poppler for Windows**, lalu tambahkan folder `bin` (berisi `pdftotext.exe`) ke Windows Environment Variable `PATH`.
- **Opsi B (Paling Praktis via Composer):** Buka terminal di folder project ini, lalu jalankan:
  ```bash
  composer install
  ```

### Langkah 4: Masukkan 2 File PDF & Impor ke MySQL
1. Copy 2 file PDF Anda ke folder `uploads/pdf/`.
2. Klik ganda `run_import_pdf.bat` (atau jalankan `php cli/import_pdf.php`).
3. *(Opsional Uji Coba Cepat)* Jika ingin langsung mengetes UI Game sebelum punya file PDF, klik ganda `run_seed_demo.bat`.

### Langkah 5: Jalankan Website
- Jika folder ini ada di `C:\xampp\htdocs\pdf-quiz-bot`: buka `http://localhost/pdf-quiz-bot/`
- Jika ditaruh di folder bebas: klik ganda `start_local_server.bat` lalu akses `http://localhost:8000`.
###__ENDFILE__###

###__FILE:uploads/pdf/.gitkeep__###
# Taruh 2 file PDF (masing-masing ~300 halaman) di folder ini.
###__ENDFILE__###
