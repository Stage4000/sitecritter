-- An annual registration is a top-level domain_service. A later hosting link must
-- never become its billing parent. Keep the accepted terms independent of the plan.
CREATE TABLE IF NOT EXISTS domain_registration_terms (
    service_id BIGINT UNSIGNED PRIMARY KEY,
    domain_id BIGINT UNSIGNED NOT NULL UNIQUE,
    order_id BIGINT UNSIGNED NOT NULL UNIQUE,
    customer_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    request_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    domain_name VARCHAR(253) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    currency CHAR(3) NOT NULL,
    registration_amount DECIMAL(10,2) NOT NULL,
    renewal_amount DECIMAL(10,2) NOT NULL,
    term_years TINYINT UNSIGNED NOT NULL,
    renewal_choice VARCHAR(16) NOT NULL,
    terms_version VARCHAR(32) NOT NULL,
    accepted_at DATETIME NOT NULL,
    registrar_provider VARCHAR(100) NOT NULL,
    registrar_reference VARCHAR(191) NOT NULL,
    registered_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    dns_authority VARCHAR(32) NOT NULL,
    INDEX idx_domain_terms_owner (customer_id, service_id),
    CONSTRAINT fk_domain_terms_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE RESTRICT,
    CONSTRAINT fk_domain_terms_record FOREIGN KEY (domain_id) REFERENCES domains(id) ON DELETE RESTRICT,
    CONSTRAINT fk_domain_terms_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_domain_terms_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_domain_terms_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
