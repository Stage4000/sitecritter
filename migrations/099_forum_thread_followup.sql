-- Private follow-up metadata, independent of the discussion's public revision.
ALTER TABLE forum_threads
    ADD COLUMN followup_completed_at DATETIME NULL,
    ADD COLUMN followup_revision INT UNSIGNED NOT NULL DEFAULT 0,
    ADD INDEX idx_forum_thread_followup (category_id, followup_completed_at, id);
