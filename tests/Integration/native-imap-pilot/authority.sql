-- Fixture-only authority for the standalone IMAP integration test. Do not install on a deployed database.
CREATE SQL SECURITY DEFINER VIEW sc_native_mailbox_route AS
SELECT m.id AS mailbox_id, m.email_address, m.quota_mb,
       CONCAT('service-', e.id, '/domains/', d.domain_name, '/mailboxes/', m.local_part) AS mailbox_home
FROM mailboxes m
JOIN services e ON e.id = m.service_id
JOIN services h ON h.id = e.parent_service_id AND h.customer_id = e.customer_id
JOIN customers account ON account.id=e.customer_id AND account.status='active'
JOIN domains d ON d.id = m.domain_id AND d.customer_id = h.customer_id AND d.service_id = h.id
WHERE m.status = 'active' AND m.service_hold = 0
  AND m.provisioned_at IS NOT NULL AND m.mailbox_path IS NOT NULL AND m.mailbox_path <> ''
  AND m.quota_mb > 0
  AND e.service_type = 'email_service' AND e.status = 'active' AND e.parent_hold_service_id IS NULL
  AND (e.suspension_reason IS NULL OR e.suspension_reason = '')
  AND h.service_type = 'website_hosting' AND h.status = 'active' AND h.parent_hold_service_id IS NULL
  AND (h.suspension_reason IS NULL OR h.suspension_reason = '')
  AND d.status IN ('dns_ready', 'ssl_active', 'active')
  AND BINARY m.local_part REGEXP '^[a-z0-9]([a-z0-9._-]{0,62}[a-z0-9])?$'
  AND BINARY m.local_part NOT REGEXP '[^a-z0-9._-]'
  AND m.local_part NOT LIKE '%..%'
  AND BINARY d.domain_name NOT REGEXP '[^a-z0-9.-]'
  AND BINARY d.domain_name REGEXP '^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?([.][a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$'
  AND BINARY m.email_address = BINARY CONCAT(m.local_part, '@', d.domain_name)
  AND CHAR_LENGTH(m.email_address) <= 254;

-- This test-owned counter changes with the application mutation, in its SQL
-- transaction. It does not contain auth secrets and is not a production migration.
ALTER TABLE mailboxes ADD COLUMN fixture_imap_generation BIGINT UNSIGNED NOT NULL DEFAULT 1;
CREATE TRIGGER sc_fixture_imap_generation BEFORE UPDATE ON mailboxes FOR EACH ROW
SET NEW.fixture_imap_generation = OLD.fixture_imap_generation +
    CASE WHEN NOT (BINARY NEW.password_hash <=> BINARY OLD.password_hash)
        OR (OLD.status = 'active' AND OLD.service_hold = 0 AND (NEW.status <> 'active' OR NEW.service_hold <> 0))
        THEN 1 ELSE 0 END;

CREATE SQL SECURITY DEFINER VIEW sc_native_imap_eligible AS
SELECT route.email_address, m.password_hash, route.mailbox_home, route.quota_mb,
       CONCAT('scmail-',m.id,'-',m.fixture_imap_generation) AS session_label
FROM sc_native_mailbox_route route
JOIN mailboxes m ON m.id = route.mailbox_id
WHERE CHAR_LENGTH(m.password_hash) = 60 AND BINARY LEFT(m.password_hash, 4) = BINARY '$2y$';

-- Local, one-hop aliases are a delivery lookup only. The IMAP passdb
-- deliberately does not use this view.
CREATE SQL SECURITY DEFINER VIEW sc_native_mailbox_delivery AS
SELECT r.email_address AS recipient, r.email_address AS canonical_inbox, r.mailbox_home, r.quota_mb
FROM sc_native_mailbox_route r
UNION ALL
SELECT f.source_address, r.email_address, r.mailbox_home, r.quota_mb
FROM mail_forwarders f
JOIN services e ON e.id = f.service_id
JOIN services h ON h.id = e.parent_service_id AND h.customer_id = e.customer_id
JOIN domains d ON d.id = f.domain_id AND d.customer_id = h.customer_id AND d.service_id = h.id
JOIN sc_native_mailbox_route r ON r.email_address = f.destination_address
JOIN mailboxes m ON m.id = r.mailbox_id AND m.service_id = e.id
WHERE f.status = 'active'
  AND d.status IN ('dns_ready', 'ssl_active', 'active')
  AND BINARY f.destination_address = BINARY r.email_address
  AND BINARY f.source_address <> BINARY f.destination_address
  AND BINARY f.source_address = BINARY CONCAT(SUBSTRING_INDEX(f.source_address, '@', 1), '@', d.domain_name)
  AND BINARY SUBSTRING_INDEX(f.source_address, '@', 1) REGEXP '^[a-z0-9]([a-z0-9._-]{0,62}[a-z0-9])?$'
  AND BINARY SUBSTRING_INDEX(f.source_address, '@', 1) NOT REGEXP '[^a-z0-9._-]'
  AND SUBSTRING_INDEX(f.source_address, '@', 1) NOT LIKE '%..%'
  AND BINARY d.domain_name NOT REGEXP '[^a-z0-9.-]'
  AND BINARY d.domain_name REGEXP '^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?([.][a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$'
  AND CHAR_LENGTH(f.source_address) <= 254
  AND NOT EXISTS (SELECT 1 FROM mailboxes collision WHERE collision.email_address = f.source_address)
  AND NOT EXISTS (SELECT 1 FROM mail_forwarders next_alias WHERE next_alias.source_address = f.destination_address AND next_alias.status = 'active');
