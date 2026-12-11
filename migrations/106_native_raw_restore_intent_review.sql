-- Private reviewed intent for a separate restore destination.
-- This schema does not register a worker, route or restore capability.
CREATE TABLE native_raw_restore_intents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    source_service_id BIGINT UNSIGNED NOT NULL,
    source_capture_job_id BIGINT UNSIGNED NOT NULL,
    source_capture_attempt_id BIGINT UNSIGNED NOT NULL,
    source_receipt_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    destination_service_id BIGINT UNSIGNED NOT NULL,
    destination_intent_epoch BIGINT UNSIGNED NOT NULL,
    destination_authority_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reviewed_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    approved_by_user_id BIGINT UNSIGNED NOT NULL,
    approved_at_utc DATETIME NOT NULL,
    expires_at_utc DATETIME NOT NULL,
    restore_job_id BIGINT UNSIGNED NOT NULL UNIQUE,
    restore_attempt_id BIGINT UNSIGNED NOT NULL UNIQUE,
    status VARCHAR(24) NOT NULL DEFAULT 'held',
    CONSTRAINT chk_native_raw_restore_distinct_target CHECK (source_service_id <> destination_service_id)
) ENGINE=InnoDB;
