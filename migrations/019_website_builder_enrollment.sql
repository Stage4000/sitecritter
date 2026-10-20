-- Entitlement and historical revisions are not proof of builder ownership.
-- Preserve existing data and require explicit enrollment; do not backfill.
ALTER TABLE websites
    ADD COLUMN builder_enrolled TINYINT(1) NOT NULL DEFAULT 0;
