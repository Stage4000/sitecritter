ALTER TABLE backups
    ADD COLUMN content_summary_json LONGTEXT NULL AFTER storage_path;

CREATE TABLE IF NOT EXISTS backup_restores (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id BIGINT UNSIGNED NOT NULL,
    backup_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'queued',
    notes TEXT NULL,
    last_error TEXT NULL,
    requested_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    started_at DATETIME NULL,
    completed_at DATETIME NULL,
    CONSTRAINT fk_backup_restores_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_backup_restores_backup FOREIGN KEY (backup_id) REFERENCES backups(id) ON DELETE CASCADE,
    CONSTRAINT fk_backup_restores_user FOREIGN KEY (requested_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
