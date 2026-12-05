-- Pilot-only immutable coverage ledger. This does not issue invoices or activate service.
-- Preserve existing parent deletion cascades; block direct edits/deletion of live coverage rows.
CREATE TABLE raw_hosting_invoice_coverage (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    subscription_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED NOT NULL,
    starts_at_utc DATETIME(6) NOT NULL,
    ends_at_utc DATETIME(6) NOT NULL,
    period_kind VARCHAR(16) NOT NULL,
    amount_cents BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at_utc DATETIME(6) NOT NULL,
    CONSTRAINT fk_raw_coverage_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE,
    CONSTRAINT fk_raw_coverage_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
    CONSTRAINT uq_raw_coverage_start UNIQUE (subscription_id, starts_at_utc),
    CONSTRAINT uq_raw_coverage_invoice UNIQUE (invoice_id),
    CONSTRAINT chk_raw_coverage_period CHECK (starts_at_utc < ends_at_utc),
    CONSTRAINT chk_raw_coverage_kind CHECK (period_kind IN ('first', 'bridge', 'monthly')),
    CONSTRAINT chk_raw_coverage_currency CHECK (currency REGEXP '^[A-Z]{3}$')
) ENGINE=InnoDB;

CREATE TRIGGER raw_coverage_no_update BEFORE UPDATE ON raw_hosting_invoice_coverage
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Raw hosting invoice coverage is immutable';

CREATE TRIGGER raw_coverage_no_delete BEFORE DELETE ON raw_hosting_invoice_coverage
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Raw hosting invoice coverage is immutable';
