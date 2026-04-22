ALTER TABLE domains
ADD COLUMN delegation_checked_at DATETIME NULL AFTER dns_target,
ADD COLUMN delegation_error TEXT NULL AFTER delegation_checked_at;
