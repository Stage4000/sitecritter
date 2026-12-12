<?php

declare(strict_types=1);

use App\Application;
use App\Services\BindAuthoritativeDnsService;
use App\Services\DnsService;

final class CommittedDnsPublicationFixture extends BindAuthoritativeDnsService
{
    /** @var list<array{zone:string, records:array<mixed>}> */
    public array $published = [];
    public bool $confirm = true;

    public function __construct(private readonly bool $enabled, private readonly PDO $authority) {}
    public function isEnabled(): bool { return $this->enabled; }

    /** @param array<mixed> $records
     * @return array<mixed>
     */
    public function syncCurrentZone(string $zoneName, callable $readRecords): ?array
    {
        $records = $readRecords();
        if ($records === null) { return null; }
        test_assert_same(false, $this->authority->inTransaction(), 'The provider must not see uncommitted DNS records.');
        $this->published[] = ['zone'=>$zoneName,'records'=>$records];
        return ['enabled'=>true,'zone_file'=>'synthetic-zone','reload_command'=>'synthetic-reload',
            'publication_confirmed'=>$this->confirm];
    }
}

/** @return array{PDO, DnsService, CommittedDnsPublicationFixture} */
function committed_dns_publication(bool $enabled = true): array
{
    $app = new Application([
        'db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
        'mail'=>['host'=>'mail.fixture.invalid','ip'=>'203.0.113.14','dkim_public_key'=>'fixture-key'],
    ]);
    $pdo = $app->db()->pdo();
    $now = static fn (): string => '2026-12-09 21:00:00';
    if ($pdo instanceof \Pdo\Sqlite) { $pdo->createFunction('NOW',$now); }
    else { $pdo->sqliteCreateFunction('NOW',$now); }
    $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,parent_service_id INTEGER);
        CREATE TABLE domains(id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,domain_name TEXT,status TEXT,dns_target TEXT,
            delegation_checked_at TEXT,delegation_error TEXT);
        CREATE TABLE dns_zones(id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,domain_id INTEGER UNIQUE,zone_name TEXT,status TEXT,created_at TEXT,updated_at TEXT);
        CREATE TABLE dns_records(id INTEGER PRIMARY KEY,zone_id INTEGER,type TEXT,host TEXT,value TEXT,ttl INTEGER,priority INTEGER,
            is_system_managed INTEGER,created_at TEXT,updated_at TEXT);
        CREATE TABLE jobs(id INTEGER PRIMARY KEY,type TEXT,status TEXT,payload_json TEXT,attempts INTEGER,max_attempts INTEGER,available_at TEXT,created_at TEXT,updated_at TEXT);
        CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
        CREATE TABLE service_events(service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
        INSERT INTO services VALUES (12,1,'website_hosting',NULL),(22,2,'website_hosting',NULL);
        INSERT INTO domains VALUES(7,1,12,'owned.fixture.invalid','pending_dns','203.0.113.12',NULL,NULL)");
    $provider = new CommittedDnsPublicationFixture($enabled,$pdo);
    return [$pdo,new DnsService($app,$provider),$provider];
}

return [
    'DNS staging never invokes the provider or retains an authoritative job after rollback' => static function (): void {
        [$pdo,$dns,$provider] = committed_dns_publication();
        $pdo->beginTransaction();
        try {
            $dns->provisionZoneForDomain(1,12,7,'owned.fixture.invalid','203.0.113.12');
            test_assert_same([], $provider->published);
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='dns.sync_zone'")->fetchColumn());
        } finally {
            $pdo->rollBack();
        }
        foreach (['dns_zones','dns_records','jobs','audit_logs','service_events'] as $table) {
            test_assert_same(0,(int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        }
        test_assert_same([], $provider->published);
    },
    'An initial website and inbox update share one committed zone job and publish both record sets' => static function (): void {
        [$pdo,$dns,$provider] = committed_dns_publication();
        $pdo->beginTransaction();
        $zone = $dns->provisionZoneForDomain(1,12,7,'owned.fixture.invalid','203.0.113.12');
        test_assert_same($zone,$dns->provisionMailRecordsForDomain(1,12,7,'owned.fixture.invalid'));
        test_assert_same([], $provider->published);
        $json = $pdo->query("SELECT payload_json FROM jobs WHERE type='dns.sync_zone'")->fetchAll(PDO::FETCH_COLUMN);
        test_assert_count(1,$json);
        $job = ['payload'=>json_decode($json[0],true,8,JSON_THROW_ON_ERROR)];
        test_assert_throws(static fn () => $dns->handleZonePublication($job),RuntimeException::class,'requires committed');
        $pdo->commit();
        $dns->handleZonePublication($job);
        test_assert_count(1,$provider->published);
        test_assert_same('owned.fixture.invalid',$provider->published[0]['zone']);
        test_assert_count(8,$provider->published[0]['records']);
        test_assert_same('dns_authoritative_synced',$pdo->query('SELECT event_type FROM service_events')->fetchColumn());
        test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='dns.authoritative_synced'")->fetchColumn());
    },
    'A reload without ack remains distinct from confirmed publication inside the exact worker route' => static function (): void {
        [$pdo,$dns,$provider]=committed_dns_publication();
        $pdo->beginTransaction();
        $zone=$dns->provisionZoneForDomain(1,12,7,'owned.fixture.invalid','203.0.113.12');
        $pdo->commit();
        $job=['payload'=>['zone_id'=>$zone,'service_id'=>12,'domain_id'=>7,'domain_name'=>'owned.fixture.invalid']];
        $provider->confirm=false;
        $dns->handleZonePublication($job);
        test_assert_same(['dns_authoritative_unconfirmed'],$pdo->query('SELECT event_type FROM service_events')->fetchAll(PDO::FETCH_COLUMN));
        test_assert_same(['dns.authoritative_unconfirmed'],$pdo->query('SELECT action FROM audit_logs WHERE entity_type="domain"')->fetchAll(PDO::FETCH_COLUMN));
        test_assert_same('pending_dns',$pdo->query('SELECT status FROM domains WHERE id=7')->fetchColumn());
        test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE type<>'dns.sync_zone'")->fetchColumn());
        $provider->confirm=true;
        $dns->handleZonePublication($job);
        test_assert_same(['dns_authoritative_unconfirmed','dns_authoritative_synced'],
            $pdo->query('SELECT event_type FROM service_events ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN));
        test_assert_same(['dns.authoritative_unconfirmed','dns.authoritative_synced'],
            $pdo->query('SELECT action FROM audit_logs WHERE entity_type="domain" ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN));
    },
    'Authoritative publication renders the saved TTL of each committed DNS record' => static function (): void {
        [$pdo,$dns,$provider] = committed_dns_publication();
        $pdo->beginTransaction();
        $dns->provisionZoneForDomain(1,12,7,'owned.fixture.invalid','203.0.113.12');
        $dns->provisionMailRecordsForDomain(1,12,7,'owned.fixture.invalid');
        $pdo->exec("UPDATE dns_records SET ttl=120 WHERE type='A'");
        $pdo->exec("UPDATE dns_records SET ttl=540 WHERE type='MX'");
        $payload = json_decode((string)$pdo->query("SELECT payload_json FROM jobs WHERE type='dns.sync_zone'")->fetchColumn(),
            true,8,JSON_THROW_ON_ERROR);
        $pdo->commit();
        $dns->handleZonePublication(['payload'=>$payload]);
        $zone = (new App\Services\BindZoneRenderer())->render('owned.fixture.invalid',$provider->published[0]['records'],
            ['ns1.fixture.invalid','ns2.fixture.invalid'],3600,99);
        test_assert_true(str_contains($zone,'@ 120 IN A 203.0.113.12'));
        test_assert_true(str_contains($zone,'@ 540 IN MX 10 mail.fixture.invalid.'));
        test_assert_true(!str_contains($zone,'@ 3600 IN A '));
        test_assert_true(!str_contains($zone,'@ 3600 IN MX '));
    },
    'A queued publication does not reuse a zone after its owning site changes' => static function (): void {
        [$pdo,$dns,$provider] = committed_dns_publication();
        $pdo->beginTransaction();
        $zone = $dns->provisionZoneForDomain(1,12,7,'owned.fixture.invalid','203.0.113.12');
        $pdo->commit();
        $pdo->exec('UPDATE domains SET service_id=22,customer_id=2 WHERE id=7');
        $dns->handleZonePublication(['payload'=>['zone_id'=>$zone,'service_id'=>12,'domain_id'=>7,'domain_name'=>'owned.fixture.invalid']]);
        $dns->handleReconciliationSweep([]);
        test_assert_same([], $provider->published);
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    },
    'Simulated DNS stages records without an external publication job' => static function (): void {
        [$pdo,$dns,$provider] = committed_dns_publication(false);
        $pdo->beginTransaction();
        $dns->provisionZoneForDomain(1,12,7,'owned.fixture.invalid','203.0.113.12');
        $pdo->commit();
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM dns_records')->fetchColumn());
        test_assert_same([], $provider->published);
    },
];
