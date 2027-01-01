-- One partial month per verified hosting subscription. No payable invoice or synthetic payment.
CREATE TABLE raw_hosting_bridge_waivers (
    subscription_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    first_invoice_id BIGINT UNSIGNED NOT NULL UNIQUE,
    starts_at_utc DATETIME NOT NULL,
    ends_at_utc DATETIME NOT NULL,
    calculated_cents TINYINT UNSIGNED NOT NULL,
    waived_cents TINYINT UNSIGNED NOT NULL,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at_utc DATETIME(6) NOT NULL,
    CONSTRAINT fk_raw_waiver_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE,
    CONSTRAINT fk_raw_waiver_first FOREIGN KEY (first_invoice_id) REFERENCES raw_hosting_invoice_coverage(invoice_id) ON DELETE CASCADE,
    CONSTRAINT chk_raw_waiver_period CHECK (starts_at_utc < ends_at_utc),
    CONSTRAINT chk_raw_waiver_total CHECK (calculated_cents < 50 AND waived_cents = calculated_cents AND currency = 'USD')
) ENGINE=InnoDB;

CREATE TRIGGER raw_waiver_no_update BEFORE UPDATE ON raw_hosting_bridge_waivers
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hosting partial month waivers are immutable';

CREATE TRIGGER raw_waiver_no_delete BEFORE DELETE ON raw_hosting_bridge_waivers
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hosting partial month waivers are immutable';
