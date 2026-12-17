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
