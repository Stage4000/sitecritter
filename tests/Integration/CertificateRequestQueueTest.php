<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/AcmeCertificateFixture.php';

use App\Application;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$makeApp = static fn (string $fixtureDsn): Application => new Application(['db' => [
    'dsn' => $fixtureDsn, 'user' => $user, 'pass' => $password, 'options' => $options,
]]);

if (in_array($argv[1] ?? '', ['--worker','--renewal-worker'], true)) {
    $database = (string) ($argv[2] ?? '');
    test_assert_true(preg_match('/^sitecritter_certificate_test_[a-f0-9]{16}$/D', $database) === 1);
    $app = $makeApp($dsn . ';dbname=' . $database);
    $app->db()->pdo()->exec('SET SESSION innodb_lock_wait_timeout=10');
    echo "READY\n";
    fflush(STDOUT);
    if ($argv[1] === '--renewal-worker') {
        $app->ssl()->handleRenewalSweep([]);
        echo "DONE\n";
    } else {
        echo $app->ssl()->queueCertificateRequest(1, 1, null) . "\n";
    }
    exit(0);
}

$server = new PDO($dsn, $user, $password, $options);
$database = 'sitecritter_certificate_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE ' . $database);
$workers = [];
$locker = null;
try {
    $fixtureDsn = $dsn . ';dbname=' . $database;
    $app = $makeApp($fixtureDsn);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
        (1,'Synthetic one','first@example.invalid',NOW(),NOW()),(2,'Synthetic two','second@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES(1,1,'Synthetic plan',5,'USD',NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
        (1,1,1,'First site','website_hosting','active','paid',NOW(),NOW()),
        (2,2,1,'Second site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO domains(id,customer_id,service_id,domain_name,status,created_at,updated_at) VALUES
        (1,1,1,'first.example.invalid','dns_ready',NOW(),NOW()),(2,2,2,'second.example.invalid','dns_ready',NOW(),NOW()),
        (3,1,1,'unready.example.invalid','pending_dns',NOW(),NOW()),(4,2,1,'mismatch.example.invalid','dns_ready',NOW(),NOW());
        INSERT INTO jobs(type,status,payload_json,attempts,max_attempts,available_at,created_at,updated_at)
        VALUES('ssl.request','queued','{}',0,5,NOW(),NOW(),NOW())");
    $locker = new PDO($fixtureDsn, $user, $password, $options);
    $locker->beginTransaction();
    $locker->query('SELECT id FROM services WHERE id=1 FOR UPDATE')->fetchColumn();
    for ($i = 0; $i < 4; ++$i) {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', $database], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        test_assert_true(is_resource($process));
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 12);
        stream_set_timeout($pipes[2], 12);
        $workers[] = [$process, $pipes];
        test_assert_same("READY\n", fgets($pipes[1]));
    }
    $independent = $app->ssl()->queueCertificateRequest(2, 2, null);
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM certificates WHERE domain_id=1')->fetchColumn());
    $locker->commit();
    $ids = [];
    foreach ($workers as [$process, $pipes]) {
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        test_assert_true(is_string($output) && preg_match('/^[1-9][0-9]*\n$/D', $output) === 1, (string) $error);
        $ids[] = (int) $output;
        fclose($pipes[1]);
        fclose($pipes[2]);
        test_assert_same(0, proc_close($process));
    }
    $workers = [];
    test_assert_count(1, array_unique($ids));
    test_assert_true($ids[0] !== $independent);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM certificates WHERE domain_id=1')->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=1 AND event_type='ssl_requested'")->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.requested' AND entity_id=(SELECT id FROM certificates WHERE domain_id=1)")->fetchColumn());
    echo "[PASS] Four concurrent requests share one exact certificate and job without blocking another tenant.\n";

    $pdo->exec("UPDATE jobs SET status='running' WHERE id=" . $ids[0]);
    test_assert_same($ids[0], $app->ssl()->queueCertificateRequest(1, 1, null));
    $pdo->exec("UPDATE jobs SET status='completed' WHERE id=" . $ids[0]);
    test_assert_throws(static fn () => $app->ssl()->queueCertificateRequest(1, 1, null), RuntimeException::class, 'already exists');
    $pdo->exec("UPDATE certificates SET status='active' WHERE domain_id=1");
    test_assert_throws(static fn () => $app->ssl()->queueCertificateRequest(1, 1, null), RuntimeException::class, 'already exists');
    test_assert_throws(static fn () => $app->ssl()->queueCertificateRequest(1, 2, null), RuntimeException::class, 'Domain not found');
    test_assert_throws(static fn () => $app->ssl()->queueCertificateRequest(1, 3, null), RuntimeException::class, 'DNS-ready');
    test_assert_throws(static fn () => $app->ssl()->queueCertificateRequest(1, 4, null), RuntimeException::class, 'Domain not found');
    echo "[PASS] Running job reuses; completed orphan, active certificate, foreign and DNS-unready targets do not duplicate.\n";

    $pdo->exec("UPDATE domains SET status='dns_ready',delegation_error='Synthetic stale nameservers' WHERE id=3");
    test_assert_throws(static fn () => $app->ssl()->queueCertificateRequest(1, 3, null), RuntimeException::class, 'DNS-ready');
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM certificates WHERE domain_id=3')->fetchColumn());
    test_assert_same(2, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='ssl_requested'")->fetchColumn());
    $pdo->exec("UPDATE domains SET delegation_error=NULL WHERE id=3");
    echo "[PASS] A failed saved delegation check blocks fresh issuance until a successful check clears it.\n";

    $pdo->exec("UPDATE domains SET status='dns_ready' WHERE id=3;
        CREATE TRIGGER reject_ssl_queue BEFORE INSERT ON jobs
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture queue unavailable'");
    test_assert_throws(static fn () => $app->ssl()->queueCertificateRequest(1, 3, null), PDOException::class);
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM certificates WHERE domain_id=3')->fetchColumn());
    test_assert_same(2, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='ssl_requested'")->fetchColumn());
    test_assert_same(2, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.requested'")->fetchColumn());
    $pdo->exec('DROP TRIGGER reject_ssl_queue');
    test_assert_true($app->ssl()->queueCertificateRequest(1, 3, null) > 0);
    echo "[PASS] Queue write failure rolls back certificate, service event and audit; retry works.\n";

    $pdo->exec("UPDATE jobs SET available_at=DATE_ADD(NOW(),INTERVAL 1 DAY) WHERE status='queued';
        INSERT INTO domains(id,customer_id,service_id,domain_name,status,created_at,updated_at) VALUES
        (5,1,1,'held.example.invalid','dns_ready',NOW(),NOW()),(6,1,1,'uncertain.example.invalid','dns_ready',NOW(),NOW()),
        (7,1,1,'duplicated.example.invalid','dns_ready',NOW(),NOW())");
    $queue = $app->queue();
    $take = static function (int $jobId) use ($queue): array {
        $job = $queue->claimNext('disposable-initial-ssl-worker');
        test_assert_same($jobId, (int)($job['id'] ?? 0));
        return $job;
    };
    $hold = static function (array $job) use ($app): App\Services\SslInitialDelegationHeld {
        try {
            $app->ssl()->handle($job);
        } catch (App\Services\SslInitialDelegationHeld $held) {
            return $held;
        }
        throw new RuntimeException('Expected the pending request to stop before simulated issuance.');
    };
    $lookupCertificate = $pdo->prepare('SELECT id,status,issued_at,expires_at,last_error FROM certificates WHERE domain_id=? ORDER BY id DESC LIMIT 1');
    $certificateFor = static function (int $domain) use ($lookupCertificate): array {
        $lookupCertificate->execute([$domain]);
        $record = $lookupCertificate->fetch(PDO::FETCH_ASSOC);
        test_assert_true(is_array($record));
        return $record;
    };
    $jobStatus = $pdo->prepare('SELECT status FROM jobs WHERE id=?');
    $setMaxAttempts = $pdo->prepare('UPDATE jobs SET max_attempts=2 WHERE id=?');
    $makeEligible = $pdo->prepare('UPDATE jobs SET available_at=NOW() WHERE id=?');
    $recordMismatch = $pdo->prepare("UPDATE domains SET delegation_error='SYNTHETIC_PRIVATE_DNS_DETAILS' WHERE id=?");
    $clearMismatch = $pdo->prepare('UPDATE domains SET delegation_error=NULL WHERE id=?');

    $heldJob = $app->ssl()->queueCertificateRequest(1, 5, null);
    $setMaxAttempts->execute([$heldJob]);
    $recordMismatch->execute([5]);
    $job = $take($heldJob);
    $error = $hold($job);
    test_assert_true($queue->fail($heldJob, $error, true, $job['attempt_id']));
    test_assert_same('pending', $certificateFor(5)['status']);
    $makeEligible->execute([$heldJob]);
    $job = $take($heldJob);
    $error = $hold($job);
    $pdo->exec("CREATE TRIGGER reject_terminal_certificate_failure BEFORE UPDATE ON certificates FOR EACH ROW
        BEGIN IF NEW.domain_id=5 AND NEW.status='failed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture receipt unavailable'; END IF; END");
    test_assert_throws(fn () => $queue->fail($heldJob, $error, true, $job['attempt_id']), PDOException::class, 'Fixture receipt unavailable');
    $jobStatus->execute([$heldJob]);
    test_assert_same('running', $jobStatus->fetchColumn());
    test_assert_same('pending', $certificateFor(5)['status']);
    $pdo->exec('DROP TRIGGER reject_terminal_certificate_failure');
    test_assert_true($queue->fail($heldJob, $error, true, $job['attempt_id']));
    test_assert_same(false, $queue->fail($heldJob, $error, true, $job['attempt_id']));
    $failed = $certificateFor(5);
    test_assert_same('failed', $failed['status']);
    test_assert_same(null, $failed['expires_at']);
    test_assert_same(App\Services\SslInitialDelegationHeld::DESCRIPTION, $failed['last_error']);
    $clearMismatch->execute([5]);
    $newJob = $app->ssl()->queueCertificateRequest(1, 5, null);
    test_assert_true($newJob > $heldJob && (int)$certificateFor(5)['id'] !== (int)$failed['id']);
    $pdo->exec('UPDATE jobs SET available_at=DATE_ADD(NOW(),INTERVAL 1 DAY) WHERE id=' . $newJob);
    echo "[PASS] Fully preflight-only failures release the request atomically after exhaustion; DNS recheck allows a new request.\n";

    $uncertainJob = $app->ssl()->queueCertificateRequest(1, 6, null);
    $setMaxAttempts->execute([$uncertainJob]);
    $job = $take($uncertainJob);
    test_assert_true($queue->fail($uncertainJob, new RuntimeException('Unknown historical provider outcome'), true, $job['attempt_id']));
    $recordMismatch->execute([6]);
    $makeEligible->execute([$uncertainJob]);
    $job = $take($uncertainJob);
    test_assert_true($queue->fail($uncertainJob, $hold($job), true, $job['attempt_id']));
    test_assert_same('pending', $certificateFor(6)['status']);
    $clearMismatch->execute([6]);
    test_assert_throws(fn () => $app->ssl()->queueCertificateRequest(1, 6, null), RuntimeException::class, 'already exists');
    echo "[PASS] An earlier uncertain attempt is never released or replayed solely because the last attempt stopped at DNS.\n";


    $duplicateJob = $app->ssl()->queueCertificateRequest(1, 7, null);
    $legacyPayload = json_encode(['certificate_id'=>(string)$certificateFor(7)['id'],'service_id'=>'1','domain_id'=>'7'], JSON_THROW_ON_ERROR);
    $pdo->prepare("INSERT INTO jobs(type,status,payload_json,attempts,max_attempts,available_at,created_at,updated_at)
        VALUES('ssl.request','failed',?,1,1,NOW(),NOW(),NOW())")->execute([$legacyPayload]);
    $recordMismatch->execute([7]);
    $job = $take($duplicateJob);
    test_assert_true($queue->fail($duplicateJob, $hold($job), false, $job['attempt_id']));
    test_assert_same('pending', $certificateFor(7)['status']);
    echo "[PASS] A historical second job tied to the same certificate, including a string ID, blocks release.\n";

    $pdo->exec("UPDATE certificates SET status='active',issued_at=DATE_SUB(NOW(),INTERVAL 88 DAY),
        expires_at=DATE_ADD(NOW(),INTERVAL 2 DAY) WHERE domain_id IN (1,2,3);
        UPDATE domains SET status='pending_dns' WHERE id=3;
        UPDATE services SET status='suspended' WHERE id=2;
        INSERT INTO certificates (service_id,domain_id,common_name,status,provider,issued_at,expires_at,created_at,updated_at)
          VALUES (1,4,'mismatch.example.invalid','active','internal-simulated',DATE_SUB(NOW(),INTERVAL 88 DAY),
            DATE_ADD(NOW(),INTERVAL 2 DAY),NOW(),NOW())");
    $certificateId = (int) $pdo->query('SELECT id FROM certificates WHERE domain_id=1')->fetchColumn();
    $wrongTarget = json_encode(['certificate_id' => $certificateId, 'service_id' => 2, 'domain_id' => 2], JSON_THROW_ON_ERROR);
    $stale = $pdo->prepare("INSERT INTO jobs(type,status,payload_json,attempts,max_attempts,available_at,created_at,updated_at)
        VALUES('ssl.renew_certificate','queued',?,0,5,NOW(),NOW(),NOW())");
    $stale->execute([$wrongTarget]);
    $staleJob = (int) $pdo->lastInsertId();
    $staleVersion = json_encode(['certificate_id'=>$certificateId,'service_id'=>1,'domain_id'=>1,
        'saved_validity'=>hash('sha256',json_encode(['2024-10-01 00:00:00','2024-11-01 00:00:00'],JSON_THROW_ON_ERROR))],JSON_THROW_ON_ERROR);
    $stale->execute([$staleVersion]);
    $staleVersionJob = (int) $pdo->lastInsertId();
    $currentRenewals = " FROM jobs WHERE type='ssl.renew_certificate' AND id NOT IN (" . $staleJob . ',' . $staleVersionJob . ')';
    $locker->beginTransaction();
    $locker->query('SELECT id FROM services WHERE id=1 FOR UPDATE')->fetchColumn();
    for ($i = 0; $i < 4; ++$i) {
        $process = proc_open([PHP_BINARY, __FILE__, '--renewal-worker', $database], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        test_assert_true(is_resource($process));
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 12);stream_set_timeout($pipes[2], 12);
        $workers[] = [$process,$pipes];
        test_assert_same("READY\n", fgets($pipes[1]));
    }
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*)' . $currentRenewals)->fetchColumn());
    $locker->commit();
    foreach ($workers as [$process,$pipes]) {
        $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);
        test_assert_same("DONE\n",$output,(string)$error);
        fclose($pipes[1]);fclose($pipes[2]);test_assert_same(0,proc_close($process));
    }
    $workers=[];
    $counts=static fn():array=>[
        (int)$pdo->query('SELECT COUNT(*)' . $currentRenewals)->fetchColumn(),
        (int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='ssl_renewal_queued'")->fetchColumn(),
        (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.renewal_queued'")->fetchColumn(),
    ];
    test_assert_same([1,1,1],$counts());
    $renewal=$pdo->query('SELECT payload_json' . $currentRenewals)->fetchColumn();
    $renewalTarget = json_decode($renewal, true);
    $renewalValidity = $pdo->query("SELECT issued_at, expires_at FROM certificates WHERE domain_id=1")->fetch(PDO::FETCH_NUM);
    test_assert_same(['certificate_id' => (int) $pdo->query("SELECT id FROM certificates WHERE domain_id=1")->fetchColumn(),
        'service_id' => 1, 'domain_id' => 1,
        'saved_validity'=>hash('sha256', json_encode($renewalValidity, JSON_THROW_ON_ERROR))], $renewalTarget);
    $pdo->exec("UPDATE services SET parent_hold_service_id=2 WHERE id=1");
    test_assert_throws(static fn () => $app->ssl()->handleRenewCertificate(['payload' => $renewalTarget]), RuntimeException::class, 'no longer eligible');
    test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='ssl_renewed'")->fetchColumn());
    $pdo->exec("UPDATE services SET parent_hold_service_id=NULL WHERE id=1");
    $locker->exec("UPDATE services SET suspension_reason='independent fixture hold' WHERE id=1");
    test_assert_throws(static fn () => $app->ssl()->handleRenewCertificate(['payload' => $renewalTarget]), RuntimeException::class, 'no longer eligible');
    $queuedState = $pdo->prepare("UPDATE jobs SET status=? WHERE type='ssl.renew_certificate'
        AND JSON_EXTRACT(payload_json,'$.domain_id')=1 AND id<>" . $staleVersionJob);
    $queuedState->execute(['completed']);
    $app->ssl()->handleRenewalSweep([]);
    test_assert_same([1,1,1],$counts());
    $locker->exec("UPDATE services SET suspension_reason=NULL WHERE id=1");
    $queuedState->execute(['queued']);
    $app->ssl()->handleRenewalSweep([]);
    test_assert_same([1,1,1],$counts());
    $savedStale = $pdo->query('SELECT status,payload_json FROM jobs WHERE id=' . $staleJob)->fetch();
    test_assert_same(['status' => 'queued', 'payload_json' => $wrongTarget], $savedStale);
    $savedVersion = $pdo->query('SELECT status,payload_json FROM jobs WHERE id=' . $staleVersionJob)->fetch();
    test_assert_same(['status'=>'queued','payload_json'=>$staleVersion],$savedVersion);
    echo "[PASS] Four concurrent sweeps enqueue one current-validity renewal; stale target and validity receipts are unchanged.\n";

    $pdo->exec("UPDATE services SET status='active' WHERE id=2;
        CREATE TRIGGER reject_renewal_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN
          IF NEW.action='ssl.renewal_queued' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture renewal audit unavailable';
          END IF;
        END");
    test_assert_throws(static fn()=>$app->ssl()->handleRenewalSweep([]),PDOException::class);
    test_assert_same([1,1,1],$counts());
    $pdo->exec("DROP TRIGGER reject_renewal_audit");
    $app->ssl()->handleRenewalSweep([]);
    test_assert_same([2,2,2],$counts());
    echo "[PASS] Audit failure rolls back the new job and event, and the next sweep can queue it normally.\n";

    // Read the real staff queue after a service becomes runtime ready, with unrelated job records present.
    $pdo->exec("UPDATE services SET status='runtime_ready' WHERE id=1;
        UPDATE certificates SET provider='acme-dns01-certbot' WHERE domain_id=1");
    $certificate = (int) $pdo->query("SELECT id FROM certificates WHERE domain_id=1")->fetchColumn();
    $insertJob = $pdo->prepare("INSERT INTO jobs(type,status,payload_json,attempts,max_attempts,available_at,created_at,updated_at)
        VALUES('ssl.renew_certificate',?,?,0,5,NOW(),NOW(),NOW())");
    $insertAttempt = $pdo->prepare("INSERT INTO job_attempts(job_id,attempt_number,status,payload_json,started_at,finished_at)
        VALUES(?,1,?,'{}',NOW(),NOW())");
    $insertJob->execute(['failed', json_encode(['certificate_id' => $certificate], JSON_THROW_ON_ERROR)]);
    $failedJob = (int) $pdo->lastInsertId();
    $insertAttempt->execute([$failedJob, 'failed']);
    $insertJob->execute(['queued', json_encode(['certificate_id' => (string) $certificate, 'service_id' => '1', 'domain_id' => 1], JSON_THROW_ON_ERROR)]);
    $correctJob = (int) $pdo->lastInsertId();
    foreach ([
        ['certificate_id' => $certificate, 'service_id' => 2, 'domain_id' => 2],
        ['certificate_id' => $certificate, 'service_id' => 1, 'domain_id' => 2],
        ['certificate_id' => $certificate, 'service_id' => null],
        ['certificate_id' => $certificate, 'domain_id' => 1],
        ['certificate_id' => true, 'service_id' => 1, 'domain_id' => 1],
    ] as $otherTarget) {
        $insertJob->execute(['running', json_encode($otherTarget, JSON_THROW_ON_ERROR)]);
        $insertAttempt->execute([(int) $pdo->lastInsertId(), 'completed']);
    }
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        $listing = App\Services\CertificateExpiryQueue::listing($pdo, $now, 1, 'renewal-failed');
        test_assert_same(1, $listing['total']);
        test_assert_same([$certificate], array_column($listing['records'], 'id'));
        test_assert_same([$failedJob], array_column($listing['records'], 'renewalJobId'));
        test_assert_same([$correctJob], array_column($listing['records'], 'pendingRenewalJobId'));
        $exact = App\Services\CertificateExpiryQueue::listing($pdo, $now, 99, 'all', $certificate);
        test_assert_same([1,1,1], [$exact['total'],$exact['page'],$exact['lastPage']]);
        test_assert_same($listing['records'], $exact['records']);
        test_assert_same([], App\Services\CertificateExpiryQueue::listing($pdo, $now, 1, 'all', PHP_INT_MAX)['records']);
    } finally {
        $pdo->rollBack();
    }
    echo "[PASS] Read-only MariaDB certificate review includes runtime-ready hosting and attributes only exact or legacy renewal jobs.\n";
    $savedDates = $pdo->query('SELECT issued_at,expires_at FROM certificates WHERE id='.$certificate)->fetch(PDO::FETCH_NUM);
    test_assert_true(is_array($savedDates));
    $savedVersion = hash('sha256',json_encode($savedDates,JSON_THROW_ON_ERROR));
    $savedTarget = ['certificate_id'=>$certificate,'service_id'=>1,'domain_id'=>1];
    $insertJob->execute(['failed',json_encode($savedTarget+['saved_validity'=>$savedVersion],JSON_THROW_ON_ERROR)]);
    $validFailed = (int)$pdo->lastInsertId();
    $insertAttempt->execute([$validFailed,'failed']);
    $insertJob->execute(['queued',json_encode($savedTarget+['saved_validity'=>$savedVersion],JSON_THROW_ON_ERROR)]);
    $validPending = (int)$pdo->lastInsertId();
    $oldVersion = hash('sha256',json_encode(['2024-10-01 00:00:00','2024-11-01 00:00:00'],JSON_THROW_ON_ERROR));
    $insertJob->execute(['completed',json_encode($savedTarget+['saved_validity'=>$oldVersion],JSON_THROW_ON_ERROR)]);
    $insertAttempt->execute([(int)$pdo->lastInsertId(),'completed']);
    $insertJob->execute(['running',json_encode($savedTarget+['saved_validity'=>$oldVersion],JSON_THROW_ON_ERROR)]);
    $insertJob->execute(['running',json_encode($savedTarget+['saved_validity'=>null],JSON_THROW_ON_ERROR)]);
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        $matched = App\Services\CertificateExpiryQueue::listing($pdo,$now,1,'renewal-failed');
        test_assert_same(1,$matched['total']);
        test_assert_same([$validFailed],array_column($matched['records'],'renewalJobId'));
        test_assert_same([$validPending],array_column($matched['records'],'pendingRenewalJobId'));
        test_assert_true(!str_contains(json_encode($matched,JSON_THROW_ON_ERROR),$savedVersion));
    } finally {
        $pdo->rollBack();
    }
    echo "[PASS] Native MariaDB matches the PHP worker certificate fingerprint and excludes stale and explicit-null versions.\n";

    $pdo->exec('UPDATE certificates SET issued_at=NULL,expires_at=NULL WHERE id='.$certificate);
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        $incomplete = App\Services\CertificateExpiryQueue::listing($pdo, $now, 1, 'incomplete-dates');
        $found = array_values(array_filter($incomplete['records'], static fn (array $record): bool => $record['id'] === $certificate));
        test_assert_count(1,$found);
        test_assert_same([null,false,$failedJob,$correctJob],[$found[0]['expiresAt'],$found[0]['expired'],
            $found[0]['renewalJobId'],$found[0]['pendingRenewalJobId']]);
        test_assert_true(!in_array($certificate,array_column(App\Services\CertificateExpiryQueue::listing($pdo,$now,1)['records'],'id'),true));
        test_assert_same([], App\Services\CertificateExpiryQueue::listing($pdo,$now,1,'all',$certificate)['records']);
        $exact = App\Services\CertificateExpiryQueue::listing($pdo,$now,1,'incomplete-dates',$certificate);
        test_assert_same([1,1,1],[$exact['total'],$exact['page'],$exact['lastPage']]);
        test_assert_same($found,$exact['records']);
    } finally {
        $pdo->rollBack();
    }
    echo "[PASS] Read-only MariaDB certificate review exposes incomplete dates without inventing expiry or dropping job attribution.\n";
    $pdo->exec("UPDATE services SET suspension_reason=' PRIVATE MARIADB HOLD ' WHERE id=1");
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        $held = App\Services\CertificateExpiryQueue::listing($pdo, $now, 1, 'incomplete-dates');
        $exact = array_values(array_filter($held['records'], static fn(array $record): bool => $record['id'] === $certificate));
        test_assert_count(1, $exact);
        test_assert_same([true,$failedJob,$correctJob],[$exact[0]['deliveryHeld'],$exact[0]['renewalJobId'],$exact[0]['pendingRenewalJobId']]);
        test_assert_true(!str_contains(json_encode($held,JSON_THROW_ON_ERROR),'PRIVATE MARIADB HOLD'));
    } finally {
        $pdo->rollBack();
        $pdo->exec('UPDATE services SET suspension_reason=NULL WHERE id=1');
    }
    echo "[PASS] MariaDB expiry review keeps exact job evidence while disclosing only that delivery is held.\n";


    $renewalApp = new Application([
        'db' => ['dsn'=>$fixtureDsn,'user'=>$user,'pass'=>$password,'options'=>$options],
        'ssl' => ['provider'=>'acme_dns01', 'wildcard_enabled'=>false],
    ]);
    $action = 'move';
    $fixture = new AcmeCertificateFixture('first.example.invalid');
    $fixture->write(AcmeCertificateFixture::pem(6, 'first.example.invalid'));
    $provider = new App\Services\AcmeDnsCertificateService(
        ['acme_email'=>'fixture@example.invalid','dns_credentials_file'=>'/fixture-only.ini'],
        static function (string $command) use ($locker, $renewalApp, &$action, $fixture): array {
            test_assert_true(str_contains($command, 'first.example.invalid'));
            test_assert_same(false, $renewalApp->db()->pdo()->inTransaction());
            if ($action === 'move') {
                $locker->exec("UPDATE domains SET domain_name='relocated.example.invalid' WHERE id=1");
            } elseif ($action === 'hold') {
                $locker->exec("UPDATE services SET suspension_reason='independent in-flight hold' WHERE id=1");
            } else {
                $locker->exec("UPDATE certificates SET issued_at='2035-01-01 12:00:00',expires_at='2035-02-01 12:00:00',
                    last_error=NULL WHERE domain_id=1");
            }
            return $fixture->certbotResult();
        }, $fixture->directory
    );
    $renewal = new App\Services\SslService($renewalApp, $provider);
    $job = ['payload'=>['service_id'=>1,'domain_id'=>1,'certificate_id'=>$certificate]];
    $snapshot = $pdo->query('SELECT * FROM certificates WHERE domain_id=1')->fetch(PDO::FETCH_ASSOC);
    test_assert_throws(static fn () => $renewal->handleRenewCertificate($job), RuntimeException::class, 'changed during renewal');
    test_assert_same($snapshot, $pdo->query('SELECT * FROM certificates WHERE domain_id=1')->fetch(PDO::FETCH_ASSOC));
    test_assert_same('relocated.example.invalid', $pdo->query('SELECT domain_name FROM domains WHERE id=1')->fetchColumn());
    $pdo->exec("UPDATE domains SET domain_name='first.example.invalid' WHERE id=1");
    $action = 'hold';
    test_assert_throws(static fn () => $renewal->handleRenewCertificate($job), RuntimeException::class, 'changed during renewal');
    test_assert_same($snapshot, $pdo->query('SELECT * FROM certificates WHERE domain_id=1')->fetch(PDO::FETCH_ASSOC));
    $locker->exec("UPDATE services SET suspension_reason=NULL WHERE id=1");
    $action = 'replace';
    test_assert_throws(static fn () => $renewal->handleRenewCertificate($job), RuntimeException::class, 'changed during renewal');
    test_assert_same('2035-02-01 12:00:00', $pdo->query("SELECT expires_at FROM certificates WHERE domain_id=1")->fetchColumn());
    test_assert_same(null, $pdo->query("SELECT last_error FROM certificates WHERE domain_id=1")->fetchColumn());
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='ssl_renewed'")->fetchColumn());
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.renewed'")->fetchColumn());
    $staleVersion = ['payload'=>$job['payload'] + ['saved_validity'=>hash('sha256', json_encode([
        $snapshot['issued_at'], $snapshot['expires_at'],
    ], JSON_THROW_ON_ERROR))]];
    $before = $pdo->query('SELECT * FROM certificates WHERE domain_id=1')->fetch(PDO::FETCH_ASSOC);
    $action = 'move';
    $renewal->handleRenewCertificate($staleVersion);
    test_assert_same('first.example.invalid', $pdo->query("SELECT domain_name FROM domains WHERE id=1")->fetchColumn());
    test_assert_same($before, $pdo->query('SELECT * FROM certificates WHERE domain_id=1')->fetch(PDO::FETCH_ASSOC));
    $rejected = $pdo->query("SELECT context_json FROM audit_logs WHERE action='ssl.renewal_publication_rejected' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    test_assert_count(3, $rejected);
    foreach ($rejected as $evidence) {
        test_assert_same(['service_id'=>1,'domain_id'=>1,'reason'=>'renewal_target_changed','served_state'=>'unverified'],
            json_decode((string) $evidence, true, 512, JSON_THROW_ON_ERROR));
    }
    echo "[PASS] A queued older validity version does not reach the issuer after the newer record is saved.\n";
    echo "[PASS] Actual MariaDB retains a newer certificate and rejects stale results for a domain moved by another connection.\n";

    // Stop initial issuance on either saved hold without touching renewal.
    $pdo->exec("UPDATE services SET status='active' WHERE id=1");
    $pdo->exec("INSERT INTO domains(id,customer_id,service_id,domain_name,status,created_at,updated_at)
        VALUES(21,1,1,'hosting-hold.example.invalid','dns_ready',NOW(),NOW()),
              (22,1,1,'inflight.example.invalid','dns_ready',NOW(),NOW())");
    $holdFixture = new AcmeCertificateFixture('inflight.example.invalid');
    $holdFixture->write(AcmeCertificateFixture::pem(6, 'inflight.example.invalid'));
    $providerCalls = 0;
    $ssl = new App\Services\SslService($renewalApp, new App\Services\AcmeDnsCertificateService(
        ['acme_email'=>'fixture@example.invalid','dns_credentials_file'=>'/fixture-only.ini'],
        static function (string $command) use ($locker, $renewalApp, $holdFixture, &$providerCalls): array {
            ++$providerCalls;
            test_assert_same(false, $renewalApp->db()->pdo()->inTransaction());
            test_assert_true(str_contains($command, 'inflight.example.invalid'));
            $locker->exec("UPDATE services SET suspension_reason='synthetic private hold reason' WHERE id=1");
            return $holdFixture->certbotResult();
        }, $holdFixture->directory
    ));
    foreach (['parent_hold_service_id=2', "suspension_reason='synthetic private hold'"] as $set) {
        $pdo->exec("UPDATE services SET $set WHERE id=1");
        test_assert_throws(static fn () => $ssl->queueCertificateRequest(1,21,null), App\Services\SslInitialHostingHeld::class);
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM certificates WHERE domain_id=21')->fetchColumn());
        $pdo->exec('UPDATE services SET parent_hold_service_id=NULL,suspension_reason=NULL WHERE id=1');
    }
    $held = $ssl->queueCertificateRequest(1,21,null);
    $inflight = $ssl->queueCertificateRequest(1,22,null);
    $pdo->exec("UPDATE jobs SET status='cancelled' WHERE status='queued' AND id NOT IN ($held,$inflight)");
    $pdo->exec('UPDATE services SET parent_hold_service_id=2 WHERE id=1');
    $before = $app->queue()->claimNext('disposable-hosting-held-worker');
    test_assert_same($held, (int)$before['id']);
    try {
        $ssl->handle($before);
        throw new RuntimeException('An already queued held site contacted the issuer.');
    } catch (App\Services\SslInitialHostingHeld $error) {
        test_assert_same(App\Services\SslInitialHostingHeld::BEFORE_ISSUER, $error->getMessage());
        test_assert_same(0, $providerCalls);
        test_assert_true($app->queue()->fail($held,$error,false,$before['attempt_id']));
    }
    test_assert_same('failed', $pdo->query('SELECT status FROM certificates WHERE domain_id=21')->fetchColumn());
    test_assert_same(App\Services\SslInitialHostingHeld::BEFORE_ISSUER,
        $pdo->query('SELECT last_error FROM certificates WHERE domain_id=21')->fetchColumn());
    $pdo->exec('UPDATE services SET parent_hold_service_id=NULL WHERE id=1');
    $during = $app->queue()->claimNext('disposable-hosting-held-worker');
    test_assert_same($inflight, (int)$during['id']);
    try {
        $ssl->handle($during);
        throw new RuntimeException('An in-flight candidate was published after a hold.');
    } catch (App\Services\SslInitialHostingHeld $error) {
        test_assert_same(App\Services\SslInitialHostingHeld::AFTER_ISSUER, $error->getMessage());
        test_assert_true($app->queue()->fail($inflight,$error,true,$during['attempt_id']));
    }
    test_assert_same(1, $providerCalls);
    test_assert_same('active', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
    test_assert_same('pending', $pdo->query('SELECT status FROM certificates WHERE domain_id=22')->fetchColumn());
    test_assert_same('dns_ready', $pdo->query('SELECT status FROM domains WHERE id=22')->fetchColumn());
    test_assert_same('failed', $pdo->query("SELECT status FROM jobs WHERE id=$inflight")->fetchColumn());
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='ssl_issued'")->fetchColumn());
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='ssl.issued'")->fetchColumn());
    $ssl->handle(['payload'=>['service_id'=>1,'domain_id'=>1,'certificate_id'=>$certificate]]);
    test_assert_same(1, $providerCalls);
    echo "[PASS] Saved delivery holds stop initial SSL before provider and at publication, without replay or modifying active receipts.\n";
} finally {
    if ($locker !== null && $locker->inTransaction()) {
        $locker->rollBack();
    }
    foreach ($workers as [$process, $pipes]) {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
    }
    $server->exec('DROP DATABASE ' . $database);
}
