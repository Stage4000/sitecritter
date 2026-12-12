<?php

declare(strict_types=1);

use App\Application;
use App\Services\DnsService;

return [
    'BIND website DNS requires an explicit non-example IPv4 and ignores the panel URL' => static function (): void {
        foreach (['', 'site.fixture.invalid', '2001:db8::1', '198.51.100.42', '192.0.2.5', '203.0.113.10',
            '127.0.1.5', '0.0.0.0', '239.1.2.3', '255.255.255.255', '10.19.1.9/24'] as $badAddress) {
            $dns = new DnsService(new Application([
                'url' => 'https://10.88.1.20',
                'dns' => ['runtime_mode' => ' BIND ', 'web_ipv4' => $badAddress],
            ]));
            test_assert_throws(static fn () => $dns->defaultWebTarget(), RuntimeException::class, 'DNS_WEB_IPV4');
        }

        $dns = new DnsService(new Application([
            'url' => 'https://panel.fixture.invalid',
            'dns' => ['runtime_mode' => 'bind', 'web_ipv4' => ' 10.19.1.9 '],
        ]));
        test_assert_same('10.19.1.9', $dns->defaultWebTarget());
    },
    'Simulated website DNS preserves fixture defaults' => static function (): void {
        test_assert_same('203.0.113.10', (new DnsService(new Application([
            'url' => 'https://panel.fixture.invalid',
            'dns' => ['runtime_mode' => 'simulated', 'web_ipv4' => '10.19.1.9'],
        ])))->defaultWebTarget());
        test_assert_same('127.0.0.1', (new DnsService(new Application([
            'url' => 'http://127.0.0.1:8000',
        ])))->defaultWebTarget());
    },
    'BIND reconciles a missing target to ingress or leaves the prior DNS file untouched' => static function (): void {
        $zoneDir = sys_get_temp_dir() . '/dns-web-target-' . bin2hex(random_bytes(8));
        $basename = $zoneDir . '/owned.fixture.invalid.zone';
        mkdir($zoneDir, 0700);
        try {
            foreach (['' => false, '10.19.1.9' => true] as $address => $shouldPublish) {
                $priorZone = <<<'ZONE'
$TTL 3600
@ IN SOA ns.fixture.invalid. hostmaster.fixture.invalid. (
    1 ; serial
    3600 600 86400 3600 )
@ IN NS ns.fixture.invalid.
ZONE;
                $priorZone .= "\n";
                file_put_contents($basename, $priorZone);
                $app = new Application([
                    'url' => 'https://panel.fixture.invalid',
                    'dns' => ['runtime_mode' => 'bind', 'web_ipv4' => $address, 'bind_zone_dir' => $zoneDir,
                        'bind_reload_command' => 'rndc reload', 'nameservers' => ['ns.fixture.invalid']],
                    'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
                ]);
                $pdo = $app->db()->pdo();
                $now = static fn (): string => '2026-12-09 22:00:00';
                if ($pdo instanceof \Pdo\Sqlite) {
                    $pdo->createFunction('NOW', $now);
                } else {
                    $pdo->sqliteCreateFunction('NOW', $now);
                }
                $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, service_type TEXT, parent_service_id INTEGER);
                    CREATE TABLE domains(id INTEGER PRIMARY KEY, customer_id INTEGER, service_id INTEGER, domain_name TEXT, status TEXT, dns_target TEXT, delegation_checked_at TEXT, delegation_error TEXT);
                    CREATE TABLE dns_zones(id INTEGER PRIMARY KEY, domain_id INTEGER, zone_name TEXT, customer_id INTEGER, service_id INTEGER);
                    CREATE TABLE dns_records(id INTEGER PRIMARY KEY, zone_id INTEGER, type TEXT, host TEXT, value TEXT, ttl INTEGER, priority INTEGER,
                      is_system_managed INTEGER, created_at TEXT, updated_at TEXT);
                    CREATE TABLE service_events(service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
                    CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
                    INSERT INTO services VALUES(12,1,'website_hosting',NULL);
                    INSERT INTO domains(id,customer_id,service_id,domain_name,status,dns_target) VALUES(7,1,12,'owned.fixture.invalid','pending_dns',NULL);
                    INSERT INTO dns_zones VALUES(3,7,'owned.fixture.invalid',1,12)");
                // Inject a local acknowledgement without running rndc.
                $dns = new DnsService($app, new \App\Services\BindAuthoritativeDnsService(
                    $app->config()['dns'], null, static fn (): array => ['exit_code' => 0]
                ));
                if (!$shouldPublish) {
                    test_assert_throws(static fn () => $dns->handleReconciliationSweep([]), RuntimeException::class, 'DNS_WEB_IPV4');
                    test_assert_same($priorZone, file_get_contents($basename));
                    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM dns_records')->fetchColumn());
                    continue;
                }
                $dns->handleReconciliationSweep([]);
                test_assert_same('10.19.1.9', $pdo->query("SELECT value FROM dns_records WHERE type='A'")->fetchColumn());
                test_assert_true(str_contains((string) file_get_contents($basename), 'IN A 10.19.1.9'));
            }
        } finally {
            foreach (glob($zoneDir . '/{*,.*}', GLOB_BRACE | GLOB_NOSORT) ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($zoneDir);
        }
    },
];
