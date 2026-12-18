-- ============================================================
-- DATABASE SCHEMA: PDF QUIZ GAME & BOT (PHP NATIVE + MYSQL)
-- Mendukung 2+ file PDF (masing-masing 300+ halaman)
-- ============================================================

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

-- ============================================================
-- /learn Interactive Tutor Module Schema
-- Compatible with MySQL 5.7+ / MariaDB 10.3+ (InnoDB)
-- ============================================================

CREATE TABLE IF NOT EXISTS learn_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_token VARCHAR(64) NOT NULL UNIQUE,
    user_label VARCHAR(100) DEFAULT 'Learner',
    topic VARCHAR(255) NOT NULL,
    document_id INT NULL COMMENT 'NULL = All PDFs, otherwise specific pdf_documents.id',
    current_step INT NOT NULL DEFAULT 1,
    total_steps INT NOT NULL DEFAULT 5,
    xp_earned INT NOT NULL DEFAULT 0,
    status ENUM('active', 'completed') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_learn_token (session_token),
    INDEX idx_learn_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS learn_progress (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    step_number INT NOT NULL,
    subtopic_title VARCHAR(255) NOT NULL,
    subtopic_hash CHAR(64) NOT NULL,
    chunk_ids_json JSON NOT NULL COMMENT 'Array of pdf_chunks.id used in this step',
    lesson_json JSON NOT NULL COMMENT 'Full structured lesson payload',
    checkpoint_answered TINYINT(1) NOT NULL DEFAULT 0,
    checkpoint_correct TINYINT(1) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_session_step (session_id, step_number),
    INDEX idx_subtopic_hash (subtopic_hash),
    CONSTRAINT fk_learn_progress_session
        FOREIGN KEY (session_id) REFERENCES learn_sessions(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS learn_cache (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cache_key CHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 of normalized(topic + doc_id + step + chunk_ids)',
    topic VARCHAR(255) NOT NULL,
    document_id INT NULL,
    step_number INT NOT NULL,
    lesson_json JSON NOT NULL,
    hit_count INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_accessed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_cache_key (cache_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
