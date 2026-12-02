-- NULL is unknown, not evidence that no checkout was requested.
ALTER TABLE invoices ADD COLUMN stripe_checkout_exposure TINYINT UNSIGNED NULL DEFAULT NULL;
CREATE INDEX idx_initial_waiver_audit_proof ON audit_logs (entity_type, entity_id, action);
