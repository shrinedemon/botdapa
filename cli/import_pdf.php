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
