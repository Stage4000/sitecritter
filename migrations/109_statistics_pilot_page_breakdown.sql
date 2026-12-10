-- Optional aggregates for already-finalized days; no URLs or visitor records.
CREATE TABLE website_statistics_pilot_page_days (
    service_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    website_binding BIGINT UNSIGNED NOT NULL,
    reporting_zone VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    local_date DATE NOT NULL,
    page_counts_json MEDIUMTEXT NOT NULL,
    PRIMARY KEY (service_id, customer_id, website_binding, reporting_zone, local_date),
    CONSTRAINT fk_stats_pages_exact_day FOREIGN KEY (service_id, customer_id, website_binding, reporting_zone, local_date)
        REFERENCES website_statistics_pilot_days(service_id, customer_id, website_binding, reporting_zone, local_date) ON DELETE CASCADE
) ENGINE=InnoDB;
