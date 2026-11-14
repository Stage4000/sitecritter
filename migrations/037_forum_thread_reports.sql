CREATE TABLE IF NOT EXISTS forum_thread_reports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    thread_id BIGINT UNSIGNED NOT NULL,
    thread_revision INT UNSIGNED NOT NULL,
    create_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reason VARCHAR(500) NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_forum_report_create_key (create_key),
    INDEX idx_forum_reports_thread (thread_id, id),
    CONSTRAINT fk_forum_report_thread FOREIGN KEY (thread_id) REFERENCES forum_threads(id) ON DELETE CASCADE,
    CONSTRAINT fk_forum_report_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS forum_report_decisions (
    report_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    is_resolved TINYINT(1) NOT NULL,
    reason VARCHAR(500) NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (report_id, revision),
    CONSTRAINT fk_forum_decision_report FOREIGN KEY (report_id) REFERENCES forum_thread_reports(id) ON DELETE CASCADE,
    CONSTRAINT fk_forum_decision_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
