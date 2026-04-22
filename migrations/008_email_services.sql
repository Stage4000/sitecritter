CREATE TABLE IF NOT EXISTS mailboxes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id BIGINT UNSIGNED NOT NULL,
    domain_id BIGINT UNSIGNED NOT NULL,
    local_part VARCHAR(150) NOT NULL,
    email_address VARCHAR(255) NOT NULL UNIQUE,
    display_name VARCHAR(255) NULL,
    password_hash VARCHAR(255) NOT NULL,
    quota_mb INT UNSIGNED NOT NULL DEFAULT 1024,
    status VARCHAR(50) NOT NULL DEFAULT 'queued',
    mailbox_path VARCHAR(500) NULL,
    responder_enabled TINYINT(1) NOT NULL DEFAULT 0,
    responder_subject VARCHAR(255) NULL,
    responder_message TEXT NULL,
    provisioned_at DATETIME NULL,
    last_error TEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_mailboxes_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_mailboxes_domain FOREIGN KEY (domain_id) REFERENCES domains(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_mailbox_service_local (service_id, domain_id, local_part)
);

CREATE TABLE IF NOT EXISTS mail_forwarders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id BIGINT UNSIGNED NOT NULL,
    domain_id BIGINT UNSIGNED NOT NULL,
    source_address VARCHAR(255) NOT NULL,
    destination_address VARCHAR(255) NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_mail_forwarders_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_mail_forwarders_domain FOREIGN KEY (domain_id) REFERENCES domains(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_mail_forwarder_source (source_address)
);
