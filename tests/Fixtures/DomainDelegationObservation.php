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
        $records = $resolver($hostname, $type);
        return $records === false ? false : array_map(
            static fn (array $record): array => $record + ['host'=>$hostname,'type'=>'NS','class'=>'IN'],
            $records,
        );
    }
}

namespace {
use App\Application;
use App\Services\DomainService;
use App\Services\NotificationService;

require dirname(__DIR__) . '/bootstrap.php';

function assertDelegationOrdering(Application $first, Application $second, Closure $clock): void
{
    $job = ['payload'=>['service_id'=>10,'domain_id'=>21]];
    $worker = new DomainService($first);
    $newWorker = new DomainService($second);
    $pdo = $first->db()->pdo();
    $native = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $match = [['host'=>'customer.example.invalid','target'=>'ns1.example.invalid'],
        ['host'=>'customer.example.invalid','target'=>'ns2.example.invalid']];
    foreach ([[$match,[],false],[[],$match,false],[$match,[],true]] as [$stale,$newer,$unavailable]) {
        $pdo->exec("UPDATE domains SET status='pending_dns',delegation_error=NULL,delegation_checked_at=NULL;
            UPDATE dns_zones SET status='pending'; DELETE FROM service_events; DELETE FROM audit_logs;");
        if ($native) { $pdo->exec("DELETE FROM jobs WHERE type='notification.deliver'; DELETE FROM notifications;"); }
        $calls = 0;
        $GLOBALS['fixtureNameservers'] = static function () use ($newWorker,$pdo,$job,$stale,$newer,$unavailable,&$calls): array|false {
            test_assert_same(false, $pdo->inTransaction(), 'The resolver must not run while holding domain state locks.');
            if (++$calls === 1) {
                if ($unavailable) {
                    test_assert_throws(fn()=>$newWorker->handleDelegationCheck($job),RuntimeException::class,'no delegation result');
                } else {
                    $newWorker->handleDelegationCheck($job);
                }
                return $stale;
            }
            return $unavailable ? false : $newer;
        };
        $worker->handleDelegationCheck($job);
        test_assert_same(2, $calls);
        $state = $pdo->query('SELECT status,delegation_error,delegation_checked_at FROM domains')->fetch(PDO::FETCH_ASSOC);
        test_assert_same($newer === [] ? 'pending_dns' : 'dns_ready',$state['status']);
        test_assert_same($newer === [] ? 'pending' : 'active',$pdo->query('SELECT status FROM dns_zones')->fetchColumn());
        test_assert_same($unavailable ? 0 : 1,(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        test_assert_same($unavailable ? 0 : 1,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('domain.delegation_verified','domain.delegation_pending')")->fetchColumn());
        if ($native) {
            test_assert_same($newer === [] ? 0 : 1,(int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE event_type='domain.delegation_verified'")->fetchColumn());
        }
        test_assert_same($unavailable ? null : $clock(),$state['delegation_checked_at']);
        test_assert_same(!$unavailable && $newer === [],is_string($state['delegation_error']));
    }
}

$cases = [
    'observation' => static function (): void {
        $app = new class (['dns'=>['nameservers'=>['ns1.example.invalid','ns2.example.invalid']],
            'db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]) extends Application {
            public function notifications(): NotificationService
            {
                return new class extends NotificationService {
                    public function __construct() {}
                    public function notifyService(int $serviceId, string $type, string $title, string $message, array $payload = [], string $channel = 'email'): int
                    {
                        test_assert_same(10, $serviceId);
                        test_assert_same('domain.delegation_verified', $type);
                        test_assert_same('Expected nameservers found', $title);
                        test_assert_same(['domain_id' => 21], $payload);
                        test_assert_true(str_contains($message, 'returned the expected nameservers'));
                        test_assert_true(str_contains($message, 'does not confirm your registrar settings, every nameserver, or public HTTPS'));
                        return 1;
                    }
                };
            }
        };
        $pdo = $app->db()->pdo();
        $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-12-06 21:00:00', 0);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER);
            CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT,status TEXT,
            delegation_checked_at TEXT,delegation_error TEXT,updated_at TEXT,delegation_observation_token TEXT DEFAULT NULL);
            CREATE TABLE dns_zones(domain_id INTEGER,service_id INTEGER,customer_id INTEGER,zone_name TEXT,status TEXT,updated_at TEXT);
            CREATE TABLE service_events(service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
            CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
            INSERT INTO services VALUES(10,1),(11,2);
            INSERT INTO domains(id,service_id,customer_id,domain_name,status,delegation_checked_at,delegation_error,updated_at)
            VALUES(21,10,1,'customer.example.invalid','ssl_active','2026-12-06 12:00:00',NULL,'2026-12-06 12:00:00');
            INSERT INTO dns_zones VALUES(21,10,1,'customer.example.invalid','active','2026-12-06 12:00:00'),
                (21,11,2,'customer.example.invalid','pending','2026-12-06 12:00:00'),
                (21,10,1,'stale.example.invalid','pending','2026-12-06 12:00:00');");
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
        // Alias and unrelated records are not evidence for this domain.
        $answer = [
            ['host'=>'another.example.invalid','target'=>'ns1.example.invalid'],
            ['type'=>'CNAME','target'=>'ns2.example.invalid'],
        ];
        $domains->handleDelegationCheck($job);
        test_assert_same('ssl_active', $read()['status']);
        test_assert_true(str_contains($read()['delegation_error'],'none detected'));
        test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='dns_ready'")->fetchColumn());
        $pdo->exec('DELETE FROM service_events; DELETE FROM audit_logs;');
        $answer = [];
        $domains->handleDelegationCheck($job);
        test_assert_same('ssl_active', $read()['status']);
        test_assert_true(str_contains($read()['delegation_error'],'none detected'));
        test_assert_same('delegation_pending',$pdo->query('SELECT event_type FROM service_events')->fetchColumn());
        // An old nameserver can still answer even if all requested servers were also added.
        $answer = [['target'=>'NS1.example.invalid.'],['target'=>'ns2.example.invalid'],['target'=>'old.example.invalid']];
        $pdo->exec("UPDATE domains SET status='pending_dns'; UPDATE dns_zones SET status='pending' WHERE customer_id=1;");
        $domains->handleDelegationCheck($job);
        test_assert_same('pending_dns', $read()['status']);
        test_assert_true(str_contains($read()['delegation_error'], 'old.example.invalid'));
        test_assert_same('pending', $pdo->query("SELECT status FROM dns_zones WHERE customer_id=1 AND zone_name='customer.example.invalid'")->fetchColumn());
        test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='dns_ready'")->fetchColumn());
        $pdo->exec("UPDATE domains SET status='ssl_active'");
        $domains->handleDelegationCheck($job);
        test_assert_same('ssl_active', $read()['status'], 'A saved failed check does not dismantle an existing certificate.');
        test_assert_true(str_contains($read()['delegation_error'], 'old.example.invalid'));

        $answer = [['target'=>'NS1.example.invalid.'],['target'=>'ns2.example.invalid']];
        $domains->handleDelegationCheck($job);
        test_assert_same('ssl_active', $read()['status']);
        test_assert_same(null, $read()['delegation_error']);
        $answer = [
            ['host'=>'CUSTOMER.EXAMPLE.INVALID.','target'=>'ns1.example.invalid'],
            ['target'=>'ns2.example.invalid'],
            ['host'=>'other.example.invalid','target'=>'uninvolved.example.invalid'],
            ['type'=>'CNAME','target'=>'secondary-name.example.invalid'],
        ];
        $pdo->exec("UPDATE domains SET status='pending_dns'");
        $domains->handleDelegationCheck($job);
        test_assert_same('dns_ready', $read()['status']);
        $event = $pdo->query("SELECT message FROM service_events WHERE event_type='dns_ready'")->fetchColumn();
        test_assert_true(is_string($event) && str_contains($event, 'DNS lookup returned the expected nameservers'));
        test_assert_true(str_contains((string) $event, 'does not confirm your registrar settings, every nameserver, or public HTTPS'));
        test_assert_same('pending', $pdo->query('SELECT status FROM dns_zones WHERE customer_id=2')->fetchColumn());
        test_assert_same('pending', $pdo->query("SELECT status FROM dns_zones WHERE zone_name='stale.example.invalid'")->fetchColumn());

        $pdo->exec("DELETE FROM service_events; DELETE FROM audit_logs; UPDATE domains SET status='pending_dns';
            UPDATE dns_zones SET status='pending' WHERE customer_id=1;");
        $before = $read();
        $GLOBALS['fixtureNameservers'] = static function (string $name) use ($pdo, $answer): array {
            test_assert_same('customer.example.invalid', $name);
            test_assert_same(false, $pdo->inTransaction(), 'Do not hold a transaction during DNS lookup.');
            $pdo->exec("UPDATE domains SET domain_name='replacement.example.invalid'");
            return $answer;
        };
        $domains->handleDelegationCheck($job);
        test_assert_same($before, $read());
        test_assert_same('pending', $pdo->query('SELECT status FROM dns_zones WHERE customer_id=1 ORDER BY zone_name')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());

        $GLOBALS['fixtureNameservers'] = static function (string $name) use ($pdo): array {
            test_assert_same('replacement.example.invalid', $name);
            $pdo->exec('UPDATE domains SET service_id=11, customer_id=2');
            return [];
        };
        $domains->handleDelegationCheck($job);
        test_assert_same($before, $read());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());

        $pdo->exec('UPDATE domains SET service_id=10');
        $GLOBALS['fixtureNameservers'] = static fn (): never => throw new LogicException('Foreign domain was queried.');
        test_assert_throws(static fn () => $domains->handleDelegationCheck($job), RuntimeException::class, 'Domain not found');

        $pdo->exec("UPDATE domains SET customer_id=1;
            UPDATE dns_zones SET zone_name='replacement.example.invalid' WHERE customer_id=1 AND zone_name='customer.example.invalid';
            CREATE TRIGGER refuse_delegation_audit BEFORE INSERT ON audit_logs
            BEGIN SELECT RAISE(ABORT, 'fixture audit failure'); END;");
        $GLOBALS['fixtureNameservers'] = static fn (): array => $answer;
        test_assert_throws(static fn () => $domains->handleDelegationCheck($job), PDOException::class, 'fixture audit failure');
        test_assert_same($before, $read());
        test_assert_same('pending', $pdo->query('SELECT status FROM dns_zones WHERE customer_id=1 ORDER BY zone_name')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        $GLOBALS['fixtureNameservers'] = static fn (): array => [];
        test_assert_throws(static fn () => $domains->handleDelegationCheck($job), PDOException::class, 'fixture audit failure');
        test_assert_same($before, $read());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        $pdo->exec('DROP TRIGGER refuse_delegation_audit');
        $domains->handleDelegationCheck($job);
        test_assert_same('delegation_pending', $pdo->query('SELECT event_type FROM service_events')->fetchColumn());
    },
    'reversed-completion' => static function (): void {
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
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER);
            CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT,status TEXT,
            delegation_checked_at TEXT,delegation_error TEXT,updated_at TEXT,delegation_observation_token TEXT DEFAULT NULL);
            CREATE TABLE dns_zones(domain_id INTEGER,service_id INTEGER,customer_id INTEGER,zone_name TEXT,status TEXT,updated_at TEXT);
            CREATE TABLE service_events(service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
            CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
            INSERT INTO services VALUES(10,1);
            INSERT INTO domains(id,service_id,customer_id,domain_name,status) VALUES(21,10,1,'customer.example.invalid','pending_dns');
            INSERT INTO dns_zones VALUES(21,10,1,'customer.example.invalid','pending',NULL);");
        assertDelegationOrdering($app,$app,static fn(): string=>'2026-12-06 21:00:00');
    },
    'reversed-completion-maria' => static function (): void {
        $dsn=getenv('MIGRATION_TEST_DSN');
        if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn)
            || !str_starts_with($dsn,'mysql:') || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
            throw new RuntimeException('Explicit disposable MariaDB fixture configuration is required.');
        }
        $user=(string)getenv('MIGRATION_TEST_USER'); $pass=(string)getenv('MIGRATION_TEST_PASSWORD');
        $opts=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
        $server=new PDO($dsn,$user,$pass,$opts);
        $database='sitecritter_delegation_test_'.bin2hex(random_bytes(8));
        $server->exec('CREATE DATABASE `'.$database.'`');
        try {
            $config=['url'=>'https://fixture.invalid','dns'=>['nameservers'=>['ns1.example.invalid','ns2.example.invalid']],
                'db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>$user,'pass'=>$pass,'options'=>$opts],
                'notifications'=>['email_transport'=>'log']];
            $one=new Application($config); $two=new Application($config);
            $pdo=$one->db()->pdo();
            foreach (glob(dirname(__DIR__,2).'/migrations/*.sql') ?: [] as $migration) {
                $bytes=file_get_contents($migration);
                test_assert_true(is_string($bytes));
                $pdo->exec($bytes);
            }
            $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES (1,'Synthetic','one@example.invalid',NOW(),NOW());
                INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES (1,'Synthetic hosting','website_hosting',NOW(),NOW());
                INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES (1,1,'Synthetic plan',10,'USD',NOW(),NOW());
                INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
                VALUES (10,1,1,'Synthetic site','website_hosting','active','current',NOW(),NOW());
                INSERT INTO domains(id,service_id,customer_id,domain_name,status,created_at,updated_at)
                VALUES(21,10,1,'customer.example.invalid','pending_dns',NOW(),NOW());
                INSERT INTO dns_zones(domain_id,service_id,customer_id,zone_name,status,created_at,updated_at)
                VALUES(21,10,1,'customer.example.invalid','pending',NOW(),NOW());");
            // A fixed DB clock makes both observations have the same saved timestamp.
            $pdo->exec('SET timestamp=1796590800');
            $two->db()->pdo()->exec('SET timestamp=1796590800');
            test_assert_true($pdo->query('SELECT CONNECTION_ID()')->fetchColumn() !== $two->db()->pdo()->query('SELECT CONNECTION_ID()')->fetchColumn());
            assertDelegationOrdering($one,$two,static fn(): string=>(string)$pdo->query('SELECT NOW()')->fetchColumn());
        } finally {
            $server->exec('DROP DATABASE `'.$database.'`');
        }
    },
    'missing-config' => static function (): void {
        $app = new Application(['db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
        $pdo = $app->db()->pdo();
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER);
            CREATE TABLE domains(id INTEGER,service_id INTEGER,customer_id INTEGER,domain_name TEXT);
            INSERT INTO services VALUES(10,1);
            INSERT INTO domains VALUES(21,10,1,'customer.example.invalid');");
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
