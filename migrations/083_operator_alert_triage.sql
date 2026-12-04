-- Existing alert payloads and acknowledgement records are not rewritten or backfilled.
CREATE TABLE IF NOT EXISTS operator_alert_triage_heads (
    alert_id BIGINT UNSIGNED PRIMARY KEY,
    revision INT UNSIGNED NOT NULL,
    state VARCHAR(20) NOT NULL,
    first_acknowledged_at DATETIME NULL,
    first_acknowledged_by_user_id BIGINT UNSIGNED NULL,
    resolution_code VARCHAR(20) NULL,
    last_action VARCHAR(20) NOT NULL,
    last_reason VARCHAR(20) NULL,
    last_actor_user_id BIGINT UNSIGNED NULL,
    last_expected_revision INT UNSIGNED NOT NULL,
    last_request_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    last_source_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    last_receipt_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_alert_triage_head_alert FOREIGN KEY (alert_id) REFERENCES operator_alerts(id) ON DELETE CASCADE,
    CONSTRAINT fk_alert_triage_first_ack_actor FOREIGN KEY (first_acknowledged_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_alert_triage_last_actor FOREIGN KEY (last_actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS operator_alert_triage_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    alert_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    action VARCHAR(20) NOT NULL,
    from_state VARCHAR(20) NOT NULL,
    to_state VARCHAR(20) NOT NULL,
    reason VARCHAR(20) NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    request_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_operator_alert_triage_revision (alert_id, revision),
    KEY idx_operator_alert_triage_history (alert_id, id),
    CONSTRAINT fk_alert_triage_event_alert FOREIGN KEY (alert_id) REFERENCES operator_alerts(id) ON DELETE CASCADE,
    CONSTRAINT fk_alert_triage_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
