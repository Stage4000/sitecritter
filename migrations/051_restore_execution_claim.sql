-- Non-expiring admission identity, not a credential or native filesystem fence.
-- Legacy running rows remain unclaimed/blocked. Do not backfill or reset them.
ALTER TABLE backup_restores ADD COLUMN execution_claim CHAR(64) NULL;
