-- A submitted catalogue form can complete exactly one local order.
-- Keep the receipt through invoice retention; a missing linked invoice refuses replay.
CREATE TABLE customer_order_receipts (
    customer_id BIGINT UNSIGNED NOT NULL,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    invoice_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (customer_id, request_key),
    UNIQUE KEY uq_customer_order_receipt_invoice (invoice_id),
    CONSTRAINT fk_customer_order_receipt_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB;
