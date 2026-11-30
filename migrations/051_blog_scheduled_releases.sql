CREATE TABLE IF NOT EXISTS website_blog_scheduled_releases (
    article_id BIGINT UNSIGNED PRIMARY KEY,
    approval_id CHAR(32) NOT NULL,
    website_id BIGINT UNSIGNED NOT NULL,
    service_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    article_revision BIGINT UNSIGNED NOT NULL,
    plan_version BIGINT UNSIGNED NOT NULL,
    expected_generation BIGINT UNSIGNED NOT NULL,
    release_id CHAR(64) NOT NULL,
    planned_at_utc DATETIME NOT NULL,
    status VARCHAR(20) NOT NULL,
    resolved_at_utc DATETIME NULL,
    KEY idx_blog_schedules_due (status, planned_at_utc, article_id),
    CONSTRAINT fk_blog_schedule_article_revision FOREIGN KEY (article_id, article_revision)
        REFERENCES website_article_revisions (article_id, revision) ON DELETE CASCADE
) ENGINE=InnoDB;
