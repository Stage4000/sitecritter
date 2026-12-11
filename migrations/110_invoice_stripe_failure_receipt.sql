-- This receipt never authorizes a new charge or supersedes settlement.
CREATE TABLE invoice_stripe_failure_receipts (
    invoice_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    session_id VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recorded_at DATETIME NOT NULL,
    PRIMARY KEY (session_id),
    KEY idx_stripe_failure_receipt_invoice (invoice_id, customer_id),
    CONSTRAINT fk_stripe_failure_receipt_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB;
