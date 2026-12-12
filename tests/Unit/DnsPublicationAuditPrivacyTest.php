<?php

declare(strict_types=1);

use App\Services\BindAuthoritativeDnsService;
use App\Services\DnsService;
use Tests\Support\SiteConnectionFixture;

require_once dirname(__DIR__) . '/Support/SiteConnectionFixture.php';

return [
    'Authoritative DNS audit omits operator command output and paths from new and old receipts' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $fixture->actor = 4;
            $pdo = $fixture->pdo;
            $pdo->exec("CREATE TABLE platform_owner(singleton INTEGER,user_id INTEGER);
                INSERT INTO platform_owner VALUES (1,4);
                CREATE TABLE dns_zones(id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,domain_id INTEGER UNIQUE,
                    zone_name TEXT,status TEXT,created_at TEXT,updated_at TEXT);
                CREATE TABLE dns_records(id INTEGER PRIMARY KEY,zone_id INTEGER,type TEXT,host TEXT,value TEXT,ttl INTEGER,
                    priority INTEGER,is_system_managed INTEGER,created_at TEXT,updated_at TEXT);
                CREATE TABLE service_events(id INTEGER PRIMARY KEY,service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);");
            $provider = new class extends BindAuthoritativeDnsService {
                public function isEnabled(): bool { return true; }
                public function syncCurrentZone(string $zoneName, callable $readRecords): ?array
                {
                    $records = $readRecords();
                    if ($records === null) { return null; }
                    test_assert_same('example.com',$zoneName);
                    test_assert_true(count($records)>0);
                    return ['enabled'=>true,'zone'=>$zoneName,'zone_file'=>'PRIVATE_SYNTHETIC_PATH',
                        'reload_command'=>'PRIVATE_SYNTHETIC_COMMAND','command_stdout'=>'PRIVATE_SYNTHETIC_STDOUT'];
                }
            };
            (new DnsService($fixture->app,$provider))->provisionZoneForDomain(1,10,30,'example.com','192.0.2.10');
            $new = $pdo->query("SELECT context_json FROM audit_logs WHERE action='dns.authoritative_unconfirmed'")->fetchColumn();
            test_assert_same(['service_id'=>10,'zone'=>'example.com'],json_decode((string) $new,true,16,JSON_THROW_ON_ERROR));
            $old = json_encode(['service_id'=>'11','zone'=>'example.org','zone_file'=>'PRIVATE_LEGACY_PATH',
                'reload_command'=>'PRIVATE_LEGACY_COMMAND'],JSON_THROW_ON_ERROR);
            $put = $pdo->prepare("INSERT INTO audit_logs (action,entity_type,entity_id,context_json) VALUES (?,'domain',30,?)");
            $put->execute(['dns.authoritative_synced',$old]);
            $put->execute(['dns.authoritative_unconfirmed',$old]);
            $put->execute(['dns.authoritative_synced','{"service_id":[],"zone":"not a domain PRIVATE_VALUE"}']);
            $put->execute(['dns.ready','{"service_id":10}']);
            $before = $fixture->rows('audit_logs');
            $pdo->exec('PRAGMA query_only=ON');
            [$status,$headers,$html] = $fixture->dispatch('GET','/admin/audit');
            test_assert_same(200,$status);
            test_assert_true(str_contains($html,'example.org'));
            test_assert_true(str_contains($html,'example.com'));
            test_assert_true(str_contains($html,'dns.ready'));
            test_assert_true(!str_contains($html,'PRIVATE_'));
            $entries = $fixture->app->audit()->recent();
            test_assert_same('{}',$entries[1]['context_json']);
            test_assert_same(['service_id'=>11,'zone'=>'example.org'],json_decode($entries[2]['context_json'],true,16,JSON_THROW_ON_ERROR));
            test_assert_same(['service_id'=>11,'zone'=>'example.org'],json_decode($entries[3]['context_json'],true,16,JSON_THROW_ON_ERROR));
            test_assert_same($before,$fixture->rows('audit_logs'));
        } finally {
            $fixture->close();
        }
    },
];
