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
