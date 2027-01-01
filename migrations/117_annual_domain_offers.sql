-- Only suffixes with an explicit annual plan and independent renewal price can be quoted.
-- Existing product prices and contracts remain unchanged.
CREATE TABLE IF NOT EXISTS annual_domain_offers (
    suffix VARCHAR(63) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    plan_id BIGINT UNSIGNED NOT NULL UNIQUE,
    renewal_amount DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_annual_domain_offer_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
