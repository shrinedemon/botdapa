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
    option_e TEXT DEFAULT NULL,
    correct_option VARCHAR(10) NOT NULL,
    user_option VARCHAR(10) DEFAULT NULL,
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
