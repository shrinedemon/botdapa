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
// Simpan API Key asli di file config/config.local.php (otomatis di-ignore oleh Git)
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}
if (!defined('GEMINI_API_KEY')) {
    define('GEMINI_API_KEY', getenv('GEMINI_API_KEY') ?: 'MASUKKAN_GEMINI_API_KEY_ANDA_DISINI');
}
define('GEMINI_MODEL', 'gemini-3.5-flash-lite');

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
