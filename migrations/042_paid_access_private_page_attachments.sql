CREATE TABLE IF NOT EXISTS paid_access_private_page_attachments (
    website_id BIGINT UNSIGNED NOT NULL,
    page_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    asset_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (website_id, page_id, revision),
    CONSTRAINT fk_paid_attachment_revision FOREIGN KEY (website_id, page_id, revision)
        REFERENCES paid_access_private_page_revisions(website_id, page_id, revision) ON DELETE CASCADE,
    CONSTRAINT fk_paid_attachment_asset FOREIGN KEY (website_id, asset_id)
        REFERENCES paid_access_private_assets(website_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
