CREATE TABLE IF NOT EXISTS website_articles (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 website_id BIGINT UNSIGNED NOT NULL,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 INDEX idx_articles_website (website_id,id),
 CONSTRAINT fk_articles_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS website_article_revisions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 article_id BIGINT UNSIGNED NOT NULL,
 revision BIGINT UNSIGNED NOT NULL,
 content_json LONGTEXT NOT NULL,
 created_at DATETIME NOT NULL,
 UNIQUE KEY uq_article_revision (article_id,revision),
 CONSTRAINT fk_article_revision_article FOREIGN KEY (article_id) REFERENCES website_articles(id) ON DELETE CASCADE
) ENGINE=InnoDB;
