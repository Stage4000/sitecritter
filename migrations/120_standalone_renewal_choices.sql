-- Revision zero is the original registration receipt. New decisions append
-- against that service only. Never convert them into provider or payment jobs.
CREATE TABLE IF NOT EXISTS standalone_renewal_choices (
    service_id BIGINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    renewal_choice VARCHAR(16) NOT NULL,
    renewal_amount DECIMAL(10,2) NOT NULL,
    currency CHAR(3) NOT NULL,
    term_years TINYINT UNSIGNED NOT NULL,
    terms_version VARCHAR(32) NOT NULL,
    accepted_at DATETIME NOT NULL,
    PRIMARY KEY (service_id, revision),
    CONSTRAINT fk_choice_registration FOREIGN KEY (service_id)
        REFERENCES domain_registration_terms(service_id) ON DELETE RESTRICT,
    CONSTRAINT fk_choice_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_choice_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
