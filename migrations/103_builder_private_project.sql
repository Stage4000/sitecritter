CREATE TABLE IF NOT EXISTS website_builder_project_media (
    website_id BIGINT UNSIGNED NOT NULL,
    id CHAR(32) NOT NULL,
    mime VARCHAR(24) NOT NULL,
    sha256 CHAR(64) NOT NULL,
    body MEDIUMBLOB NOT NULL,
    PRIMARY KEY (website_id,id),
    CONSTRAINT fk_builder_project_media_site FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS website_builder_project_receipts (
    website_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    authorization_id CHAR(64) NOT NULL,
    archive_sha256 CHAR(64) NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    page_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_builder_project_receipt_site FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;
