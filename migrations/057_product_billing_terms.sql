-- Existing records retain their original price, cadence and mailbox allowance.
ALTER TABLE plans
    ADD COLUMN billing_model VARCHAR(32) NULL,
    ADD COLUMN billing_unit_amount DECIMAL(10,2) NULL;
ALTER TABLE subscriptions
    ADD COLUMN billing_model VARCHAR(32) NULL,
    ADD COLUMN billing_unit_amount DECIMAL(10,2) NULL,
    ADD COLUMN billing_quantity INT UNSIGNED NULL;
ALTER TABLE services ADD COLUMN purchased_mailbox_slots INT UNSIGNED NULL;
