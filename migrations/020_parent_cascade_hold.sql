-- Explicit provenance for custom hosting email holds. No legacy backfill.
ALTER TABLE services
    ADD COLUMN parent_hold_service_id BIGINT UNSIGNED NULL;
