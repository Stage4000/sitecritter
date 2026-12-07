-- Review is independent of a submission's folder and delivery state.
ALTER TABLE website_form_submissions
    ADD COLUMN inbox_reviewed_at DATETIME NULL,
    ADD INDEX idx_form_inbox_review (website_id, inbox_archived_at, inbox_reviewed_at, id);
