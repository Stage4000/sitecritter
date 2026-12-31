<?php

declare(strict_types=1);

use App\Services\NativeMailboxDeliveryLookup;

$fixture = static function (): array {
    // Fail loudly if fixture SQL drifts. There are no live recipients or credentials.
    $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, service_type TEXT, status TEXT,
        parent_service_id INTEGER NULL, parent_hold_service_id INTEGER NULL);
        CREATE TABLE domains(id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER, domain_name TEXT, status TEXT);
        CREATE TABLE mailboxes(id INTEGER PRIMARY KEY, service_id INTEGER, domain_id INTEGER, local_part TEXT,
        email_address TEXT COLLATE NOCASE UNIQUE, quota_mb INTEGER, password_hash TEXT, status TEXT, service_hold INTEGER,
        provisioned_at TEXT NULL, mailbox_path TEXT);
        INSERT INTO services VALUES (10, 1, 'website_hosting', 'active', NULL, NULL), (11, 1, 'email_service', 'active', 10, NULL),
        (20, 2, 'website_hosting', 'active', NULL, NULL), (21, 2, 'email_service', 'active', 20, NULL);
        INSERT INTO domains VALUES (110, 10, 1, 'one.example', 'dns_ready'), (220, 20, 2, 'two.example', 'ssl_active');
        INSERT INTO mailboxes VALUES
        (1,11,110,'billing','billing@one.example',256,'fixture-not-a-secret','active',0,'2026-01-01','/untrusted/path'),
        (2,21,220,'billing','billing@two.example',512,'fixture-not-a-secret','active',0,'2026-01-01','/other/path')");
    $pdo->exec("ALTER TABLE services ADD COLUMN suspension_reason TEXT NULL;
        CREATE TABLE customers(id INTEGER PRIMARY KEY,status TEXT); INSERT INTO customers VALUES(1,'active'),(2,'active')");
    return [$pdo, new NativeMailboxDeliveryLookup($pdo)];
};

return [
    'webmail directory resolves only requested service mailboxes without credentials or stored paths' => static function () use ($fixture): void {
        [$pdo, $lookup] = $fixture();
        $pdo->exec("ALTER TABLE mailboxes ADD COLUMN native_session_generation INTEGER NOT NULL DEFAULT 1;
            ALTER TABLE mailboxes DROP COLUMN password_hash;
            INSERT INTO mailboxes VALUES (3,11,110,'sales','sales@one.example',128,'active',0,'2026-01-01','/private/path',2)");
        test_assert_same([1=>'billing@one.example'], $lookup->directoryRecipients(1, 11, [1, 2]));
        test_assert_same([3=>'sales@one.example'], $lookup->directoryRecipients(1, 11, [3]));
        test_assert_same([], $lookup->directoryRecipients(2, 11, [1, 2, 3]));
        test_assert_same([], $lookup->directoryRecipients(1, 21, [2]));
        test_assert_same([], $lookup->directoryRecipients(1, 11, []));
        test_assert_same([], $lookup->directoryRecipients(1, 11, range(1, 51)));
        $rows = $lookup->directoryRecipients(1, 11, [3, 2, 1]);
        ksort($rows);
        test_assert_same([1=>'billing@one.example', 3=>'sales@one.example'], $rows);
        $pdo->exec("UPDATE mailboxes SET native_session_generation=0 WHERE id=1");
        test_assert_same([3=>'sales@one.example'], $lookup->directoryRecipients(1, 11, [1, 3]));
        $pdo->exec("UPDATE mailboxes SET local_part='wrong' WHERE id=3");
        test_assert_same([], $lookup->directoryRecipients(1, 11, [1, 3]));
        $pdo->beginTransaction();
        test_assert_throws(static fn () => $lookup->directoryRecipients(1, 11, [1]), RuntimeException::class);
        $pdo->rollBack();
    },
    'dashboard mailbox windows stay independent under holds, multiple services and large inboxes' =>
    static function () use ($fixture): void {
        [$pdo, $lookup] = $fixture();
        $pdo->exec("ALTER TABLE mailboxes ADD COLUMN native_session_generation INTEGER DEFAULT 1;
            INSERT INTO services (id,customer_id,service_type,status,parent_service_id)
            VALUES(12,1,'email_service','active',10)");
        $insert = $pdo->prepare("INSERT INTO mailboxes
            (id,service_id,domain_id,local_part,email_address,quota_mb,status,service_hold,provisioned_at,mailbox_path)
            VALUES (?,12,110,?,?,512,'active',0,'2026-01-01','/synthetic')");
        foreach (range(101, 129) as $id) {
            $insert->execute([$id, 'shop' . $id, 'shop' . $id . '@one.example']);
        }
        $addresses = $lookup->dashboardRecipients(1, [12, 11, 21]);
        test_assert_same([11, 12], array_keys($addresses));
        test_assert_same([1 => 'billing@one.example'], $addresses[11]);
        test_assert_same(range(129, 118), array_keys($addresses[12]));
        test_assert_same([101 => 'shop101@one.example'], $lookup->directoryRecipients(1, 12, [101]));
        test_assert_same([21 => [2 => 'billing@two.example']], $lookup->dashboardRecipients(2, [12, 11, 21]));
        test_assert_same([], $lookup->dashboardRecipients(1, []));
        test_assert_same([], $lookup->dashboardRecipients(1, range(1, 51)));
        $pdo->exec("UPDATE mailboxes SET native_session_generation=0 WHERE id=128;
            UPDATE mailboxes SET local_part='different' WHERE id=127;
            UPDATE mailboxes SET service_hold=1 WHERE id=126");
        $held = $lookup->dashboardRecipients(1, [12]);
        test_assert_same([129,125,124], array_slice(array_keys($held[12]), 0, 3));
        $pdo->beginTransaction();
        test_assert_throws(static fn () => $lookup->dashboardRecipients(1, [11]), RuntimeException::class);
        $pdo->rollBack();
    },
    'native mail recipient lookup keeps similarly named tenants separate and derives its own relative path' => static function () use ($fixture): void {
        [, $lookup] = $fixture();
        test_assert_same(['mailboxId'=>1,'customerId'=>1,'serviceId'=>11,'domainId'=>110,'recipient'=>'billing@one.example',
            'relativeMaildir'=>'service-11/domains/one.example/mailboxes/billing/Maildir','quotaMb'=>256],
            $lookup->recipient('Billing@ONE.example'));
        test_assert_same(2, $lookup->recipient('billing@two.example')['customerId'] ?? null);
        foreach (['billing@unknown.example','billing+tag@one.example','../billing@one.example','billing@one.example.',
                  "billing@one.example\r\n", "billing@one.example\0", 'billing@localhost', 'b..lling@one.example'] as $address) {
            test_assert_same(null, $lookup->recipient($address));
        }
    },
    'native mail denies foreign or stale domain ownership and does not use input or stored paths as authority' => static function () use ($fixture): void {
        foreach (["UPDATE mailboxes SET domain_id=220 WHERE id=1",
                  "UPDATE domains SET customer_id=2 WHERE id=110",
                  "UPDATE domains SET service_id=20 WHERE id=110",
                  "UPDATE services SET parent_service_id=20 WHERE id=11",
                  "UPDATE services SET parent_service_id=NULL WHERE id=11",
                  "UPDATE domains SET domain_name='changed.example' WHERE id=110",
                  "UPDATE mailboxes SET local_part='different' WHERE id=1",
                  "UPDATE mailboxes SET email_address='BILLING@one.example' WHERE id=1",
                  "UPDATE services SET service_type='domain' WHERE id=11",
                  "UPDATE services SET service_type='email_service' WHERE id=10"] as $change) {
            [$pdo, $lookup] = $fixture();
            $pdo->exec($change);
            test_assert_same(null, $lookup->recipient('billing@one.example'));
            test_assert_same(2, $lookup->recipient('billing@two.example')['customerId'] ?? null);
        }
    },
    'native mail denies held, inactive, unprovisioned and zero-quota records without caching a previous allow' => static function () use ($fixture): void {
        foreach (["UPDATE mailboxes SET service_hold=1 WHERE id=1",
                  "UPDATE mailboxes SET status='suspended' WHERE id=1",
                  "UPDATE mailboxes SET status='queued' WHERE id=1",
                  "UPDATE mailboxes SET provisioned_at=NULL WHERE id=1",
                  "UPDATE mailboxes SET mailbox_path='' WHERE id=1",
                  "UPDATE mailboxes SET quota_mb=0 WHERE id=1",
                  "UPDATE services SET status='suspended' WHERE id=11",
                  "UPDATE services SET status='runtime_ready' WHERE id=10",
                  "UPDATE services SET parent_hold_service_id=10 WHERE id=11",
                  "UPDATE services SET suspension_reason='synthetic website hold' WHERE id=10",
                  "UPDATE services SET suspension_reason='synthetic mail hold' WHERE id=11",
                  "UPDATE customers SET status='inactive' WHERE id=1",
                  "UPDATE domains SET status='pending_dns' WHERE id=110"] as $change) {
            [$pdo, $lookup] = $fixture();
            test_assert_same(1, $lookup->recipient('billing@one.example')['mailboxId'] ?? null);
            $pdo->exec($change);
            test_assert_same(null, $lookup->recipient('billing@one.example'));
            test_assert_same(2, $lookup->recipient('billing@two.example')['mailboxId'] ?? null);
        }
        [$pdo, $lookup] = $fixture();
        $pdo->exec('UPDATE mailboxes SET service_hold=1 WHERE id=1');
        test_assert_same(null, $lookup->recipient('billing@one.example'));
        $pdo->exec('UPDATE mailboxes SET service_hold=0 WHERE id=1');
        test_assert_same(1, $lookup->recipient('billing@one.example')['mailboxId'] ?? null);
    },
    'native mail authenticates only eligible tenant-bound inboxes and never exposes password hashes' => static function () use ($fixture): void {
        [$pdo, $lookup] = $fixture();
        $hash = password_hash('fixture secret 123', PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE mailboxes SET password_hash=? WHERE id=1')->execute([$hash]);
        test_assert_same(true, $lookup->authenticate('Billing@ONE.example', 'fixture secret 123', 1, 11));
        test_assert_same(false, $lookup->authenticate('billing@one.example', 'wrong secret', 1, 11));
        test_assert_same(false, $lookup->authenticate('billing@one.example', 'fixture secret 123', 2, 11));
        test_assert_same(false, $lookup->authenticate('billing@one.example', 'fixture secret 123', 1, 21));
        test_assert_same(false, $lookup->authenticate('billing@one.example', '', 1, 11));
        test_assert_same(false, $lookup->authenticate('billing@one.example', str_repeat('x', 4097), 1, 11));
        test_assert_same(false, $lookup->authenticate('billing@two.example', 'fixture secret 123', 1, 11));
        test_assert_same(false, $lookup->authenticate('billing@one.example', 'fixture secret 123', 0, 11));
        test_assert_same(false, str_contains(json_encode($lookup->recipient('billing@one.example')), 'password'));
        $pdo->exec("UPDATE mailboxes SET status='suspended' WHERE id=1");
        test_assert_same(false, $lookup->authenticate('billing@one.example', 'fixture secret 123', 1, 11));
        $pdo->exec("UPDATE mailboxes SET status='active' WHERE id=1");
        test_assert_same(true, $lookup->authenticate('billing@one.example', 'fixture secret 123', 1, 11));
        foreach ([
            ["UPDATE services SET suspension_reason='synthetic website hold' WHERE id=10","UPDATE services SET suspension_reason=NULL WHERE id=10"],
            ["UPDATE services SET suspension_reason='synthetic mail hold' WHERE id=11","UPDATE services SET suspension_reason=NULL WHERE id=11"],
            ["UPDATE customers SET status='inactive' WHERE id=1","UPDATE customers SET status='active' WHERE id=1"],
        ] as [$hold,$release]) {
            $pdo->exec($hold);
            test_assert_same(false, $lookup->authenticate('billing@one.example', 'fixture secret 123', 1, 11));
            $pdo->exec($release);
            test_assert_same(true, $lookup->authenticate('billing@one.example', 'fixture secret 123', 1, 11));
        }
        $pdo->exec("UPDATE services SET status='suspended' WHERE id=11");
        test_assert_same(false, $lookup->authenticate('billing@one.example', 'fixture secret 123', 1, 11));
    },
    'recipient authority works even when credential storage is not visible' => static function () use ($fixture): void {
        [$pdo, $lookup] = $fixture();
        $pdo->exec('ALTER TABLE mailboxes DROP COLUMN password_hash');
        test_assert_same(1, $lookup->recipient('billing@one.example')['mailboxId'] ?? null);
        test_assert_throws(static fn () => $lookup->authenticatedSession('billing@one.example', 'test', 1, 11), PDOException::class);
    },
    'authenticated session policy tracks quota, holds and password rotation without stored paths' => static function () use ($fixture): void {
        [$pdo, $lookup] = $fixture();
        $update = $pdo->prepare('UPDATE mailboxes SET password_hash=? WHERE id=1');
        $update->execute([password_hash('old fixture', PASSWORD_DEFAULT)]);
        $plan = ['recipient'=>'billing@one.example',
            'relativeMaildir'=>'service-11/domains/one.example/mailboxes/billing/Maildir','quotaMb'=>256];
        test_assert_same($plan, $lookup->authenticatedSession('Billing@ONE.example', 'old fixture', 1, 11));
        test_assert_same(null, $lookup->authenticatedSession('billing@one.example', 'old fixture', 2, 21));
        $pdo->exec('UPDATE mailboxes SET quota_mb=384, service_hold=1 WHERE id=1');
        test_assert_same(null, $lookup->authenticatedSession('billing@one.example', 'old fixture', 1, 11));
        $update->execute([password_hash('new fixture', PASSWORD_DEFAULT)]);
        $pdo->exec('UPDATE mailboxes SET service_hold=0 WHERE id=1');
        test_assert_same(null, $lookup->authenticatedSession('billing@one.example', 'old fixture', 1, 11));
        $plan['quotaMb'] = 384;
        test_assert_same($plan, $lookup->authenticatedSession('billing@one.example', 'new fixture', 1, 11));
    },
    'native mail never uses an existing transaction snapshot as fresh authority' => static function () use ($fixture): void {
        [$pdo, $lookup] = $fixture();
        $pdo->beginTransaction();
        try {
            test_assert_throws(static fn () => $lookup->recipient('billing@one.example'), RuntimeException::class,
                'fresh primary statement');
        } finally {
            $pdo->rollBack();
        }
        test_assert_same(1, $lookup->recipient('billing@one.example')['mailboxId'] ?? null);
    },
    'mail recipient database outage is not a permanent unknown-recipient decision' => static function () use ($fixture): void {
        [$pdo,$lookup] = $fixture();
        $pdo->exec('DROP TABLE mailboxes');
        test_assert_throws(static fn () => $lookup->recipient('billing@one.example'), PDOException::class);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        test_assert_throws(static fn () => $lookup->recipient('billing@one.example'), RuntimeException::class, 'unavailable');
    },
];
