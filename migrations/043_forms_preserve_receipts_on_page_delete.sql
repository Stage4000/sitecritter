ALTER TABLE website_form_submissions
    ADD COLUMN IF NOT EXISTS source_page_id BIGINT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS source_page_title VARCHAR(255) NULL;

UPDATE website_form_submissions AS submission
INNER JOIN website_pages AS page
    ON page.id = submission.page_id AND page.website_id = submission.website_id
SET submission.source_page_id = page.id,
    submission.source_page_title = page.title
WHERE submission.source_page_id IS NULL AND submission.source_page_title IS NULL;

ALTER TABLE website_form_submissions
    MODIFY COLUMN page_id BIGINT UNSIGNED NULL;

-- MariaDB cannot reliably drop and re-add a foreign key with the same name
-- in a single ALTER TABLE. Keep a second key in place across both steps.
ALTER TABLE website_form_submissions
    ADD CONSTRAINT fk_form_submissions_page_migration_043 FOREIGN KEY IF NOT EXISTS (page_id)
        REFERENCES website_pages(id) ON DELETE SET NULL;

ALTER TABLE website_form_submissions
    DROP FOREIGN KEY IF EXISTS fk_form_submissions_page;

ALTER TABLE website_form_submissions
    ADD CONSTRAINT fk_form_submissions_page FOREIGN KEY (page_id)
        REFERENCES website_pages(id) ON DELETE SET NULL;

ALTER TABLE website_form_submissions
    DROP FOREIGN KEY IF EXISTS fk_form_submissions_page_migration_043;
