CREATE TABLE IF NOT EXISTS website_redirect_drafts (
    website_id BIGINT UNSIGNED PRIMARY KEY,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    rules_text TEXT NOT NULL,
    omitted_json TEXT NOT NULL,
    selected_release_id CHAR(64) NULL,
    CONSTRAINT fk_redirect_draft_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS website_builder_releases (
    id CHAR(64) NOT NULL,
    website_id BIGINT UNSIGNED NOT NULL,
    payload_json LONGTEXT NOT NULL,
    draft_json TEXT NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (website_id, id),
    CONSTRAINT fk_builder_release_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;
