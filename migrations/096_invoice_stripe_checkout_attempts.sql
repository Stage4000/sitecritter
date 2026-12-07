-- Stores only an invoice-bound attempt and provider Session ID, not a payment URL.
CREATE TABLE invoice_stripe_checkout_attempts (
    invoice_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    attempt_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    started_epoch BIGINT UNSIGNED NOT NULL,
    session_id VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
    UNIQUE KEY uq_checkout_attempt_key (attempt_key),
    UNIQUE KEY uq_checkout_provider_session (session_id),
    CONSTRAINT fk_checkout_attempt_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB;
