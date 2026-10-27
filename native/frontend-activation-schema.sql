-- Dormant source schema, NOT a migration or installer input. No automatic creation.
-- A future accepted native factory must provision/verify this InnoDB table and
-- exact least-privilege grants before selecting the activated admission path.
CREATE TABLE hosting_frontend_activations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    service_id BIGINT UNSIGNED NOT NULL,
    job_id BIGINT UNSIGNED NOT NULL,
    attempt_id BIGINT UNSIGNED NOT NULL,
    phase VARCHAR(32) NOT NULL,
    context_json MEDIUMTEXT NOT NULL,
    receipt_json MEDIUMTEXT NULL,
    notified TINYINT NOT NULL DEFAULT 0,
    renewal_state VARCHAR(16) NOT NULL DEFAULT 'clear',
    lease_sequence BIGINT UNSIGNED NOT NULL DEFAULT 0,
    lease_json MEDIUMTEXT NULL,
    UNIQUE KEY activation_claim (job_id,attempt_id),
    KEY activation_service (service_id,id)
) ENGINE=InnoDB;

-- Dedicated dormant outbox. Never a generic notification.deliver job. Unknown
-- sending outcomes require reconciliation; no blind retry/exactly-once claim.
CREATE TABLE hosting_frontend_activation_notices (
    activation_id BIGINT UNSIGNED PRIMARY KEY,
    status VARCHAR(16) NOT NULL,
    payload_json MEDIUMTEXT NOT NULL
) ENGINE=InnoDB;
