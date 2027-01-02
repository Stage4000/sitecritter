-- The two existing order receipts commit independently. Keep accepted terms
-- even when a line is interrupted before it can write its own receipt.
CREATE TABLE IF NOT EXISTS domain_website_orders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    request_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    line_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    contact_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    domain_name VARCHAR(253) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    domain_plan_id BIGINT UNSIGNED NOT NULL,
    registration_amount DECIMAL(10,2) NOT NULL,
    renewal_amount DECIMAL(10,2) NOT NULL,
    renewal_choice VARCHAR(16) NOT NULL,
    website_plan_id BIGINT UNSIGNED NOT NULL,
    website_product VARCHAR(255) NOT NULL,
    website_plan VARCHAR(255) NOT NULL,
    monthly_amount DECIMAL(10,2) NOT NULL,
    storage_gb INT UNSIGNED NOT NULL,
    offer_version CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    accepted_at DATETIME NOT NULL,
    UNIQUE KEY uq_domain_website_customer_name (customer_id, domain_name),
    INDEX idx_domain_website_owner (customer_id, actor_user_id, id),
    CONSTRAINT fk_domain_website_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_domain_website_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
