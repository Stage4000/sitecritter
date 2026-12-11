<?php

declare(strict_types=1);

use App\Services\NativeMailboxAliasLookup;

$aliasFixture = static function (): array {
    $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, service_type TEXT, status TEXT,
        parent_service_id INTEGER NULL, parent_hold_service_id INTEGER NULL);
        CREATE TABLE domains(id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER, domain_name TEXT, status TEXT);
        CREATE TABLE mailboxes(id INTEGER PRIMARY KEY, service_id INTEGER, domain_id INTEGER, local_part TEXT,
        email_address TEXT COLLATE NOCASE UNIQUE, quota_mb INTEGER, status TEXT, service_hold INTEGER,
        provisioned_at TEXT NULL, mailbox_path TEXT);
        CREATE TABLE mail_forwarders(id INTEGER PRIMARY KEY, service_id INTEGER, domain_id INTEGER,
        source_address TEXT COLLATE NOCASE, destination_address TEXT, status TEXT);
        INSERT INTO services VALUES
            (10,1,'website_hosting','active',NULL,NULL),(11,1,'email_service','active',10,NULL),
            (20,2,'website_hosting','active',NULL,NULL),(21,2,'email_service','active',20,NULL),
            (31,1,'email_service','active',10,NULL);
        INSERT INTO domains VALUES (110,10,1,'one.example','dns_ready'),(111,10,1,'other.example','ssl_active'),
            (220,20,2,'two.example','ssl_active');
        INSERT INTO mailboxes VALUES
            (1,11,111,'billing','billing@other.example',256,'active',0,'2026-01-01','/not/a/routing/path'),
            (2,21,220,'billing','billing@two.example',512,'active',0,'2026-01-01','/private'),
            (3,31,110,'sales','sales@one.example',128,'active',0,'2026-01-01','/private');
        INSERT INTO mail_forwarders VALUES (50,11,110,'accounts@one.example','billing@other.example','active'),
            (51,21,220,'accounts@two.example','billing@two.example','active')");
    $pdo->exec("ALTER TABLE services ADD COLUMN suspension_reason TEXT NULL;
        CREATE TABLE customers(id INTEGER PRIMARY KEY,status TEXT); INSERT INTO customers VALUES(1,'active'),(2,'active')");
    return [$pdo, new NativeMailboxAliasLookup($pdo)];
};

return [
    'local alias resolves only to a provisioned inbox in the requested active email service' => static function () use ($aliasFixture): void {
        [, $lookup] = $aliasFixture();
        test_assert_same(['relativeMaildir' => 'service-11/domains/other.example/mailboxes/billing/Maildir','quotaMb' => 256],
            $lookup->plan('ACCOUNTS@ONE.EXAMPLE', 1, 11));
        test_assert_same(512, $lookup->plan('accounts@two.example', 2, 21)['quotaMb'] ?? null);
        foreach ([[1,21],[2,11],[0,11],[1,31],[1,0]] as [$customer,$service]) {
            test_assert_same(null, $lookup->plan('accounts@one.example', $customer, $service));
        }
        foreach (["accounts@one.example\r\n", "accounts\0@one.example", 'accounts@one.example.', '../accounts@one.example',
                  'accounts@localhost', 'billing@other.example'] as $input) {
            test_assert_same(null, $lookup->plan($input, 1, 11));
        }
    },
    'changes on either side of a local alias fail closed without caching a previous allow' => static function () use ($aliasFixture): void {
        foreach ([
            "UPDATE services SET parent_hold_service_id=10 WHERE id=11",
            "UPDATE services SET suspension_reason='synthetic website hold' WHERE id=10",
            "UPDATE services SET suspension_reason='synthetic mail hold' WHERE id=11",
            "UPDATE customers SET status='inactive' WHERE id=1",
            "UPDATE services SET status='suspended' WHERE id=10",
            "UPDATE services SET status='suspended' WHERE id=11", "UPDATE services SET parent_service_id=20 WHERE id=11",
            "UPDATE domains SET status='pending_dns' WHERE id=110", "UPDATE domains SET status='pending_dns' WHERE id=111",
            "UPDATE domains SET customer_id=2 WHERE id=111", "UPDATE domains SET domain_name='former.example' WHERE id=110",
            "UPDATE domains SET domain_name='former.example' WHERE id=111", "UPDATE mail_forwarders SET domain_id=111 WHERE id=50",
            "UPDATE mail_forwarders SET status='disabled' WHERE id=50", "UPDATE mailboxes SET service_hold=1 WHERE id=1",
            "UPDATE mailboxes SET status='suspended' WHERE id=1", "UPDATE mailboxes SET provisioned_at=NULL WHERE id=1",
            "UPDATE mailboxes SET mailbox_path='' WHERE id=1", "UPDATE mailboxes SET quota_mb=0 WHERE id=1",
            "UPDATE mailboxes SET local_part='sales' WHERE id=1", "UPDATE mailboxes SET email_address='BILLING@other.example' WHERE id=1",
            "UPDATE mail_forwarders SET source_address='ACCOUNTS@one.example' WHERE id=50",
        ] as $change) {
            [$pdo, $lookup] = $aliasFixture();
            test_assert_same(256, $lookup->plan('accounts@one.example', 1, 11)['quotaMb'] ?? null);
            $pdo->exec($change);
            test_assert_same(null, $lookup->plan('accounts@one.example', 1, 11));
            test_assert_same(512, $lookup->plan('accounts@two.example', 2, 21)['quotaMb'] ?? null);
        }
    },
    'alias routing refuses external, cross-service, overlapping, duplicate, chained and cyclic routes' => static function () use ($aliasFixture): void {
        foreach ([
            "UPDATE mail_forwarders SET destination_address='person@outside.example' WHERE id=50",
            "UPDATE mail_forwarders SET destination_address='billing@two.example' WHERE id=50",
            "UPDATE mail_forwarders SET destination_address='sales@one.example' WHERE id=50",
            "UPDATE mail_forwarders SET destination_address=source_address WHERE id=50",
            "INSERT INTO mailboxes VALUES (4,11,110,'accounts','accounts@one.example',256,'suspended',1,NULL,NULL)",
            "INSERT INTO mail_forwarders VALUES (52,11,111,'billing@other.example','accounts@one.example','active')",
            "INSERT INTO mail_forwarders VALUES (52,11,110,'accounts@one.example','billing@other.example','active')",
        ] as $change) {
            [$pdo, $lookup] = $aliasFixture();
            $pdo->exec($change);
            test_assert_same(null, $lookup->plan('accounts@one.example', 1, 11));
        }
    },
    'alias lookup treats stale transaction or SQL failure as temporary, never recipient rejection' => static function () use ($aliasFixture): void {
        [$pdo, $lookup] = $aliasFixture();
        $pdo->beginTransaction();
        try {
            test_assert_throws(static fn () => $lookup->plan('accounts@one.example', 1, 11), RuntimeException::class, 'fresh primary');
        } finally {
            $pdo->rollBack();
        }
        $pdo->exec('DROP TABLE mail_forwarders');
        test_assert_throws(static fn () => $lookup->plan('accounts@one.example', 1, 11), PDOException::class);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        test_assert_throws(static fn () => $lookup->plan('accounts@one.example', 1, 11), RuntimeException::class, 'unavailable');
    },
];
