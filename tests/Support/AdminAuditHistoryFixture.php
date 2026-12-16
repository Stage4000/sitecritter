<?php

declare(strict_types=1);

namespace Tests\Support;

require_once __DIR__ . '/SiteConnectionFixture.php';

/** Deterministic audit activity on the disposable routed application. */
function adminAuditHistoryFixture(): SiteConnectionFixture
{
    $fixture = new SiteConnectionFixture();
    $fixture->actor = 4;
    $fixture->pdo->exec("CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY, user_id INTEGER);
        INSERT INTO platform_owner VALUES (1,4);
        CREATE TABLE platform_super_admin_grants(user_id INTEGER PRIMARY KEY);
        INSERT INTO user_roles VALUES (2,2);
        UPDATE users SET name='System <script>unsafe()</script>' WHERE id=1;");
    $insert = $fixture->pdo->prepare('INSERT INTO audit_logs(id,actor_user_id,action,entity_type,entity_id,context_json,created_at)
        VALUES(?,?,?,?,?,?,?)');
    // Identical timestamps and interleaved IDs exercise ordering independently of the display time.
    $at = '2026-12-13 10:15:00';
    $legacy = '{"service_id":"10","zone":"example.org","reload_command":"PRIVATE_COMMAND","zone_file":"PRIVATE_PATH"}';
    for ($id = 1; $id <= 204; ++$id) {
        $insert->execute($id % 2 === 0
            ? [$id, 4, 'dns.authoritative_synced', 'domain', 30, $legacy, $at]
            : [$id, null, 'hosting.runtime_confirmed', 'service', 30, '{}', $at]);
    }
    $insert->execute([205, 1, 'builder.page_saved', 'website_page', 30, '{"note":"contextneedle"}', $at]);
    $insert->execute([206, null, 'dns.authoritative_unconfirmed', 'domain', 30, $legacy, $at]);
    $insert->execute([207, 4, 'email.mailbox_created', 'mailbox', null, '[]', $at]);

    return $fixture;
}
