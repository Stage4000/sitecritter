CREATE TABLE IF NOT EXISTS forum_reply_decisions (
    reply_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    is_hidden TINYINT(1) NOT NULL,
    reason VARCHAR(500) NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    thread_revision INT UNSIGNED NOT NULL,
    category_revision INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reply_id, revision),
    CONSTRAINT fk_forum_reply_decision_reply FOREIGN KEY (reply_id) REFERENCES forum_thread_replies(id) ON DELETE CASCADE,
    CONSTRAINT fk_forum_reply_decision_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
