ALTER TABLE website_form_submissions
    ADD COLUMN inbox_archived_at DATETIME NULL,
    ADD COLUMN inbox_revision INT UNSIGNED NOT NULL DEFAULT 0,
    ADD INDEX idx_form_submissions_inbox (website_id, inbox_archived_at, id);
