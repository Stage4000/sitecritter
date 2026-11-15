CREATE TABLE IF NOT EXISTS website_blog_layouts (
    website_id BIGINT UNSIGNED NOT NULL,
    revision BIGINT UNSIGNED NOT NULL,
    layout VARCHAR(20) NOT NULL,
    show_details TINYINT(1) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (website_id, revision),
    CONSTRAINT fk_blog_layout_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;
