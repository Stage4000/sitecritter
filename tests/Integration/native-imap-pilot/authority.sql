-- Fixture-only authority for the standalone IMAP integration test. Do not install on a deployed database.
CREATE SQL SECURITY DEFINER VIEW sc_native_mailbox_route AS
SELECT m.id AS mailbox_id, m.email_address, m.quota_mb,
       CONCAT('service-', e.id, '/domains/', d.domain_name, '/mailboxes/', m.local_part) AS mailbox_home
FROM mailboxes m
JOIN services e ON e.id = m.service_id
JOIN services h ON h.id = e.parent_service_id AND h.customer_id = e.customer_id
JOIN domains d ON d.id = m.domain_id AND d.customer_id = h.customer_id AND d.service_id = h.id
WHERE m.status = 'active' AND m.service_hold = 0
  AND m.provisioned_at IS NOT NULL AND m.mailbox_path IS NOT NULL AND m.mailbox_path <> ''
  AND m.quota_mb > 0
  AND e.service_type = 'email_service' AND e.status = 'active' AND e.parent_hold_service_id IS NULL
  AND h.service_type = 'website_hosting' AND h.status = 'active' AND h.parent_hold_service_id IS NULL
  AND d.status IN ('dns_ready', 'ssl_active', 'active')
  AND BINARY m.local_part REGEXP '^[a-z0-9]([a-z0-9._-]{0,62}[a-z0-9])?$'
  AND BINARY m.local_part NOT REGEXP '[^a-z0-9._-]'
  AND m.local_part NOT LIKE '%..%'
  AND BINARY d.domain_name NOT REGEXP '[^a-z0-9.-]'
  AND BINARY d.domain_name REGEXP '^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?([.][a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$'
  AND BINARY m.email_address = BINARY CONCAT(m.local_part, '@', d.domain_name)
  AND CHAR_LENGTH(m.email_address) <= 254;

CREATE SQL SECURITY DEFINER VIEW sc_native_imap_eligible AS
SELECT route.email_address, m.password_hash, route.mailbox_home, route.quota_mb
FROM sc_native_mailbox_route route
JOIN mailboxes m ON m.id = route.mailbox_id
WHERE CHAR_LENGTH(m.password_hash) = 60 AND BINARY LEFT(m.password_hash, 4) = BINARY '$2y$';
