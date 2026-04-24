CREATE TABLE IF NOT EXISTS provisioning_steps (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id BIGINT UNSIGNED NOT NULL,
    job_id BIGINT UNSIGNED NULL,
    step_key VARCHAR(150) NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'running',
    message TEXT NULL,
    context_json LONGTEXT NOT NULL,
    started_at DATETIME NOT NULL,
    completed_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_provisioning_steps_service
        FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_provisioning_steps_job
        FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE SET NULL,
    INDEX idx_provisioning_steps_service (service_id, id),
    INDEX idx_provisioning_steps_job (job_id, id),
    INDEX idx_provisioning_steps_status (status)
);
