-- Optional browser retry receipt; older form posts retain their current behavior.
ALTER TABLE website_form_submissions
    ADD COLUMN attempt_token_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN attempt_revision_id BIGINT UNSIGNED NULL,
    ADD UNIQUE KEY uq_form_attempt_receipt (website_id, source_page_id, attempt_token_sha256);
