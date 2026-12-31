<?php

declare(strict_types=1);

use App\Services\RegistrarOperationLedger;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/AdminServiceReviewFixture.php';
require_once dirname(__DIR__) . '/Support/RegistrarLedgerFixture.php';

$fixture = admin_service_review_fixture();
try {
    $mode = $argv[1] ?? 'owner';
    $pdo = $fixture->pdo;
    $pdo->exec("PRAGMA query_only=OFF;
        ALTER TABLE backups ADD COLUMN backup_type TEXT;
        ALTER TABLE jobs ADD COLUMN status TEXT;
        ALTER TABLE domains ADD COLUMN delegation_error TEXT;
        ALTER TABLE domains ADD COLUMN delegation_checked_at TEXT;
        UPDATE services SET status='active' WHERE id=11;
        UPDATE plans SET builder_enabled=0 WHERE id=1;
        UPDATE domains SET domain_name='studio.example.invalid', registrar_provider='namesilo',
            registrar_status='active', expires_at='2099-01-01' WHERE id=31;
        DELETE FROM provisioning_steps WHERE service_id=11;");
    if ($mode === 'namesilo' || $mode === 'missing') {
        $fixture->close();
        $fixture = new Tests\Support\SiteConnectionFixture($pdo, false, ['registrar' => ['provider' => 'namesilo']]);
    }
    $fixture->actor = match ($mode) {
        'foreign' => 2, 'mixed' => 5, default => 1,
    };

    // Use the real hold writer, then copy its synthetic rows into the read-only service fixture.
    [$source, $db] = registrar_ledger_fixture();
    $db->exec("INSERT INTO customers VALUES(1,'active');
        INSERT INTO services VALUES(11,1,'website_hosting','active','paid');
        INSERT INTO domains VALUES(1,11,1,'studio.example.invalid','namesilo','active','local-reference','2099-01-01');");
    $ledger = new RegistrarOperationLedger($db);
    $ledger->hold(registrar_ledger_claim($source, registrar_ledger_payload('domain.register', 'private-foreign.invalid', 2)));
    for ($i = 1; $i <= 6; ++$i) {
        $name = ($i === 6 ? str_repeat('a', 62) : 'studio-' . $i) . '.example.invalid';
        $payload = registrar_ledger_payload('domain.register', $name, 11);
        $payload['expected_customer_id'] = 1;
        $ledger->hold(registrar_ledger_claim($source, $payload));
    }
    $payload = registrar_ledger_payload('domain.renew', 'studio.example.invalid', 11);
    $payload['expected_customer_id'] = 1;
    $payload['years'] = 2;
    $held = $ledger->hold(registrar_ledger_claim($source, $payload, 'domain.renew'));
    $ledger->review($held['operation_id'], 1, 10, 'quarantine', str_repeat('f', 64));

    $pdo->exec($db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='domain_registrar_operations'")->fetchColumn());
    $pdo->exec('DELETE FROM jobs');
    foreach (['jobs' => 'id,type,payload_json', 'domain_registrar_operations' => '*'] as $table => $columns) {
        foreach ($db->query("SELECT $columns FROM $table") as $record) {
            $insert = 'INSERT INTO ' . $table . '(' . implode(',', array_keys($record)) . ')';
            $pdo->prepare($insert . ' VALUES (' . implode(',', array_fill(0, count($record), '?')) . ')')
                ->execute(array_values($record));
        }
    }
    if ($mode === 'orphan') $pdo->exec("UPDATE jobs SET payload_json='PRIVATE_STALE_BINDING' WHERE type='domain.renew'");
    if ($mode === 'missing') $pdo->exec('DROP TABLE domain_registrar_operations');
    if ($mode === 'empty') $pdo->exec('DELETE FROM domain_registrar_operations WHERE service_id=11');
    if ($mode === 'preview') $_SESSION['admin_customer_preview'] = ['customer_id' => 1];
    if ($mode === 'switch') $_SESSION['customer_support_session'] = ['support_mode' => 'admin_switch'];

    $path = $argv[3] ?? '/services/11';
    if ($path === '/websites' && $mode !== 'unavailable') {
        $pdo->exec("ALTER TABLE domains ADD COLUMN registrar_last_error TEXT;
            UPDATE domains SET domain_name='print.example.invalid', registrar_status='external' WHERE id=30;
            UPDATE domains SET expires_at=date('now') WHERE id=31;
            UPDATE domains SET domain_name='other-owner.example.invalid',
                registrar_provider='namesilo', registrar_status='active', expires_at=date('now') WHERE id=32;
            INSERT INTO domains (id,customer_id,service_id,domain_name,is_primary,status,registrar_provider,registrar_status,expires_at,registrar_last_error)
            VALUES (33,1,12,'mismatched.example.invalid',0,'dns_ready','namesilo','active',date('now'),NULL),
                (34,1,14,'orchard.example.invalid',0,'dns_ready','namesilo','active',date('now','-1 day'),NULL),
                (35,1,10,'shop.example.invalid',0,'pending_dns','namesilo','active','2028-11-28','PRIVATE_REFRESH_ERROR'),
                (36,1,10,'papers.example.invalid',0,'pending_dns','namesilo','pending',NULL,NULL),
                (37,1,11,'cards.example.invalid',0,'dns_ready','namesilo','active',date('now','+7 days'),NULL),
                (38,1,11,'simulated.example.invalid',0,'dns_ready','simulated','active',date('now','+90 days'),NULL)");
        if ($mode === 'many') {
            $insert = $pdo->prepare("INSERT INTO domains
                (customer_id,service_id,domain_name,is_primary,status,registrar_provider,registrar_status,expires_at)
                VALUES(1,11,?,0,'dns_ready','namesilo','active',date('now','+15 days'))");
            foreach (range(1, 15) as $id) $insert->execute([sprintf('spring-%02d.example.invalid', $id)]);
            $insert->execute([str_repeat('a', 62) . '.spring.example.invalid']);
        }
        if ($mode === 'none') $pdo->exec('DELETE FROM domains WHERE customer_id = 1');
        if ($mode === 'guest') $fixture->actor = null;
        if ($mode === 'admin') $fixture->actor = 4;
    }

    parse_str($argv[2] ?? '', $query);
    $before = $pdo->query('SELECT total_changes()')->fetchColumn();
    $pdo->exec('PRAGMA query_only=ON');
    [$status, $headers, $body] = $fixture->dispatch('GET', $path, query: $query);
    test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());
    test_assert_same(0, $fixture->observer->calls);
    echo json_encode(['status' => $status, 'body' => $body, 'headers' => $headers], JSON_THROW_ON_ERROR);
} finally {
    $fixture->close();
}
