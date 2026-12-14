<?php

declare(strict_types=1);

use App\Services\DnsRecordTemplatePolicy;

return [
    'web record template includes apex and www records' => static function (): void {
        test_assert_true(class_exists(DnsRecordTemplatePolicy::class), 'DnsRecordTemplatePolicy class is missing.');

        $policy = new DnsRecordTemplatePolicy();
        $records = $policy->requiredWebRecords('example.com', '203.0.113.10');

        test_assert_count(2, $records);
        test_assert_same('A', $records[0]['type']);
        test_assert_same('@', $records[0]['host']);
        test_assert_same('CNAME', $records[1]['type']);
        test_assert_same('www', $records[1]['host']);
    },
    'literal saved IPv6 addresses produce valid apex AAAA records' => static function (): void {
        $policy = new DnsRecordTemplatePolicy();
        $target = '2001:db8::1234';
        $required = $policy->requiredWebRecords('example.test', $target);
        test_assert_same(['type'=>'AAAA','host'=>'@','value'=>'2001:db8::1234','priority'=>null], $required[0]);
        test_assert_same(['type'=>'CNAME','host'=>'www','value'=>'example.test','priority'=>null], $required[1]);
        test_assert_same([], $policy->missingRecords($required, $required));
        $zone = (new App\Services\BindZoneRenderer())->render('example.test', $required, ['ns1.example.invalid'], 3600, 1);
        test_assert_true(str_contains($zone, '@ 3600 IN AAAA 2001:db8::1234'));
        test_assert_true(!str_contains($zone, '@ 3600 IN A 2001:db8::1234'));
        foreach (['host.example.test', '2001:db8::1/64', '[2001:db8::1]:443'] as $invalid) {
            test_assert_throws(fn () => $policy->requiredWebRecords('example.test', $invalid), RuntimeException::class, 'literal IPv4 or IPv6');
        }
    },
    'mail record template includes the managed mail baseline' => static function (): void {
        test_assert_true(class_exists(DnsRecordTemplatePolicy::class), 'DnsRecordTemplatePolicy class is missing.');

        $policy = new DnsRecordTemplatePolicy();
        $records = $policy->requiredMailRecords('example.com', 'mail.example.test', '203.0.113.25', 'dkim-key');

        test_assert_count(6, $records);
        test_assert_same('MX', $records[1]['type']);
        test_assert_same('_dmarc', $records[3]['host']);
        test_assert_same('default._domainkey', $records[4]['host']);
    },
    'DNS provisioning and reconciliation save and restore only the matching address family' => static function (): void {
        $app = new App\Application(['db' => ['dsn'=>'sqlite::memory:', 'user'=>'', 'pass'=>'',
            'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]]);
        $pdo = $app->db()->pdo();
        $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-12-10 00:00:00');
        $pdo->exec("CREATE TABLE dns_zones(id INTEGER PRIMARY KEY, customer_id INTEGER, service_id INTEGER, domain_id INTEGER,
            zone_name TEXT, status TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE dns_records(id INTEGER PRIMARY KEY, zone_id INTEGER, type TEXT, host TEXT, value TEXT,
            ttl INTEGER, priority INTEGER, is_system_managed INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE domains(id INTEGER PRIMARY KEY, customer_id INTEGER, service_id INTEGER, domain_name TEXT,
            status TEXT, dns_target TEXT);
            CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, service_type TEXT, parent_service_id INTEGER);
            CREATE TABLE service_events(service_id INTEGER, event_type TEXT, message TEXT, created_at TEXT);
            CREATE TABLE audit_logs(actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT,
            created_at TEXT);
            INSERT INTO services VALUES(2,1,'website_hosting',NULL);
            INSERT INTO domains VALUES(3,1,2,'apex.invalid','pending_dns','2001:db8::42')");
        $dns = new App\Services\DnsService($app);
        test_assert_throws(fn () => $dns->provisionZoneForDomain(1, 2, 3, 'apex.invalid', 'not-an-address'),
            RuntimeException::class, 'literal IPv4 or IPv6');
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM dns_zones')->fetchColumn());
        $id = $dns->provisionZoneForDomain(1, 2, 3, 'apex.invalid', '2001:db8::42');
        $rows = fn (): array => $pdo->query('SELECT type,host,value FROM dns_records ORDER BY type')->fetchAll();
        $expected = [['type'=>'AAAA','host'=>'@','value'=>'2001:db8::42'],
            ['type'=>'CNAME','host'=>'www','value'=>'apex.invalid']];
        test_assert_same($expected, $rows());
        $pdo->exec("DELETE FROM dns_records WHERE type='AAAA'");
        $dns->handleReconciliationSweep([]);
        test_assert_same($expected, $rows());
        test_assert_same($id, $dns->provisionZoneForDomain(1, 2, 3, 'apex.invalid', '2001:db8::42'));
        $dns->handleReconciliationSweep([]);
        test_assert_same($expected, $rows());
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='dns_reconciled'")->fetchColumn());
    },
    'malformed required records fail before a DNS template can be used' => static function (): void {
        $policy = new DnsRecordTemplatePolicy();
        $required = $policy->requiredMailRecords('example.test', 'mail.example.test', '203.0.113.25', 'test-key');
        $mx = $required[1];
        foreach ([null, ['type' => 'MX'], array_replace($mx, ['priority' => '10']),
            array_replace($mx, ['value' => ['mail.example.test']])] as $invalid) {
            test_assert_throws(fn () => $policy->missingRecords([$mx], [$mx, $invalid]),
                UnexpectedValueException::class, 'invalid record');
        }
        test_assert_same([$mx], $policy->missingRecords([null, array_replace($mx, ['priority' => '10'])], [$mx]));
        test_assert_same([], $policy->missingRecords([null, $mx], [$mx]));
    },
    'missing record detection is idempotent' => static function (): void {
        test_assert_true(class_exists(DnsRecordTemplatePolicy::class), 'DnsRecordTemplatePolicy class is missing.');

        $policy = new DnsRecordTemplatePolicy();
        $required = $policy->requiredWebRecords('example.com', '203.0.113.10');
        $existing = [
            ['type' => 'A', 'host' => '@', 'value' => '203.0.113.10', 'priority' => null],
        ];

        $missing = $policy->missingRecords($existing, $required);

        test_assert_count(1, $missing);
        test_assert_same('www', $missing[0]['host']);
    },
];
