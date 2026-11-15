CREATE UNIQUE INDEX uq_store_product_website_id ON website_store_products(website_id, id);

CREATE TABLE IF NOT EXISTS website_store_variants (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    website_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    sku VARCHAR(64) NOT NULL,
    stock_quantity INT NOT NULL,
    available TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_store_variant_website_sku (website_id, sku),
    INDEX idx_store_variant_product (website_id, product_id, id),
    CONSTRAINT fk_store_variant_product FOREIGN KEY (website_id, product_id)
        REFERENCES website_store_products(website_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;
