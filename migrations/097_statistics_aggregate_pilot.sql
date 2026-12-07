-- Private, opt-in daily aggregates only; no event, URL, token or visitor storage.
CREATE TABLE website_statistics_pilot_days (
    service_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    website_binding BIGINT UNSIGNED NOT NULL COMMENT 'Exact website row, or 0 for custom hosting without one',
    reporting_zone VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    local_date DATE NOT NULL,
    views INT UNSIGNED NOT NULL,
    visitor_days INT UNSIGNED NOT NULL,
    finalized_at_utc DATETIME NOT NULL,
    PRIMARY KEY (service_id, customer_id, website_binding, reporting_zone, local_date),
    CONSTRAINT fk_statistics_pilot_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_statistics_pilot_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT chk_statistics_pilot_totals CHECK (visitor_days <= views AND views <= 100000000)
) ENGINE=InnoDB;
