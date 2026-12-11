ALTER TABLE customers
    ADD COLUMN raw_hosting_approval_revision BIGINT UNSIGNED NOT NULL DEFAULT 0;
