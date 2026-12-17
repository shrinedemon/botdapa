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
