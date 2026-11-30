CREATE TABLE IF NOT EXISTS forum_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    website_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    name_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    description VARCHAR(400) NOT NULL,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    UNIQUE KEY uq_forum_category_name (website_id, name_key),
    KEY idx_forum_category_website (website_id, id),
    CONSTRAINT fk_forum_category_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
