<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SyntheticMail.php';

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Controllers\PasswordRecoveryController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AccountPasswordRecovery;
use App\Services\TransactionalEmailService;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$pass = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_recovery_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$root = sys_get_temp_dir() . '/sitecritter-recovery-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$_SESSION = ['_csrf_token' => 'synthetic-recovery-csrf'];
$mail = [];
$now = time();

/** @return array{status:int,headers:array<mixed>,body:string} */
function recovery_response(Application $app, string $method, string $path, array $form = [], array $server = []): array
{
    $url = parse_url($path); parse_str($url['query'] ?? '', $query);
    $_SERVER['REQUEST_URI'] = $path;
    $r = $app->router()->dispatch(new Request($method, $url['path'], $query, $form, '', $server + ['REMOTE_ADDR' => '192.0.2.55']), $app);
    $value = static fn(string $key): mixed => (new ReflectionProperty(Response::class, $key))->getValue($r);
    return ['status' => $value('status'), 'headers' => $value('headers'), 'body' => $value('body')];
}

/** @return array<mixed> */
function claim_recovery(Application $app): array
{
    $job = $app->queue()->claimNext('synthetic-recovery-worker');
    test_assert_true(is_array($job));
    test_assert_same('account.recovery.deliver', $job['type']);
    test_assert_same(['reset_id'], array_keys($job['payload']));
    return $job;
}

try {
    $app = new Application([
        'name' => 'Synthetic SiteCritter', 'url' => 'https://recovery.example.invalid',
        'notifications' => ['email_transport' => 'mail', 'recovery_key' => str_repeat('ab', 32)],
        'paths' => ['views' => dirname(__DIR__, 2) . '/views', 'storage' => $root],
        'db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $pass,
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
    ]);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    // MariaDB DDL is not atomic; a retry after an interrupted migration must be safe.
    $recoveryMigration = file_get_contents(dirname(__DIR__, 2) . '/migrations/110_account_password_recovery.sql');
    test_assert_true(is_string($recoveryMigration));
    $pdo->exec($recoveryMigration);
    $pdo->exec("INSERT INTO roles(name) VALUES('customer')");
    $pdo->exec("INSERT INTO customers (name,billing_email,status,created_at,updated_at) VALUES ('Synthetic org','owner@example.invalid','active',NOW(),NOW())");
    $customer = (int) $pdo->lastInsertId();
    $oldPassword = 'SYNTHETIC-OLD-ACCOUNT-PASSWORD';
    $s = $pdo->prepare('INSERT INTO users (customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES (?,?,?,?,1,NOW(),NOW())');
    $s->execute([$customer, 'Synthetic owner', 'owner@example.invalid', password_hash($oldPassword, PASSWORD_DEFAULT)]);
    $owner = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO user_roles(user_id,role_id,created_at) VALUES (?,1,NOW())')->execute([$owner]);
    $sender = \Tests\Support\SyntheticMail::notices('mail', 'no-reply@example.invalid', 'SiteCritter', $root . '/mail.log',
        static function (string $to, string $subject, string $body) use (&$mail): bool {
            $mail[] = ['to' => $to, 'subject' => $subject, 'body' => $body];
            return true;
        });
    $dispatch = static fn (int $id): int => $app->queue()->dispatch('account.recovery.deliver', ['reset_id' => $id]);
    $key = str_repeat('ab', 32);
    $service = new AccountPasswordRecovery($pdo, $sender, 'https://recovery.example.invalid', true, static fn (): int => $now, $dispatch, $key);
    test_assert_same(true, AccountPasswordRecovery::fromApplication($app)->available());
    $controller = new PasswordRecoveryController($app, $service);
    foreach (['/forgot-password' => ['showRequest', 'request'], '/reset-password' => ['showReset', 'reset']] as $path => [$get, $post]) {
        $app->router()->get($path, static fn(Request $r): Response => $controller->{$get}($r));
        $app->router()->post($path, static fn(Request $r): Response => $controller->{$post}($r));
    }
    $app->router()->get('/login', static fn(): Response => new Response('Synthetic sign in'));
    $csrf = ['_csrf' => 'synthetic-recovery-csrf'];

    $page = recovery_response($app, 'GET', '/forgot-password');
    test_assert_same(200, $page['status']);
    test_assert_true(str_contains($page['body'], 'Send reset link'));
    test_assert_same('no-store', $page['headers']['Cache-Control']);
    test_assert_same('no-referrer', $page['headers']['Referrer-Policy']);
    $unknown = recovery_response($app, 'POST', '/forgot-password', $csrf + ['email' => 'unknown@example.invalid']);
    test_assert_same('/forgot-password', $unknown['headers']['Location']);
    test_assert_same(0, count($mail));
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM account_password_resets')->fetchColumn());
    consume_flashes();
    $known = recovery_response($app, 'POST', '/forgot-password', $csrf + ['email' => 'OWNER@example.invalid']);
    test_assert_same($unknown, $known);
    test_assert_same(0, count($mail));
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM account_password_resets')->fetchColumn());
    test_assert_same('queued', $pdo->query('SELECT delivery_state FROM account_password_resets')->fetchColumn());
    $job = claim_recovery($app);
    test_assert_same(false, str_contains(serialize($job), 'reset-password'));
    $service->deliver($job);
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    $service->deliver($job);
    test_assert_same(1, count($mail));
    test_assert_same('owner@example.invalid', $mail[0]['to']);
    test_assert_true(preg_match('/token=([a-f0-9]{64})/', $mail[0]['body'], $match) === 1);
    $token = $match[1];
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM account_password_resets')->fetchColumn());
    $unbound = AccountPasswordRecovery::fromApplication($app);
    test_assert_same(false, $unbound->canRequest());
    test_assert_same(true, $unbound->valid($token));
    $unbound->request('owner@example.invalid');
    $unboundController = new PasswordRecoveryController($app, $unbound);
    $unboundController->request(new Request('POST', '/forgot-password', [], $csrf + ['email' => 'owner@example.invalid'], '', []));
    consume_flashes();
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM account_password_resets')->fetchColumn());
    test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='account.recovery.deliver' AND status='queued'")->fetchColumn());
    test_assert_same(true, $unbound->valid($token));
    echo "[PASS] Missing sender binding prevents a new job and preserves an issued reset link\n";
    $row = $pdo->query('SELECT token_hash FROM account_password_resets')->fetchColumn();
    test_assert_same(hash('sha256', $token), $row);
    test_assert_same(false, str_contains((string) $row, $token));
    test_assert_same(null, $pdo->query('SELECT request_nonce FROM account_password_resets')->fetchColumn());
    test_assert_same(false, str_contains(serialize($job), $token));
    foreach ($pdo->query("SELECT context_json FROM audit_logs WHERE action='job.queued'")->fetchAll(PDO::FETCH_COLUMN) as $context) {
        test_assert_same(false, str_contains((string) $context, $token));
    }
    test_assert_same(false, is_file($root . '/mail.log'));
    test_assert_same(false, str_contains(serialize($_SESSION), $token));
    echo "[PASS] Generic request result, queued mail, hash-only token storage, private no-referrer response and no duplicate delivery\n";

    $probe = $csrf + ['token' => $token, 'password' => 'SYNTHETIC-PROBE-PASSWORD', 'password_confirmation' => 'SYNTHETIC-PROBE-PASSWORD'];
    $privateFailure = static function (array $response) use ($token, $probe): void {
        test_assert_same(503, $response['status']);
        test_assert_same('no-store', $response['headers']['Cache-Control']);
        test_assert_same('no-referrer', $response['headers']['Referrer-Policy']);
        test_assert_same('noindex, nofollow', $response['headers']['X-Robots-Tag']);
        test_assert_true(str_contains($response['body'], 'Password reset unavailable'));
        test_assert_true(str_contains($response['body'], 'href="/login"'));
        foreach ([$token, $probe['password'], 'SQLSTATE', 'SYNTHETIC-WRITE-FAILURE', 'name="token"',
            'type="password"', 'Try a new reset link', 'Request another link', 'already used'] as $private) {
            test_assert_same(false, str_contains($response['body'], $private));
        }
    };
    $unchanged = $pdo->query('SELECT password_hash, auth_generation FROM users ORDER BY id')->fetchAll();
    $pdo->exec('RENAME TABLE account_password_resets TO synthetic_held_resets');
    try {
        $privateFailure(recovery_response($app, 'GET', '/reset-password?token=' . $token));
        $privateFailure(recovery_response($app, 'POST', '/reset-password', $probe));
        $privateFailure(recovery_response($app, 'POST', '/reset-password', ['_csrf' => 'stale'] + $probe));
    } finally {
        $pdo->exec('RENAME TABLE synthetic_held_resets TO account_password_resets');
    }
    // Fail after the credential update, so the real reset transaction must roll it back.
    $pdo->exec("CREATE TRIGGER reject_reset_cleanup BEFORE DELETE ON account_password_resets FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SYNTHETIC-WRITE-FAILURE'");
    try {
        $failedChange = recovery_response($app, 'POST', '/reset-password', $probe);
        $privateFailure($failedChange);
        test_assert_true(str_contains($failedChange['body'], 'Try signing in with the new password'));
    } finally {
        $pdo->exec('DROP TRIGGER reject_reset_cleanup');
    }
    test_assert_same($unchanged, $pdo->query('SELECT password_hash, auth_generation FROM users ORDER BY id')->fetchAll());
    test_assert_same(true, $service->valid($token));
    $stale = recovery_response($app, 'POST', '/reset-password', ['_csrf' => 'stale'] + $probe);
    test_assert_same(422, $stale['status']);
    test_assert_same(1, substr_count($stale['body'], $token));
    test_assert_same(false, str_contains($stale['body'], $probe['password']));
    test_assert_same(false, str_contains(serialize($_SESSION), $probe['password']));
    test_assert_same(false, str_contains(serialize($_SESSION), $token));
    echo "[PASS] Temporary reset failures stay private, preserve credentials and permit a fresh attempt with a valid link\n";

    $read = recovery_response($app, 'GET', '/reset-password?token=' . $token);
    test_assert_same(200, $read['status']);
    test_assert_true(str_contains($read['body'], 'Choose a new password'));
    test_assert_same('no-referrer', $read['headers']['Referrer-Policy']);
    $short = recovery_response($app, 'POST', '/reset-password', $csrf + ['token' => $token, 'password' => 'short', 'password_confirmation' => 'short']);
    test_assert_same(422, $short['status']);
    test_assert_same(true, $service->valid($token));
    test_assert_same(false, str_contains(serialize($_SESSION), 'short'));
    test_assert_same(true, $app->auth()->attempt('owner@example.invalid', $oldPassword));
    test_assert_same(0, (int) $_SESSION['auth_generation']);
    $newPassword = 'SYNTHETIC-NEW-ACCOUNT-PASSWORD';
    $saved = recovery_response($app, 'POST', '/reset-password', $csrf + ['token' => $token, 'password' => $newPassword, 'password_confirmation' => $newPassword]);
    test_assert_same('/login', $saved['headers']['Location']);
    test_assert_same(1, (int) $pdo->query('SELECT auth_generation FROM users')->fetchColumn());
    test_assert_same(false, $app->auth()->refreshRealUser() !== null);
    test_assert_same(false, isset($_SESSION['auth_user_id']));
    test_assert_same(false, $app->auth()->attempt('owner@example.invalid', $oldPassword));
    $_SESSION['auth_user_id'] = $owner;
    $_SESSION['auth_generation'] = 0;
    test_assert_throws(static fn() => App\Services\TrialCustomerActor::require($app, $customer, $owner, false), RuntimeException::class, 'active direct customer');
    unset($_SESSION['auth_user_id'], $_SESSION['auth_generation']);
    test_assert_same(true, $app->auth()->attempt('owner@example.invalid', $newPassword));
    test_assert_same(1, (int) $_SESSION['auth_generation']);
    $replay = recovery_response($app, 'POST', '/reset-password', $csrf + ['token' => $token, 'password' => 'ANOTHER-SYNTHETIC-PASSWORD', 'password_confirmation' => 'ANOTHER-SYNTHETIC-PASSWORD']);
    test_assert_same(410, $replay['status']);
    test_assert_same(false, $service->valid($token));
    echo "[PASS] Real reset route consumes once, rejects replay, changes only the account password and expires prior platform sessions\n";

    $now += 1801;
    $expiring = new AccountPasswordRecovery($pdo, $sender, 'https://recovery.example.invalid', true, static fn (): int => $now, $dispatch, $key);
    $expiring->request('owner@example.invalid');
    $job = claim_recovery($app);
    $expiring->deliver($job);
    $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']);
    test_assert_true(preg_match('/token=([a-f0-9]{64})/', $mail[1]['body'], $match) === 1);
    $expired = $match[1];
    $clock = $now + 1800;
    $late = new AccountPasswordRecovery($pdo, $sender, 'https://recovery.example.invalid', true, static fn (): int => $clock);
    test_assert_same(false, $late->valid($expired));
    test_assert_same(false, $late->reset($expired, 'SYNTHETIC-LATE-PASSWORD'));
    echo "[PASS] A link fails at its 30-minute expiry without changing the password\n";

    $failed = new AccountPasswordRecovery($pdo,
        \Tests\Support\SyntheticMail::notices('mail', 'no-reply@example.invalid', 'SiteCritter', $root . '/mail.log', static fn(): bool => false),
        'https://recovery.example.invalid', true, null, $dispatch, $key);
    $priorHashes = $pdo->query("SELECT token_hash FROM account_password_resets WHERE delivery_state='sent' ORDER BY token_hash")->fetchAll(PDO::FETCH_COLUMN);
    $failed->request('owner@example.invalid');
    $job = claim_recovery($app);
    test_assert_throws(static fn() => $failed->deliver($job), App\Services\NotificationTransportRefused::class);
    test_assert_same($priorHashes, $pdo->query("SELECT token_hash FROM account_password_resets WHERE delivery_state='sent' ORDER BY token_hash")->fetchAll(PDO::FETCH_COLUMN));
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM account_password_resets WHERE delivery_state='failed' AND request_nonce IS NULL")->fetchColumn());
    test_assert_throws(static fn() => $failed->deliver($job), App\Services\NotificationTransportRefused::class);
    $disabled = new AccountPasswordRecovery($pdo,
        new TransactionalEmailService('log', 'no-reply@example.invalid', 'SiteCritter', $root . '/mail.log'),
        'https://recovery.example.invalid', false, null, $dispatch, $key);
    test_assert_same(false, $disabled->available());
    $missingKey = new AccountPasswordRecovery($pdo, $sender, 'https://recovery.example.invalid', true, null, $dispatch);
    test_assert_same(false, $missingKey->available());
    $disabled->request('owner@example.invalid');
    $offline = new PasswordRecoveryController($app, $disabled);
    $unavailable = $offline->showReset(new Request('GET', '/reset-password', ['token' => $token], [], '', []));
    test_assert_same(503, (new ReflectionProperty(Response::class, 'status'))->getValue($unavailable));
    $offlineBody = (new ReflectionProperty(Response::class, 'body'))->getValue($unavailable);
    test_assert_true(str_contains($offlineBody, 'Password reset unavailable'));
    test_assert_same(false, str_contains($offlineBody, 'Request another link'));
    test_assert_same(false, str_contains($offlineBody, $token));
    $disabledPage = $offline->showRequest(new Request('GET', '/forgot-password', [], [], '', []));
    $pageBody = (new ReflectionProperty(Response::class, 'body'))->getValue($disabledPage);
    test_assert_true(str_contains($pageBody, 'Email recovery is unavailable right now.'));
    test_assert_same(false, str_contains($pageBody, 'Send reset link'));
    test_assert_same(false, is_file($root . '/mail.log'));
    echo "[PASS] Failed delivery and log-only configuration leave no usable reset link or token-bearing log\n";

    $resetRowsBeforeDispatchFailure = (int) $pdo->query('SELECT COUNT(*) FROM account_password_resets')->fetchColumn();
    $rejectedDispatch = new AccountPasswordRecovery($pdo, $sender, 'https://recovery.example.invalid', true, null,
        static function (int $id): void { throw new RuntimeException('synthetic queue failure'); }, $key);
    test_assert_throws(static fn() => $rejectedDispatch->request('owner@example.invalid'), RuntimeException::class, 'queue failure');
    test_assert_same($resetRowsBeforeDispatchFailure, (int) $pdo->query('SELECT COUNT(*) FROM account_password_resets')->fetchColumn());
    echo "[PASS] Failed job insertion rolls the reset record back before any link can be delivered\n";

    $service->request('owner@example.invalid');
    $job = claim_recovery($app);
    $mailBeforeEmailChange = count($mail);
    $pdo->exec("UPDATE users SET email='changed@example.invalid' WHERE id=" . $owner);
    try {
        test_assert_throws(static fn() => $service->deliver($job), RuntimeException::class, 'recipient changed');
        test_assert_same($mailBeforeEmailChange, count($mail));
        test_assert_same('failed', $pdo->query('SELECT delivery_state FROM account_password_resets WHERE id=' . (int) $job['payload']['reset_id'])->fetchColumn());
    } finally {
        $pdo->exec("UPDATE users SET email='owner@example.invalid' WHERE id=" . $owner);
    }
    echo "[PASS] A changed account email cannot receive a link requested for the prior address\n";

    $uncertain = new AccountPasswordRecovery($pdo, $sender, 'https://recovery.example.invalid', true, null, $dispatch, $key);
    $uncertain->request('owner@example.invalid');
    $job = claim_recovery($app);
    $mailBeforeUncertain = count($mail);
    $pdo->exec("CREATE TRIGGER synthetic_recovery_reject_sent BEFORE UPDATE ON account_password_resets FOR EACH ROW
        BEGIN IF NEW.delivery_state='sent' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic persistence fault'; END IF; END");
    try {
        test_assert_throws(static fn() => $uncertain->deliver($job), PDOException::class);
        test_assert_same($mailBeforeUncertain + 1, count($mail));
        test_assert_true(preg_match('/token=([a-f0-9]{64})/', $mail[count($mail) - 1]['body'], $match) === 1);
        test_assert_same(true, $uncertain->valid($match[1]));
        test_assert_same('submitting', $pdo->query('SELECT delivery_state FROM account_password_resets WHERE id=' . (int) $job['payload']['reset_id'])->fetchColumn());
        test_assert_throws(static fn() => $uncertain->deliver($job), RuntimeException::class, 'outcome is unconfirmed');
        test_assert_same($mailBeforeUncertain + 1, count($mail));
    } finally {
        $pdo->exec('DROP TRIGGER synthetic_recovery_reject_sent');
    }
    echo "[PASS] Unconfirmed post-send persistence holds the token usable without resending on worker retry\n";

    $interleavedMail = [];
    $deliverNewerInsideOlder = false;
    $newerJob = null;
    $interleaved = null;
    $interleavedSender = \Tests\Support\SyntheticMail::notices('mail', 'no-reply@example.invalid', 'SiteCritter', $root . '/mail.log',
        static function (string $to, string $subject, string $body) use (&$interleavedMail, &$deliverNewerInsideOlder, &$newerJob, &$interleaved): bool {
            $interleavedMail[] = $body;
            if ($deliverNewerInsideOlder) {
                $deliverNewerInsideOlder = false;
                $interleaved->deliver($newerJob);
            }
            return true;
        });
    $interleaved = new AccountPasswordRecovery($pdo, $interleavedSender, 'https://recovery.example.invalid', true, null, $dispatch, $key);
    $interleaved->request('owner@example.invalid');
    $olderJob = claim_recovery($app);
    $interleaved->request('owner@example.invalid');
    $newerJob = claim_recovery($app);
    $deliverNewerInsideOlder = true;
    $interleaved->deliver($olderJob);
    test_assert_same(2, count($interleavedMail));
    test_assert_true(preg_match('/token=([a-f0-9]{64})/', $interleavedMail[0], $olderMatch) === 1);
    test_assert_true(preg_match('/token=([a-f0-9]{64})/', $interleavedMail[1], $newerMatch) === 1);
    test_assert_same(false, $interleaved->valid($olderMatch[1]));
    test_assert_same(true, $interleaved->valid($newerMatch[1]));
    echo "[PASS] A newer accepted link supersedes an older in-flight mail without revalidating it later\n";

    $passwordBeforeAddressChange = $pdo->query('SELECT password_hash FROM users WHERE id=' . $owner)->fetchColumn();
    $pdo->exec("UPDATE users SET email='changed@example.invalid' WHERE id=" . $owner);
    try {
        test_assert_same(false, $interleaved->valid($newerMatch[1]));
        test_assert_same(false, $interleaved->reset($newerMatch[1], 'SYNTHETIC-CHANGED-ADDRESS-PASSWORD'));
        test_assert_same($passwordBeforeAddressChange, $pdo->query('SELECT password_hash FROM users WHERE id=' . $owner)->fetchColumn());
    } finally {
        $pdo->exec("UPDATE users SET email='owner@example.invalid' WHERE id=" . $owner);
    }
    echo "[PASS] A link delivered before an account email change cannot reset that account while the address differs\n";

    $passwordBeforeDisabling = $pdo->query('SELECT password_hash FROM users WHERE id=' . $owner)->fetchColumn();
    test_assert_same(false, $disabled->valid($newerMatch[1]));
    test_assert_same(false, $disabled->reset($newerMatch[1], 'SYNTHETIC-DISABLED-RECOVERY-PASSWORD'));
    test_assert_same($passwordBeforeDisabling, $pdo->query('SELECT password_hash FROM users WHERE id=' . $owner)->fetchColumn());
    test_assert_same(true, $interleaved->valid($newerMatch[1]));
    echo "[PASS] Disabling recovery blocks an already issued link without changing the account password\n";

    $pruneNow = time();
    $prune = new AccountPasswordRecovery($pdo, $sender, 'https://recovery.example.invalid', true, static fn (): int => $pruneNow, $dispatch, $key);
    $insertExpired = $pdo->prepare("INSERT INTO account_password_resets
        (token_hash,request_nonce,requested_email_hash,delivery_state,user_id,expires_at,created_at)
        VALUES (?,NULL,?,'failed',?,?,?)");
    $oldHash = hash('sha256', 'synthetic-eight-day-old-reset');
    $recentHash = hash('sha256', 'synthetic-six-day-old-reset');
    $insertExpired->execute([$oldHash, hash('sha256', 'owner@example.invalid'), $owner, $pruneNow - 8 * 86400, $pruneNow - 8 * 86400 - 1800]);
    $insertExpired->execute([$recentHash, hash('sha256', 'owner@example.invalid'), $owner, $pruneNow - 6 * 86400, $pruneNow - 6 * 86400 - 1800]);
    test_assert_same(1, $prune->pruneExpired());
    test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM account_password_resets WHERE token_hash='$oldHash'")->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM account_password_resets WHERE token_hash='$recentHash'")->fetchColumn());
    echo "[PASS] Bounded cleanup removes old reset metadata but retains the recent diagnostic window\n";

    $workerService = new AccountPasswordRecovery($pdo, $sender, 'https://recovery.example.invalid', true, null, $dispatch, $key);
    $workerService->request('owner@example.invalid');
    $queuedId = (int) $pdo->query("SELECT id FROM jobs WHERE type='account.recovery.deliver' AND status='queued' ORDER BY id DESC LIMIT 1")->fetchColumn();
    test_assert_true($queuedId > 0);
    $capturedMail = $root . '/captured-worker-mail.eml';
    $fakeSendmail = $root . '/fake-sendmail.sh';
    file_put_contents($fakeSendmail, "#!/bin/sh\n/bin/cat > " . escapeshellarg($capturedMail) . "\n");
    chmod($fakeSendmail, 0700);
    // Keep the real CLI, configuration loader, DNS gate and native mail call.
    // Replace only the resolver, inside this process with a local capture script.
    $fakeDns = $root . '/fake-dns.php';
    file_put_contents($fakeDns, <<<'PHP'
<?php
namespace App\Services;

if (PHP_SAPI !== 'cli' || \function_exists('dns_get_record') || ini_get('sendmail_path') !== __DIR__ . '/fake-sendmail.sh') {
    throw new \RuntimeException('Expected disabled DNS and isolated sendmail.');
}

function dns_get_record(string $name, int $type): array
{
    if ($type !== DNS_TXT) throw new \RuntimeException('Unexpected query type.');
    $policy = match ($name) {
        'example.invalid.' => 'v=spf1 ip4:192.0.2.36 -all',
        '_dmarc.example.invalid.' => 'v=DMARC1; p=reject',
    };
    return [['host' => $name, 'type' => 'TXT', 'txt' => $policy]];
}
PHP);
    $worker = proc_open([PHP_BINARY, '-d', 'sendmail_path=' . $fakeSendmail,
        '-d', 'disable_functions=dns_get_record', '-d', 'auto_prepend_file=' . $fakeDns,
        dirname(__DIR__, 2) . '/bin/worker.php', '--once'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes,
        dirname(__DIR__, 2), [
            'DB_DSN' => $dsn . ';dbname=' . $database,
            'DB_USER' => $user,
            'DB_PASS' => $pass,
            'APP_URL' => 'https://recovery.example.invalid',
            'NOTIFICATION_EMAIL_TRANSPORT' => 'mail',
            'ACCOUNT_RECOVERY_KEY' => $key,
            'MAIL_FROM_ADDRESS' => 'no-reply@example.invalid',
            'MAIL_FROM_NAME' => 'SiteCritter',
            'MAIL_OUTBOUND_DOMAIN' => 'example.invalid',
            'MAIL_OUTBOUND_IPV4' => '192.0.2.36',
        ]);
    test_assert_true(is_resource($worker));
    fclose($pipes[0]);
    $deadline = microtime(true) + 15;
    do {
        $workerState = proc_get_status($worker);
        if (!$workerState['running']) break;
        usleep(10_000);
    } while (microtime(true) < $deadline);
    if ($workerState['running']) proc_terminate($worker);
    $workerOut = stream_get_contents($pipes[1]);
    $workerErr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); proc_close($worker);
    test_assert_same(false, $workerState['running'], 'Synthetic worker exceeded its deadline.');
    test_assert_same(0, $workerState['exitcode'], (string) $workerErr);
    test_assert_true(str_contains((string) $workerOut, 'Completed job #' . $queuedId));
    test_assert_same('completed', $pdo->query('SELECT status FROM jobs WHERE id=' . $queuedId)->fetchColumn());
    $message = file_get_contents($capturedMail);
    test_assert_true(is_string($message) && preg_match('/token=([a-f0-9]{64})/', $message, $match) === 1);
    test_assert_same(true, $workerService->valid($match[1]));
    echo "[PASS] Real CLI worker claims the queued reset and submits it only to isolated fake sendmail\n";

    $mailBeforeLimit = count($mail);
    for ($i = 0; $i < 3; $i++) recovery_response($app, 'POST', '/forgot-password', $csrf + ['email' => 'unlisted' . $i . '@example.invalid']);
    recovery_response($app, 'POST', '/forgot-password', $csrf + ['email' => 'owner@example.invalid'],
        ['REMOTE_ADDR' => '192.0.2.55', 'HTTP_X_FORWARDED_FOR' => '198.51.100.200']);
    test_assert_same($mailBeforeLimit, count($mail));
    echo "[PASS] Spoofed forwarding headers cannot bypass the connection-peer recovery limit\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    $server->exec('DROP DATABASE `' . $database . '`');
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
    rmdir($root);
}
