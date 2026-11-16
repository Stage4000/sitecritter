CREATE TABLE IF NOT EXISTS forum_thread_replies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    thread_id BIGINT UNSIGNED NOT NULL,
    thread_revision INT UNSIGNED NOT NULL,
    category_revision INT UNSIGNED NOT NULL,
    create_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    body_text TEXT NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_forum_reply_create_key (create_key),
    INDEX idx_forum_replies_thread (thread_id, id),
    CONSTRAINT fk_forum_reply_thread FOREIGN KEY (thread_id) REFERENCES forum_threads(id) ON DELETE CASCADE,
    CONSTRAINT fk_forum_reply_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
