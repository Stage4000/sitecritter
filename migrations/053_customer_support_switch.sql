ALTER TABLE customer_support_grants
    ADD COLUMN access_mode VARCHAR(20) NOT NULL DEFAULT 'consent';
