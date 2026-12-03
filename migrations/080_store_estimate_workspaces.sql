CREATE TABLE IF NOT EXISTS website_store_estimates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    website_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    notes TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_store_estimate_scope (id, website_id, customer_id),
    INDEX idx_store_estimate_site (website_id, customer_id, id),
    CONSTRAINT fk_store_estimate_site FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE,
    CONSTRAINT fk_store_estimate_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS website_store_estimate_lines (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estimate_id BIGINT UNSIGNED NOT NULL,
    website_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    source_key VARCHAR(64) NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    product_revision BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL,
    variant_revision BIGINT UNSIGNED NULL,
    product_name VARCHAR(150) NOT NULL,
    variant_name VARCHAR(150) NULL,
    sku VARCHAR(64) NOT NULL,
    quantity INT NOT NULL,
    unit_price_minor BIGINT UNSIGNED NOT NULL,
    subtotal_minor BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_store_estimate_line_source (estimate_id, source_key),
    INDEX idx_store_estimate_line_scope (estimate_id, website_id, customer_id, id),
    CONSTRAINT fk_store_estimate_line_draft FOREIGN KEY (estimate_id, website_id, customer_id)
        REFERENCES website_store_estimates(id, website_id, customer_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS website_store_estimate_copies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estimate_id BIGINT UNSIGNED NOT NULL,
    website_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    draft_revision BIGINT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    notes TEXT NOT NULL,
    currency CHAR(3) NOT NULL,
    total_minor BIGINT UNSIGNED NOT NULL,
    content_hash CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_store_estimate_copy_revision (estimate_id, draft_revision),
    UNIQUE KEY uq_store_estimate_copy_scope (id, website_id, customer_id),
    INDEX idx_store_estimate_copy_history (estimate_id, website_id, customer_id, id),
    CONSTRAINT fk_store_estimate_copy_draft FOREIGN KEY (estimate_id, website_id, customer_id)
        REFERENCES website_store_estimates(id, website_id, customer_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS website_store_estimate_copy_lines (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    copy_id BIGINT UNSIGNED NOT NULL,
    website_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    line_number INT NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    product_revision BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL,
    variant_revision BIGINT UNSIGNED NULL,
    product_name VARCHAR(150) NOT NULL,
    variant_name VARCHAR(150) NULL,
    sku VARCHAR(64) NOT NULL,
    quantity INT NOT NULL,
    unit_price_minor BIGINT UNSIGNED NOT NULL,
    subtotal_minor BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_store_estimate_copy_line (copy_id, line_number),
    INDEX idx_store_estimate_copy_line_scope (copy_id, website_id, customer_id),
    CONSTRAINT fk_store_estimate_copy_line_parent FOREIGN KEY (copy_id, website_id, customer_id)
        REFERENCES website_store_estimate_copies(id, website_id, customer_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS website_store_estimate_operations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estimate_id BIGINT UNSIGNED NOT NULL,
    website_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    operation_key_hash CHAR(64) NOT NULL,
    request_hash CHAR(64) NOT NULL,
    action VARCHAR(32) NOT NULL,
    result_revision BIGINT UNSIGNED NOT NULL,
    copy_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_store_estimate_operation (website_id, customer_id, operation_key_hash),
    CONSTRAINT fk_store_estimate_operation_draft FOREIGN KEY (estimate_id, website_id, customer_id)
        REFERENCES website_store_estimates(id, website_id, customer_id) ON DELETE CASCADE
) ENGINE=InnoDB;
