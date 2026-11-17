CREATE TABLE IF NOT EXISTS website_blog_publication_plans (
    article_id BIGINT UNSIGNED PRIMARY KEY,
    article_revision BIGINT UNSIGNED NOT NULL,
    plan_version BIGINT UNSIGNED NOT NULL,
    local_time CHAR(16) NOT NULL,
    timezone VARCHAR(100) NOT NULL,
    planned_at_utc DATETIME NOT NULL,
    cancelled TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT fk_blog_plan_article_revision FOREIGN KEY (article_id, article_revision)
        REFERENCES website_article_revisions (article_id, revision) ON DELETE CASCADE
) ENGINE=InnoDB;
