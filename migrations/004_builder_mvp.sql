ALTER TABLE websites
    ADD COLUMN theme_json LONGTEXT NULL AFTER publish_status,
    ADD COLUMN published_at DATETIME NULL AFTER theme_json;

ALTER TABLE website_pages
    ADD COLUMN seo_title VARCHAR(255) NULL AFTER slug,
    ADD COLUMN seo_description TEXT NULL AFTER seo_title,
    ADD COLUMN current_revision_id BIGINT UNSIGNED NULL AFTER is_homepage,
    ADD COLUMN published_revision_id BIGINT UNSIGNED NULL AFTER current_revision_id,
    ADD COLUMN is_published TINYINT(1) NOT NULL DEFAULT 0 AFTER published_revision_id;

ALTER TABLE website_pages
    ADD CONSTRAINT fk_website_pages_current_revision
        FOREIGN KEY (current_revision_id) REFERENCES website_page_revisions(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_website_pages_published_revision
        FOREIGN KEY (published_revision_id) REFERENCES website_page_revisions(id) ON DELETE SET NULL;
