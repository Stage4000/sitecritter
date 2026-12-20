-- Snapshot what the visitor selected, even after the page or its options change.
ALTER TABLE website_form_submissions
    ADD COLUMN choice_question VARCHAR(100) NULL,
    ADD COLUMN choice_answer VARCHAR(60) NULL;
