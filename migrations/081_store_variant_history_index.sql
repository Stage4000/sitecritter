-- Owner history reads are bounded to one entity/action before context verification.
CREATE INDEX idx_audit_store_variant_history ON audit_logs (entity_type, entity_id, action, id);
