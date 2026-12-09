-- Optional saved usage telemetry. Empty by default; never changes enforcement.
CREATE TABLE IF NOT EXISTS mailbox_storage_observations (
    mailbox_id BIGINT UNSIGNED PRIMARY KEY,
    service_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    domain_id BIGINT UNSIGNED NOT NULL,
    provisioned_at DATETIME NOT NULL,
    provisioning_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    observed_at DATETIME NOT NULL,
    usage_kib BIGINT UNSIGNED NOT NULL,
    limit_kib BIGINT UNSIGNED NOT NULL,
    CONSTRAINT fk_mailbox_storage_observation_mailbox
        FOREIGN KEY (mailbox_id) REFERENCES mailboxes(id) ON DELETE CASCADE,
    CONSTRAINT chk_mailbox_storage_observation_limit CHECK (limit_kib > 0),
    CONSTRAINT chk_mailbox_storage_observation_clock CHECK (observed_at >= provisioned_at),
    INDEX ix_mailbox_storage_observation_scope (service_id, customer_id, mailbox_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
