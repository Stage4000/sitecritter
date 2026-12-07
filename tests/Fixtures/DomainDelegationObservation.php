<?php

declare(strict_types=1);

namespace App\Services {
    // Scoped to this test process. Never call the network.
    function dns_get_record(string $hostname, int $type): array|false
    {
        $resolver = $GLOBALS['fixtureNameservers'] ?? null;
        if (!$resolver instanceof \Closure) {
            throw new \LogicException('No synthetic nameserver response configured.');
        }
        return $resolver($hostname, $type);
    }
}

namespace {
use App\Application;
use App\Services\DomainService;
use App\Services\NotificationService;

require dirname(__DIR__) . '/bootstrap.php';

$cases = [
    'observation' => static function (): void {
        $app = new class (['dns'=>['nameservers'=>['ns1.example.invalid','ns2.example.invalid']],
            'db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]) extends Application {
            public function notifications(): NotificationService
            {
                return new class extends NotificationService {
                    public function __construct() {}
                    public function notifyService(int $serviceId, string $type, string $title, string $message, array $payload = [], string $channel = 'email'): int { return 1; }
                };
            }
        };
        $pdo = $app->db()->pdo();
        $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-12-06 21:00:00', 0);
        $pdo->exec("CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,domain_name TEXT,status TEXT,
            delegation_checked_at TEXT,delegation_error TEXT,updated_at TEXT);
            CREATE TABLE dns_zones(domain_id INTEGER,status TEXT,updated_at TEXT);
            CREATE TABLE service_events(service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
            CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
            INSERT INTO domains VALUES(21,10,'customer.example.invalid','ssl_active','2026-12-06 12:00:00',NULL,'2026-12-06 12:00:00');
            INSERT INTO dns_zones VALUES(21,'active','2026-12-06 12:00:00');");
        $read = static fn (): array => $pdo->query('SELECT status,delegation_checked_at,delegation_error,updated_at FROM domains')->fetch(PDO::FETCH_ASSOC);
        $initial = $read();
        $job = ['payload'=>['service_id'=>10,'domain_id'=>21]];
        $answer = false;
        $GLOBALS['fixtureNameservers'] = static function (string $name, int $type) use (&$answer): array|false {
            test_assert_same('customer.example.invalid', $name);
            test_assert_same(DNS_NS, $type);
            return $answer;
        };
        $domains = new DomainService($app);
        test_assert_throws(static fn () => $domains->handleDelegationCheck($job), RuntimeException::class, 'no delegation result');
        test_assert_same($initial, $read());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        $answer = [];
        $domains->handleDelegationCheck($job);
        test_assert_same('ssl_active', $read()['status']);
        test_assert_true(str_contains($read()['delegation_error'],'none detected'));
        test_assert_same('delegation_pending',$pdo->query('SELECT event_type FROM service_events')->fetchColumn());
        $answer = [['target'=>'NS1.example.invalid.'],['target'=>'ns2.example.invalid']];
        $domains->handleDelegationCheck($job);
        test_assert_same('ssl_active', $read()['status']);
        test_assert_same(null, $read()['delegation_error']);
        $pdo->exec("UPDATE domains SET status='pending_dns'");
        $domains->handleDelegationCheck($job);
        test_assert_same('dns_ready', $read()['status']);
    },
    'missing-config' => static function (): void {
        $app = new Application(['db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
        $pdo = $app->db()->pdo();
        $pdo->exec("CREATE TABLE domains(id INTEGER,service_id INTEGER,domain_name TEXT);
            INSERT INTO domains VALUES(21,10,'customer.example.invalid');");
        $calls = 0;
        $GLOBALS['fixtureNameservers'] = static function () use (&$calls): array { $calls++; return []; };
        $domains = new DomainService($app);
        test_assert_throws(static fn () => $domains->handleDelegationCheck(['payload'=>['service_id'=>10,'domain_id'=>21]]),
            RuntimeException::class, 'expected nameservers');
        test_assert_same(0,$calls);
    },
];

    $selected = $argv[1] ?? '';
    if (!isset($cases[$selected])) {
        exit(64);
    }
    $cases[$selected]();
    echo "Delegation check fixture passed.\n";
}
