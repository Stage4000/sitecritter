<?php

declare(strict_types=1);

use App\Application;
use App\Services\AcmeDnsCertificateService;
use App\Services\SslService;

require_once dirname(__DIR__) . '/Support/AcmeCertificateFixture.php';

/** @return array{PDO,SslService,AcmeCertificateFixture} */
function initial_ssl_worker_fixture(callable $provider, bool $material = true): array
{
    $app = new Application([
        'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
        'ssl' => ['provider' => 'acme_dns01', 'wildcard_enabled' => false],
    ]);
    $pdo = $app->db()->pdo();
    $now = static fn (): string => '2026-12-07 02:00:00';
    if ($pdo instanceof \Pdo\Sqlite) { $pdo->createFunction('NOW', $now); }
    else { $pdo->sqliteCreateFunction('NOW', $now); }
    $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT,parent_hold_service_id INTEGER,suspension_reason TEXT);
        CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT,status TEXT,updated_at TEXT,delegation_error TEXT);
        CREATE TABLE certificates(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,common_name TEXT,status TEXT,
            provider TEXT,issued_at TEXT,expires_at TEXT,last_error TEXT,updated_at TEXT);
        CREATE TABLE service_events(service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
        CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
        INSERT INTO services VALUES(1,11,'website_hosting','active',NULL,NULL),(2,22,'website_hosting','active',NULL,NULL);
        INSERT INTO domains VALUES(3,1,11,'one.example.invalid','dns_ready',NULL,NULL),(4,2,22,'two.example.invalid','dns_ready',NULL,NULL);
        INSERT INTO certificates(id,service_id,domain_id,common_name,status) VALUES
            (5,1,3,'one.example.invalid','pending'),(6,2,4,'two.example.invalid','pending')");
    $fixture = new AcmeCertificateFixture('one.example.invalid');
    if ($material) { $fixture->write(AcmeCertificateFixture::pem(6, 'one.example.invalid')); }
    $fakeAcme = new AcmeDnsCertificateService(
        ['acme_email' => 'acme@example.invalid', 'dns_credentials_file' => '/unused-synthetic.ini'],
        static function (string $command) use ($pdo, $provider, $fixture): array {
            test_assert_same(false, $pdo->inTransaction(), 'Provider invocation cannot hold a database transaction.');
            test_assert_true(str_contains($command, 'one.example.invalid'));
            test_assert_true(!str_contains($command, 'two.example.invalid'));
            $provider($pdo);
            return $fixture->certbotResult();
        },
        $fixture->directory
    );
    return [$pdo, new SslService($app, $fakeAcme), $fixture];
}

/** @return array{payload:array{service_id:int,domain_id:int,certificate_id:int}} */
function initial_ssl_worker_job(): array
{
    return ['payload' => ['service_id' => 1, 'domain_id' => 3, 'certificate_id' => 5]];
}

return [
    'A completed certificate job replays without contacting the provider or duplicating events' => static function (): void {
        $calls = 0;
        [$pdo, $ssl, $material] = initial_ssl_worker_fixture(static function () use (&$calls): void { ++$calls; });
        $ssl->handle(initial_ssl_worker_job());
        $ssl->handle(initial_ssl_worker_job());
        test_assert_same(1, $calls);
        test_assert_same('active', $pdo->query('SELECT status FROM certificates WHERE id=5')->fetchColumn());
        $pem = file_get_contents($material->fullchain);
        test_assert_true(is_string($pem));
        $validity = openssl_x509_parse($pem);
        test_assert_same(gmdate('Y-m-d H:i:s', $validity['validTo_time_t']),
            $pdo->query('SELECT expires_at FROM certificates WHERE id=5')->fetchColumn());
        test_assert_same('ssl_active', $pdo->query('SELECT status FROM domains WHERE id=3')->fetchColumn());
        test_assert_same('pending', $pdo->query('SELECT status FROM certificates WHERE id=6')->fetchColumn());
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='ssl_issued'")->fetchColumn());
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.issued'")->fetchColumn());
    },
    'Wrong or outdated job identity, DNS or service state never reaches the issuer' => static function (): void {
        $calls = 0;
        [$pdo, $ssl] = initial_ssl_worker_fixture(static function () use (&$calls): void { ++$calls; });
        foreach ([[], ['payload' => 'malformed'], ['payload' => ['certificate_id' => 5]],
            ['payload' => ['service_id' => 1, 'domain_id' => 3, 'certificate_id' => 6]],
            ['payload' => ['service_id' => 2, 'domain_id' => 3, 'certificate_id' => 5]],
            ['payload' => ['service_id' => 1, 'domain_id' => 4, 'certificate_id' => 5]],
        ] as $job) {
            test_assert_throws(static fn () => $ssl->handle($job), RuntimeException::class);
        }
        foreach ([
            ["UPDATE domains SET domain_name='moved.example.invalid' WHERE id=3", "UPDATE domains SET domain_name='one.example.invalid' WHERE id=3"],
            ["UPDATE domains SET customer_id=22 WHERE id=3", "UPDATE domains SET customer_id=11 WHERE id=3"],
            ["UPDATE certificates SET status='failed' WHERE id=5", "UPDATE certificates SET status='pending' WHERE id=5"],
            ["UPDATE domains SET status='pending_dns' WHERE id=3", "UPDATE domains SET status='dns_ready' WHERE id=3"],
            ["UPDATE services SET status='suspended' WHERE id=1", "UPDATE services SET status='active' WHERE id=1"],
        ] as [$change, $reset]) {
            $pdo->exec($change);
            test_assert_throws(static fn () => $ssl->handle(initial_ssl_worker_job()), RuntimeException::class);
            $pdo->exec($reset);
        }
        test_assert_same(0, $calls);
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    },
    'A queued request does not contact the issuer after a subsequent failed DNS check' => static function (): void {
        $calls = 0;
        [$pdo, $ssl] = initial_ssl_worker_fixture(static function () use (&$calls): void { ++$calls; });
        $pdo->exec("UPDATE domains SET delegation_error='synthetic nameserver mismatch' WHERE id=3");
        test_assert_throws(static fn () => $ssl->handle(initial_ssl_worker_job()), App\Services\SslInitialDelegationHeld::class);
        test_assert_same(0, $calls);
        test_assert_same('pending', $pdo->query('SELECT status FROM certificates WHERE id=5')->fetchColumn());
        test_assert_same(0, (int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        $pdo->exec("UPDATE domains SET delegation_error=NULL WHERE id=3");
        $ssl->handle(initial_ssl_worker_job());
        test_assert_same(1, $calls);
        test_assert_same('active', $pdo->query('SELECT status FROM certificates WHERE id=5')->fetchColumn());
        $pdo->exec("UPDATE domains SET delegation_error='another synthetic mismatch' WHERE id=3");
        $ssl->handle(initial_ssl_worker_job());
        test_assert_same(1, $calls);
    },
    'A domain changed during issuance cannot publish stale certificate evidence' => static function (): void {
        [$pdo, $ssl] = initial_ssl_worker_fixture(static function (PDO $pdo): void {
            $pdo->exec("UPDATE domains SET service_id=2,customer_id=22,domain_name='moved.example.invalid' WHERE id=3");
        });
        test_assert_throws(static fn () => $ssl->handle(initial_ssl_worker_job()), RuntimeException::class);
        test_assert_same('pending', $pdo->query('SELECT status FROM certificates WHERE id=5')->fetchColumn());
        test_assert_same('dns_ready', $pdo->query('SELECT status FROM domains WHERE id=3')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    },
    'Renewal cannot publish stale certificate evidence after the domain moves or the site is held' => static function (): void {
        foreach ([
            "UPDATE domains SET service_id=2, customer_id=22, domain_name='moved.example.invalid' WHERE id=3",
            "UPDATE services SET parent_hold_service_id=2 WHERE id=1",
            "UPDATE services SET suspension_reason='fixture hold' WHERE id=1",
            "UPDATE domains SET status='pending_dns' WHERE id=3",
        ] as $change) {
            [$pdo, $ssl] = initial_ssl_worker_fixture(static function (PDO $pdo) use ($change): void { $pdo->exec($change); });
            $pdo->exec("UPDATE certificates SET status='active',provider='acme-dns01-certbot',
                issued_at='2026-12-01 00:00:00',expires_at='2026-12-14 00:00:00' WHERE id=5");
            $saved = $pdo->query('SELECT * FROM certificates WHERE id=5')->fetch(PDO::FETCH_ASSOC);
            test_assert_throws(static fn () => $ssl->handleRenewCertificate(initial_ssl_worker_job()), RuntimeException::class, 'changed during renewal');
            test_assert_same($saved, $pdo->query('SELECT * FROM certificates WHERE id=5')->fetch(PDO::FETCH_ASSOC));
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            $audit = $pdo->query('SELECT action,entity_id,context_json FROM audit_logs')->fetchAll(PDO::FETCH_ASSOC);
            test_assert_same(1, count($audit));
            test_assert_same('ssl.renewal_publication_rejected', $audit[0]['action']);
            test_assert_same(5, (int) $audit[0]['entity_id']);
            test_assert_same(['service_id'=>1,'domain_id'=>3,'reason'=>'renewal_target_changed','served_state'=>'unverified'],
                json_decode($audit[0]['context_json'], true, 512, JSON_THROW_ON_ERROR));
        }
    },
    'An earlier renewal cannot overwrite a newer expiry or attach a false failure to that result' => static function (): void {
        [$pdo,$ssl] = initial_ssl_worker_fixture(static function (PDO $pdo): void {
            $pdo->exec("UPDATE certificates SET issued_at='2026-12-08 12:00:00',expires_at='2027-02-10 12:00:00',last_error=NULL WHERE id=5");
        });
        $pdo->exec("UPDATE certificates SET status='active',provider='acme-dns01-certbot',
            issued_at='2026-12-01 00:00:00',expires_at='2026-12-14 00:00:00' WHERE id=5");
        test_assert_throws(static fn () => $ssl->handleRenewCertificate(initial_ssl_worker_job()), RuntimeException::class, 'changed during renewal');
        test_assert_same('2027-02-10 12:00:00', $pdo->query('SELECT expires_at FROM certificates WHERE id=5')->fetchColumn());
        test_assert_same(null, $pdo->query('SELECT last_error FROM certificates WHERE id=5')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.renewal_publication_rejected'")->fetchColumn());
    },
    'A renewal publication error records failure without changing the original expiry' => static function (): void {
        [$pdo, $ssl] = initial_ssl_worker_fixture(static function (PDO $pdo): void {
            $pdo->exec("CREATE TRIGGER fail_renewal_domain BEFORE UPDATE ON domains WHEN NEW.id=3
                       BEGIN SELECT RAISE(ABORT,'synthetic publication failure'); END");
        });
        $pdo->exec("UPDATE certificates SET status='active',provider='acme-dns01-certbot',
            issued_at='2026-12-01 00:00:00',expires_at='2026-12-14 00:00:00' WHERE id=5");
        test_assert_throws(static fn () => $ssl->handleRenewCertificate(initial_ssl_worker_job()), PDOException::class, 'synthetic publication failure');
        test_assert_same('active', $pdo->query('SELECT status FROM certificates WHERE id=5')->fetchColumn());
        test_assert_same('2026-12-14 00:00:00', $pdo->query('SELECT expires_at FROM certificates WHERE id=5')->fetchColumn());
        test_assert_true(str_contains((string) $pdo->query('SELECT last_error FROM certificates WHERE id=5')->fetchColumn(), 'synthetic publication failure'));
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
    },
    'Missing validity never activates an initial request or replaces the saved renewal expiry' => static function (): void {
        [$pdo, $ssl] = initial_ssl_worker_fixture(static function (): void {}, false);
        test_assert_throws(static fn () => $ssl->handle(initial_ssl_worker_job()), RuntimeException::class, 'validity');
        test_assert_same('pending', $pdo->query('SELECT status FROM certificates WHERE id=5')->fetchColumn());
        test_assert_same('dns_ready', $pdo->query('SELECT status FROM domains WHERE id=3')->fetchColumn());
        test_assert_same(null, $pdo->query('SELECT expires_at FROM certificates WHERE id=5')->fetchColumn());
        $pdo->exec("UPDATE certificates SET status='active', provider='acme-dns01-certbot',
            issued_at='2026-12-01 00:00:00', expires_at='2026-12-14 00:00:00' WHERE id=5");
        $pdo->exec("UPDATE domains SET status='ssl_active' WHERE id=3");
        $saved = $pdo->query('SELECT * FROM certificates WHERE id=5')->fetch(PDO::FETCH_ASSOC);
        test_assert_throws(static fn () => $ssl->handleRenewCertificate(initial_ssl_worker_job()), RuntimeException::class, 'validity');
        test_assert_same($saved, $pdo->query('SELECT * FROM certificates WHERE id=5')->fetch(PDO::FETCH_ASSOC));
        test_assert_same('ssl_active', $pdo->query('SELECT status FROM domains WHERE id=3')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        $audit = $pdo->query('SELECT action,context_json FROM audit_logs')->fetch(PDO::FETCH_ASSOC);
        test_assert_same('ssl.renewal_material_failed', $audit['action']);
        test_assert_same(['service_id'=>1,'domain_id'=>3,'reason'=>'renewal_material_unavailable'], json_decode($audit['context_json'], true));
    },
    'Renewal issuer failure records a safe audit entry without changing validity or notifying the customer' => static function (): void {
        [$pdo, $ssl] = initial_ssl_worker_fixture(static function (): never {
            throw new RuntimeException('PRIVATE_ISSUER_DIAGNOSTIC');
        });
        $pdo->exec("UPDATE certificates SET status='active',provider='acme-dns01-certbot',
            issued_at='2025-12-01 00:00:00',expires_at='2025-12-14 00:00:00' WHERE id=5");
        $saved = $pdo->query('SELECT * FROM certificates WHERE id=5')->fetch(PDO::FETCH_ASSOC);
        test_assert_throws(static fn () => $ssl->handleRenewCertificate(initial_ssl_worker_job()), RuntimeException::class, 'PRIVATE_ISSUER_DIAGNOSTIC');
        test_assert_same($saved, $pdo->query('SELECT * FROM certificates WHERE id=5')->fetch(PDO::FETCH_ASSOC));
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        $audit = $pdo->query('SELECT action,entity_id,context_json FROM audit_logs')->fetch(PDO::FETCH_ASSOC);
        test_assert_same('ssl.renewal_material_failed', $audit['action']);
        test_assert_same(5, (int) $audit['entity_id']);
        test_assert_same(['service_id'=>1,'domain_id'=>3,'reason'=>'renewal_material_unavailable'],json_decode($audit['context_json'],true));
    },
    'A late issuer failure is not logged against a replacement or held website certificate' => static function (): void {
        foreach (["UPDATE certificates SET issued_at='2026-12-09 00:00:00',expires_at='2027-02-01 00:00:00' WHERE id=5",
                  "UPDATE services SET parent_hold_service_id=2 WHERE id=1"] as $change) {
            [$pdo, $ssl] = initial_ssl_worker_fixture(static function (PDO $pdo) use ($change): never {
                $pdo->exec($change);
                throw new RuntimeException('late issuer error');
            });
            $pdo->exec("UPDATE certificates SET status='active',provider='acme-dns01-certbot',
                issued_at='2025-12-01 00:00:00',expires_at='2025-12-14 00:00:00' WHERE id=5");
            test_assert_throws(static fn () => $ssl->handleRenewCertificate(initial_ssl_worker_job()), RuntimeException::class, 'late issuer error');
            test_assert_same(null,$pdo->query('SELECT last_error FROM certificates WHERE id=5')->fetchColumn());
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        }
    },
    'Queued renewals recheck ownership, DNS, provider and holds before contacting the issuer' => static function (): void {
        $calls = 0;
        [$pdo, $ssl] = initial_ssl_worker_fixture(static function () use (&$calls): void { ++$calls; });
        $pdo->exec("UPDATE certificates SET status='active',provider='acme-dns01-certbot' WHERE id=5");
        $job = initial_ssl_worker_job();
        foreach ([
            ["UPDATE services SET parent_hold_service_id=2 WHERE id=1", "UPDATE services SET parent_hold_service_id=NULL WHERE id=1"],
            ["UPDATE services SET status='suspended' WHERE id=1", "UPDATE services SET status='active' WHERE id=1"],
            ["UPDATE services SET suspension_reason='fixture hold' WHERE id=1", "UPDATE services SET suspension_reason=NULL WHERE id=1"],
            ["UPDATE domains SET status='pending_dns' WHERE id=3", "UPDATE domains SET status='dns_ready' WHERE id=3"],
            ["UPDATE domains SET customer_id=22 WHERE id=3", "UPDATE domains SET customer_id=11 WHERE id=3"],
            ["UPDATE certificates SET provider='internal-simulated' WHERE id=5", "UPDATE certificates SET provider='acme-dns01-certbot' WHERE id=5"],
        ] as [$change, $reset]) {
            $pdo->exec($change);
            test_assert_throws(static fn () => $ssl->handleRenewCertificate($job), RuntimeException::class, 'no longer eligible');
            test_assert_throws(static fn () => $ssl->handleRenewCertificate(['payload' => ['certificate_id' => 5]]), RuntimeException::class, 'no longer eligible');
            $pdo->exec($reset);
        }
        foreach ([['certificate_id' => 5, 'service_id' => 1], ['certificate_id' => 5, 'service_id' => 2, 'domain_id' => 3],
            ['certificate_id' => 5, 'service_id' => 1, 'domain_id' => 4], ['certificate_id' => '5extra']] as $payload) {
            test_assert_throws(static fn () => $ssl->handleRenewCertificate(['payload' => $payload]), RuntimeException::class);
        }
        test_assert_same(0, $calls);
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events")->fetchColumn());
        $ssl->handleRenewCertificate($job);
        test_assert_same(1, $calls);
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='ssl_renewed'")->fetchColumn());
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.renewed'")->fetchColumn());
    },
    'Stale targets and validity versions cannot block a current renewal, but valid jobs still prevent duplicates' => static function (): void {
        [$pdo, $ssl] = initial_ssl_worker_fixture(static function (): void {
            throw new RuntimeException('A sweep must not contact the certificate issuer.');
        });
        $pdo->exec("CREATE TABLE jobs(id INTEGER PRIMARY KEY, type TEXT, status TEXT, payload_json TEXT,
            attempts INT, max_attempts INT, available_at TEXT, created_at TEXT, updated_at TEXT);
            UPDATE certificates SET status='active',provider='acme-dns01-certbot',
                issued_at='2025-01-01 00:00:00',expires_at='2025-02-01 00:00:00' WHERE id=5");
        $seed = $pdo->prepare("INSERT INTO jobs(type, status, payload_json) VALUES ('ssl.renew_certificate', ?, ?)");
        foreach ([
            ['running', '{"certificate_id":5,"service_id":2,"domain_id":4}'],
            ['queued', '{"certificate_id":5,"service_id":1,"domain_id":4}'],
            ['queued', '{"certificate_id":5,"service_id":null}'],
            ['running', '{"certificate_id":5,"domain_id":3}'],
            ['queued', '{"certificate_id":"05","service_id":1,"domain_id":3}'],
            ['running', json_encode(['certificate_id'=>5,'service_id'=>1,'domain_id'=>3,
                'saved_validity'=>hash('sha256',json_encode(['2024-10-01 00:00:00','2024-11-01 00:00:00'],JSON_THROW_ON_ERROR))],JSON_THROW_ON_ERROR)],
            ['queued', '{"certificate_id":5,"service_id":1,"domain_id":3,"saved_validity":null}'],
            ['running', '{"certificate_id":5,"saved_validity":"invalid-without-target"}'],
        ] as $row) { $seed->execute($row); }
        $previous = $pdo->query('SELECT id,status,payload_json FROM jobs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $ssl->handleRenewalSweep([]);
        $ssl->handleRenewalSweep([]);
        test_assert_same($previous,$pdo->query('SELECT id,status,payload_json FROM jobs WHERE id<9 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        test_assert_same(9, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        $new = $pdo->query('SELECT payload_json FROM jobs ORDER BY id DESC LIMIT 1')->fetchColumn();
        test_assert_same(['certificate_id' => 5, 'service_id' => 1, 'domain_id' => 3,
            'saved_validity'=>hash('sha256', json_encode(['2025-01-01 00:00:00','2025-02-01 00:00:00'], JSON_THROW_ON_ERROR))],
            json_decode($new, true, 32, JSON_THROW_ON_ERROR));
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='ssl_renewal_queued'")->fetchColumn());
        $pdo->exec("UPDATE jobs SET status='completed' WHERE id=9");
        $seed->execute(['running', '{"certificate_id":"5"}']);
        $ssl->handleRenewalSweep([]);
        test_assert_same(10, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.renewal_queued'")->fetchColumn());
    },
    'A versioned renewal replays without using the issuer after a new validity record is saved' => static function (): void {
        $calls = 0;
        [$pdo,$ssl] = initial_ssl_worker_fixture(static function () use (&$calls): void { ++$calls; });
        $pdo->exec("UPDATE certificates SET status='active',provider='acme-dns01-certbot',
            issued_at='2026-12-01 00:00:00',expires_at='2026-12-14 00:00:00' WHERE id=5");
        $job = initial_ssl_worker_job();
        $job['payload']['saved_validity'] = hash('sha256', json_encode(['2026-12-01 00:00:00','2026-12-14 00:00:00'], JSON_THROW_ON_ERROR));
        test_assert_throws(static fn() => $ssl->handleRenewCertificate(['payload'=>array_replace($job['payload'], ['saved_validity'=>'broken'])]),
            RuntimeException::class, 'invalid saved certificate version');
        $ssl->handleRenewCertificate($job);
        test_assert_same(1, $calls);
        $current = $pdo->query('SELECT * FROM certificates WHERE id=5')->fetch(PDO::FETCH_ASSOC);
        $ssl->handleRenewCertificate($job);
        test_assert_same(1, $calls);
        test_assert_same($current, $pdo->query('SELECT * FROM certificates WHERE id=5')->fetch(PDO::FETCH_ASSOC));
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='ssl_renewed'")->fetchColumn());
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.renewed'")->fetchColumn());
    },
    'Transient provider errors leave an unchanged pending target eligible for retry' => static function (): void {
        $calls = 0;
        [$pdo, $ssl] = initial_ssl_worker_fixture(static function () use (&$calls): void {
            if (++$calls === 1) {
                throw new RuntimeException('Synthetic provider timeout');
            }
        });
        test_assert_throws(static fn () => $ssl->handle(initial_ssl_worker_job()), RuntimeException::class);
        test_assert_same('pending', $pdo->query('SELECT status FROM certificates WHERE id=5')->fetchColumn());
        $ssl->handle(initial_ssl_worker_job());
        test_assert_same(2, $calls);
        test_assert_same('active', $pdo->query('SELECT status FROM certificates WHERE id=5')->fetchColumn());
    },
];
