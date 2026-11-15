CREATE TABLE IF NOT EXISTS forum_threads (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    create_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    title VARCHAR(120) NOT NULL,
    body_text TEXT NOT NULL,
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    UNIQUE KEY uq_forum_thread_create_key (create_key),
    INDEX idx_forum_thread_category (category_id, id),
    CONSTRAINT fk_forum_thread_category FOREIGN KEY (category_id) REFERENCES forum_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
