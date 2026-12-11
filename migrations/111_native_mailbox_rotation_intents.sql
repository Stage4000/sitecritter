-- Passive evidence until one explicitly selected native mail service enables the producer.
ALTER TABLE mailboxes
    ADD COLUMN native_session_generation BIGINT UNSIGNED NOT NULL DEFAULT 1;

-- This records the prior identity for future reconciliation, not a worker command.
CREATE TABLE mailbox_session_rotation_intents (
    mailbox_id BIGINT UNSIGNED NOT NULL,
    generation BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    email_service_id BIGINT UNSIGNED NOT NULL,
    domain_id BIGINT UNSIGNED NOT NULL,
    recorded_at DATETIME NOT NULL,
    PRIMARY KEY (mailbox_id,generation),
    KEY idx_mailbox_session_rotation_scope (customer_id,email_service_id,recorded_at)
) ENGINE=InnoDB;
