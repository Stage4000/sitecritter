<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/RegistrarLedgerFixture.php';

use App\Services\RegistrarOperationLedger;

$serverDsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($serverDsn) || $serverDsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $serverDsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n");exit(1);
}
function registrar_test_connect(string $dsn, string $database): PDO
{
    if (preg_match('/\Asitecritter_registrar_test_[a-f0-9]{12}\z/D', $database) !== 1) { throw new RuntimeException('Invalid disposable registrar database.'); }
    $pdo = new PDO($dsn . ';dbname=' . $database, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=1');return $pdo;
}
if (($argv[1] ?? '') === '--worker') {
    $raw = stream_get_contents(STDIN, 16385);test_assert_true(is_string($raw) && strlen($raw) <= 16384);$input = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    $pdo = registrar_test_connect($serverDsn, $input['database']);$ledger = new RegistrarOperationLedger($pdo);
    try {
        if ($input['action'] === 'hold') { $value = $ledger->hold($input['job']); }
        elseif ($input['action'] === 'review') {
            $value = $ledger->review((int) $input['operation'], (int) $input['revision'], 10, 'cancel-unexecuted', str_repeat('a', 64),
                expectedJobId: isset($input['job_id']) ? (int) $input['job_id'] : null);
        }
        else { throw new LogicException('Unexpected synthetic worker action.'); }
        echo json_encode(['status' => 'COMMITTED', 'value' => $value], JSON_THROW_ON_ERROR);
    } catch (PDOException $error) {
        if (!in_array($error->errorInfo[1] ?? null, [1205, 1213], true)) { throw $error; }
        test_assert_same(false, $pdo->inTransaction());echo '{"status":"LOCKED"}';
    } catch (RuntimeException $error) {
        if (!in_array($error->getMessage(), ['Registrar operation claim changed.', 'Registrar operation ledger unavailable or domain already held.', 'Registrar operation binding is invalid or revoked.', 'Registrar operation review changed.', 'Registrar operation is no longer bound to this job.'], true)) { throw $error; }
        test_assert_same(false, $pdo->inTransaction());echo '{"status":"REFUSED"}';
    }
    exit(0);
}

function registrar_test_start(array $input): array
{
    $process = proc_open([PHP_BINARY, __FILE__, '--worker'], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    test_assert_true(is_resource($process));fwrite($pipes[0], json_encode($input, JSON_THROW_ON_ERROR));fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);stream_set_blocking($pipes[2], false);return [$process, $pipes];
}
function registrar_test_cleanup(array $child): void
{
    [$process, $pipes] = $child;
    if (is_resource($process)) {
        $status = proc_get_status($process);if ($status['running']) { proc_terminate($process, 9); }
        foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
        proc_close($process);
    }
}
function registrar_test_finish(array $child): array
{
    [$process, $pipes] = $child;$out = '';$err = '';$deadline = microtime(true) + 8;$exit = null;
    try {
        do {
            $out .= stream_get_contents($pipes[1]);$err .= stream_get_contents($pipes[2]);
            if (strlen($out) > 16384 || strlen($err) > 16384) { throw new RuntimeException('Synthetic child output bound exceeded.'); }
            $status = proc_get_status($process);
            if (!$status['running']) { $exit = $status['exitcode'];break; }
            if (microtime(true) >= $deadline) { throw new RuntimeException('Synthetic registrar child timed out.'); }
            usleep(10000);
        } while (true);
        $out .= stream_get_contents($pipes[1]);$err .= stream_get_contents($pipes[2]);test_assert_same(0, $exit, $err);
        return json_decode($out, true, 16, JSON_THROW_ON_ERROR);
    } finally {
        registrar_test_cleanup($child);
    }
}
$server = new PDO($serverDsn, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$passed = 0;
$run = static function (string $name, callable $case) use ($server, $serverDsn, &$passed): void {
    $database = 'sitecritter_registrar_test_' . bin2hex(random_bytes(6));$server->exec('CREATE DATABASE `' . $database . '`');$pdo = null;
    try {
        $pdo = registrar_test_connect($serverDsn, $database);registrar_ledger_fixture_schema($pdo);$app = new RegistrarLedgerApplication($pdo);
        $case($app, $pdo, $database);$passed++;echo '[PASS] ' . $name . "\n";
    } finally { if ($pdo !== null && $pdo->inTransaction()) { $pdo->rollBack(); }$pdo = null;$server->exec('DROP DATABASE `' . $database . '`'); }
};
$run('Real migration uses InnoDB and exact queue claim produces a held intent with no registrar dispatch', static function ($app, PDO $pdo): void {
    $engines = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'domain_registrar_operation%'")->fetchAll(PDO::FETCH_COLUMN);
    test_assert_same(['InnoDB','InnoDB','InnoDB'], $engines);$job = registrar_ledger_claim($app);
    test_assert_throws(static fn () => $app->domains()->handleDomainRegistration($job), RuntimeException::class, 'No request was sent');
    test_assert_same('held', $pdo->query('SELECT state FROM domain_registrar_operations')->fetchColumn());test_assert_same([], $app->messages->notifications);
});
$run('Separate suspension blocks and then revokes old claimed hold under actual service row lock', static function ($app, PDO $pdo, string $database): void {
    $job = registrar_ledger_claim($app);$pdo->beginTransaction();$pdo->query('SELECT * FROM services WHERE id=1 FOR UPDATE')->fetch();
    $result = registrar_test_finish(registrar_test_start(['action' => 'hold', 'database' => $database, 'job' => $job]));test_assert_true(in_array($result['status'], ['LOCKED','REFUSED'], true));
    $pdo->exec("UPDATE services SET status='suspending' WHERE id=1");$pdo->commit();
    $result = registrar_test_finish(registrar_test_start(['action' => 'hold', 'database' => $database, 'job' => $job]));test_assert_same('REFUSED', $result['status']);
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());
});
$run('Competing exact jobs on different services can allocate only one global unresolved domain hold', static function ($app, PDO $pdo, string $database): void {
    $first = registrar_ledger_claim($app);$second = registrar_ledger_claim($app, registrar_ledger_payload(service: 2));
    $a = registrar_test_start(['action' => 'hold', 'database' => $database, 'job' => $first]);$b = registrar_test_start(['action' => 'hold', 'database' => $database, 'job' => $second]);
    try { $results = [registrar_test_finish($a)['status'], registrar_test_finish($b)['status']];sort($results);test_assert_same(['COMMITTED','REFUSED'], $results); }
    finally { registrar_test_cleanup($a);registrar_test_cleanup($b); }
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());
});
$run('Actual ledger lock and revision CAS exclude concurrent administrative release and duplicate review', static function ($app, PDO $pdo, string $database): void {
    $ledger = new RegistrarOperationLedger($pdo);$hold = $ledger->hold(registrar_ledger_claim($app));$id = $hold['operation_id'];
    $pdo->beginTransaction();$pdo->query('SELECT * FROM domain_registrar_operations WHERE id=' . $id . ' FOR UPDATE')->fetch();
    $input = ['action' => 'review', 'database' => $database, 'operation' => $id, 'revision' => 1];$result = registrar_test_finish(registrar_test_start($input));test_assert_same('LOCKED', $result['status']);$pdo->commit();
    test_assert_same('COMMITTED', registrar_test_finish(registrar_test_start($input))['status']);test_assert_same('REFUSED', registrar_test_finish(registrar_test_start($input))['status']);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operation_reviews')->fetchColumn());
});
$run('Review audit interruption rolls back global name release on real MariaDB', static function ($app, PDO $pdo): void {
    $ledger = new RegistrarOperationLedger($pdo);$hold = $ledger->hold(registrar_ledger_claim($app));
    $pdo->exec("CREATE TRIGGER refuse_registrar_review BEFORE INSERT ON domain_registrar_operation_reviews FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic-interruption'");
    test_assert_throws(static fn () => $ledger->review($hold['operation_id'], 1, 10, 'cancel-unexecuted', str_repeat('a', 64)), PDOException::class);
    test_assert_same('held', $pdo->query('SELECT state FROM domain_registrar_operations')->fetchColumn());test_assert_same('synthetic-example.invalid', $pdo->query('SELECT active_domain FROM domain_registrar_operations')->fetchColumn());
});
$run('Job detail reviews wait for the current job row and reject changed payloads', static function ($app, PDO $pdo, string $database): void {
    $ledger = new RegistrarOperationLedger($pdo);
    $job = registrar_ledger_claim($app);
    $hold = $ledger->hold($job);
    $jobId = (int) $job['id'];
    $input = ['action' => 'review', 'database' => $database, 'operation' => $hold['operation_id'], 'revision' => 1, 'job_id' => $jobId];

    $pdo->beginTransaction();
    $pdo->query('SELECT id FROM jobs WHERE id=' . $jobId . ' FOR UPDATE')->closeCursor();
    test_assert_same('LOCKED', registrar_test_finish(registrar_test_start($input))['status']);
    $update = $pdo->prepare('UPDATE jobs SET payload_json = ? WHERE id = ?');
    $update->execute(['{}', $jobId]);
    $pdo->commit();

    test_assert_same('REFUSED', registrar_test_finish(registrar_test_start($input))['status']);
    test_assert_same('held', $pdo->query('SELECT state FROM domain_registrar_operations')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operation_reviews')->fetchColumn());

    $update->execute([$job['payload_json'], $jobId]);
    test_assert_same('COMMITTED', registrar_test_finish(registrar_test_start($input))['status']);
    test_assert_same('cancelled', $pdo->query('SELECT state FROM domain_registrar_operations')->fetchColumn());
});
$run('Preexisting nontransactional ledger table is refused before any intent writes', static function ($app, PDO $pdo): void {
    $pdo->exec('ALTER TABLE domain_registrar_operation_reviews ENGINE=MyISAM');$job = registrar_ledger_claim($app);
    test_assert_throws(static fn () => (new RegistrarOperationLedger($pdo))->hold($job), RuntimeException::class, 'InnoDB');test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());
});
$run('Missing unique domain fence on an InnoDB table is refused before mutation', static function ($app, PDO $pdo): void {
    $pdo->exec('ALTER TABLE domain_registrar_operations DROP INDEX active_domain');$job = registrar_ledger_claim($app);
    test_assert_throws(static fn () => (new RegistrarOperationLedger($pdo))->hold($job), RuntimeException::class, 'unique identity and domain fences');test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());
});
$run('Replacement queue attempt alone updates stable operation history and stale worker cannot adopt it', static function ($app, PDO $pdo, string $database): void {
    $ledger = new RegistrarOperationLedger($pdo);$first = registrar_ledger_claim($app);$hold = $ledger->hold($first);test_assert_same(true, $app->queue()->fail((int) $first['id'], 'held', true, (int) $first['attempt_id']));$pdo->exec("UPDATE jobs SET available_at='2000-01-01'");
    $next = $app->queue()->claimNext('replacement-worker');test_assert_same($hold, $ledger->hold($next));
    test_assert_same('REFUSED', registrar_test_finish(registrar_test_start(['action' => 'hold', 'database' => $database, 'job' => $first]))['status']);test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operation_attempts')->fetchColumn());
});
$run('Service deletion retains history and the unresolved global hold for operator reconciliation', static function ($app, PDO $pdo): void {
    $ledger = new RegistrarOperationLedger($pdo);$ledger->hold(registrar_ledger_claim($app));$pdo->exec('DELETE FROM services WHERE id=1');
    test_assert_throws(static fn () => $ledger->hold(registrar_ledger_claim($app, registrar_ledger_payload(service: 2))), RuntimeException::class, 'domain already held');test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());
});
$run('Retained registrar triage pages exact saved rows and withholds an orphan on a real ledger', static function ($app, PDO $pdo): void {
    $ledger = new RegistrarOperationLedger($pdo);
    for ($id=1; $id<=14; $id++) {
        $name = 'triage-' . $id . '.example.test';
        $ledger->hold(registrar_ledger_claim($app, registrar_ledger_payload('domain.register', $name)));
    }
    $pdo->exec("UPDATE domain_registrar_operations SET state='uncertain' WHERE id=13; DELETE FROM jobs WHERE id=14");
    $select = 'SELECT id,job_id,state,active_domain,revision FROM domain_registrar_operations ORDER BY id';
    $before = $pdo->query($select)->fetchAll(PDO::FETCH_ASSOC);
    $page = $ledger->unresolvedPage(null);
    test_assert_same(range(14,3),array_column($page['rows'],'operationId'));
    test_assert_same(['operationId'=>14,'state'=>'unverified','jobId'=>null,'domain'=>null],$page['rows'][0]);
    test_assert_same(['operationId'=>13,'state'=>'uncertain','jobId'=>13,'domain'=>'triage-13.example.test'],$page['rows'][1]);
    test_assert_same(3,$page['nextBefore']);
    test_assert_same([2,1],array_column($ledger->unresolvedPage(3)['rows'],'operationId'));
    test_assert_same($before,$pdo->query($select)->fetchAll(PDO::FETCH_ASSOC));
    test_assert_same([], $app->messages->notifications);
});
$run('Website owners page only verified open registrar requests for the selected service', static function ($app, PDO $pdo): void {
    $ledger = new RegistrarOperationLedger($pdo);
    for ($id = 1; $id <= 7; ++$id) {
        $hold = $ledger->hold(registrar_ledger_claim($app, registrar_ledger_payload('domain.register', "hold-$id.example.invalid")));
        if ($id === 3) $ledger->review($hold['operation_id'], 1, 10, 'cancel-unexecuted', str_repeat('c', 64));
        if ($id === 7) $ledger->review($hold['operation_id'], 1, 10, 'quarantine', str_repeat('b', 64));
    }
    $ledger->hold(registrar_ledger_claim($app, registrar_ledger_payload('domain.register', 'other.invalid', 2)));
    $first = $ledger->customerRequests(2, 1);
    test_assert_same(array_map(static fn ($i) => "hold-$i.example.invalid", [7,6,5,4,2]), array_column($first['items'], 'name'));
    test_assert_same([true, false, false, false, false], array_column($first['items'], 'uncertain'));
    test_assert_same(2, $first['nextBefore']);
    $next = $ledger->customerRequests(2, 1, $first['nextBefore']);
    test_assert_same(['hold-1.example.invalid'], array_column($next['items'], 'name'));
    test_assert_same(null, $next['nextBefore']);
    test_assert_same(['items' => [], 'nextBefore' => null], $ledger->customerRequests(3, 1));
    $pdo->exec('DELETE FROM jobs WHERE id=1');
    test_assert_same(null, $ledger->customerRequests(2, 1, $first['nextBefore']));
    test_assert_same($first, $ledger->customerRequests(2, 1));
    test_assert_same([], $app->messages->notifications);
});
echo 'Passed: ' . $passed . "; Failed: 0 (real disposable MariaDB ledger locks; no registrar calls or account/grant creation)\n";
