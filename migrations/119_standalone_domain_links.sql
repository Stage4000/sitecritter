-- An association is not DNS delegation, a primary address, or a billing parent.
-- Keep the row and advance its version when unlinked so old forms stay stale.
CREATE TABLE IF NOT EXISTS standalone_domain_links (
    domain_service_id BIGINT UNSIGNED PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    hosting_service_id BIGINT UNSIGNED NULL,
    website_id BIGINT UNSIGNED NULL,
    revision BIGINT UNSIGNED NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_link_host (customer_id, hosting_service_id, website_id),
    CONSTRAINT fk_link_registration FOREIGN KEY (domain_service_id)
        REFERENCES domain_registration_terms(service_id) ON DELETE RESTRICT,
    CONSTRAINT fk_link_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_link_host FOREIGN KEY (hosting_service_id) REFERENCES services(id) ON DELETE SET NULL,
    CONSTRAINT fk_link_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE SET NULL
) ENGINE=InnoDB;
