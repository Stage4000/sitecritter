CREATE UNIQUE INDEX uq_website_asset_site_id ON website_assets (website_id, id);

ALTER TABLE website_store_products
    ADD COLUMN image_asset_id BIGINT UNSIGNED NULL,
    ADD COLUMN image_alt_text VARCHAR(255) NOT NULL DEFAULT '',
    ADD CONSTRAINT fk_store_product_image FOREIGN KEY (website_id, image_asset_id)
        REFERENCES website_assets (website_id, id) ON DELETE RESTRICT;
