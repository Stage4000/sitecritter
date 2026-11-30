CREATE TABLE IF NOT EXISTS website_blog_checked_releases (
    website_id BIGINT UNSIGNED NOT NULL,
    id CHAR(64) NOT NULL,
    payload_json LONGTEXT NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (website_id, id),
    CONSTRAINT fk_blog_checked_release_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS website_blog_release_heads (
    website_id BIGINT UNSIGNED PRIMARY KEY,
    generation BIGINT UNSIGNED NOT NULL,
    release_id CHAR(64) NOT NULL,
    CONSTRAINT fk_blog_release_head FOREIGN KEY (website_id, release_id)
        REFERENCES website_blog_checked_releases (website_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;
