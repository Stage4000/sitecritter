-- NULL is unknown, not evidence that no checkout was requested.
ALTER TABLE invoices ADD COLUMN stripe_checkout_exposure TINYINT UNSIGNED NULL DEFAULT NULL;
