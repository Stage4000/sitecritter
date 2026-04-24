ALTER TABLE domains
    ADD COLUMN registrar_provider VARCHAR(100) NULL AFTER dns_target,
    ADD COLUMN registrar_domain_id VARCHAR(191) NULL AFTER registrar_provider,
    ADD COLUMN registrar_status VARCHAR(50) NOT NULL DEFAULT 'external' AFTER registrar_domain_id,
    ADD COLUMN registrar_auto_renew TINYINT(1) NOT NULL DEFAULT 1 AFTER registrar_status,
    ADD COLUMN registered_at DATETIME NULL AFTER registrar_auto_renew,
    ADD COLUMN expires_at DATETIME NULL AFTER registered_at,
    ADD COLUMN registrar_last_synced_at DATETIME NULL AFTER expires_at,
    ADD COLUMN registrar_last_error TEXT NULL AFTER registrar_last_synced_at;

CREATE INDEX idx_domains_registrar_status ON domains (registrar_status);
CREATE INDEX idx_domains_expires_at ON domains (expires_at);

CREATE TABLE IF NOT EXISTS domain_registrar_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    domain_id BIGINT UNSIGNED NOT NULL,
    operation VARCHAR(50) NOT NULL,
    status VARCHAR(50) NOT NULL,
    provider VARCHAR(100) NULL,
    provider_reference VARCHAR(255) NULL,
    payload_json LONGTEXT NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_domain_registrar_events_domain FOREIGN KEY (domain_id) REFERENCES domains(id) ON DELETE CASCADE,
    INDEX idx_domain_registrar_events_domain (domain_id),
    INDEX idx_domain_registrar_events_operation (operation)
);
