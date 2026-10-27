-- Durable intent/hold history only. This migration does not enable registrar I/O.
-- No cascading foreign keys: deletion must not erase uncertainty or release a name.
CREATE TABLE IF NOT EXISTS domain_registrar_operations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id BIGINT UNSIGNED NOT NULL UNIQUE,
    service_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    domain_name VARCHAR(253) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    active_domain VARCHAR(253) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
    context_json LONGTEXT NOT NULL,
    context_sha256 CHAR(64) NOT NULL,
    state VARCHAR(32) NOT NULL DEFAULT 'held',
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    latest_attempt_id BIGINT UNSIGNED NOT NULL,
    dispatch_fenced_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_registrar_operation_service (service_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS domain_registrar_operation_attempts (
    attempt_id BIGINT UNSIGNED PRIMARY KEY,
    operation_id BIGINT UNSIGNED NOT NULL,
    attempt_number INT UNSIGNED NOT NULL,
    worker_name VARCHAR(255) NOT NULL,
    payload_sha256 CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY registrar_operation_attempt_number (operation_id, attempt_number)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS domain_registrar_operation_reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operation_id BIGINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(32) NOT NULL,
    evidence_sha256 CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY registrar_operation_review_revision (operation_id, revision)
) ENGINE=InnoDB;
