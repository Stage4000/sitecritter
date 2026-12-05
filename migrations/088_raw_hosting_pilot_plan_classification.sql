ALTER TABLE plans
    ADD COLUMN raw_hosting_pilot TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD CONSTRAINT chk_plans_raw_hosting_pilot CHECK (raw_hosting_pilot IN (0, 1));
