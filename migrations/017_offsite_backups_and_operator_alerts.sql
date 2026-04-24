CREATE TABLE IF NOT EXISTS backup_offsite_replications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id BIGINT UNSIGNED NOT NULL,
    backup_id BIGINT UNSIGNED NOT NULL,
    provider VARCHAR(50) NOT NULL DEFAULT 'sftp',
    status VARCHAR(50) NOT NULL DEFAULT 'queued',
    destination_path VARCHAR(500) NULL,
    encrypted TINYINT(1) NOT NULL DEFAULT 1,
    size_bytes BIGINT UNSIGNED NULL,
    checksum_sha256 CHAR(64) NULL,
    last_error TEXT NULL,
    created_at DATETIME NOT NULL,
    started_at DATETIME NULL,
    completed_at DATETIME NULL,
    CONSTRAINT fk_backup_offsite_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_backup_offsite_backup FOREIGN KEY (backup_id) REFERENCES backups(id) ON DELETE CASCADE,
    INDEX idx_backup_offsite_status (status),
    INDEX idx_backup_offsite_backup (backup_id)
);

CREATE TABLE IF NOT EXISTS operator_alerts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    severity VARCHAR(20) NOT NULL DEFAULT 'error',
    status VARCHAR(20) NOT NULL DEFAULT 'open',
    source VARCHAR(100) NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    job_id BIGINT UNSIGNED NULL,
    context_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL,
    acknowledged_at DATETIME NULL,
    acknowledged_by_user_id BIGINT UNSIGNED NULL,
    CONSTRAINT fk_operator_alerts_ack_user FOREIGN KEY (acknowledged_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_operator_alerts_status (status),
    INDEX idx_operator_alerts_created (created_at),
    INDEX idx_operator_alerts_job (job_id)
);
