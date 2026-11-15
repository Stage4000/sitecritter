CREATE TABLE IF NOT EXISTS website_store_products (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    website_id BIGINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    sku VARCHAR(64) NOT NULL,
    description TEXT NOT NULL,
    price_usd DECIMAL(10,2) NOT NULL,
    available TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_store_product_website_sku (website_id, sku),
    INDEX idx_store_products_website (website_id, id),
    CONSTRAINT fk_store_product_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;
