-- Private historical evidence. No queue, publication, or backup authorization.
CREATE TABLE raw_capture_receipts (
    job_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    attempt_id BIGINT UNSIGNED NOT NULL UNIQUE,
    customer_id BIGINT UNSIGNED NOT NULL,
    service_id BIGINT UNSIGNED NOT NULL,
    receipt_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    payload_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    recorded_at DATETIME NOT NULL,
    KEY idx_raw_capture_receipts_owner (customer_id, service_id, job_id)
) ENGINE=InnoDB;
