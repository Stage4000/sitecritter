<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Controllers\ProfileController;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerProfileInput;
use App\Services\CustomerProfileService;
use App\Services\ProfileAccessDenied;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$_SESSION = ['_csrf_token' => 'profile-fixture-csrf', 'unrelated_cart' => 42];
$server = new PDO($dsn, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_profile_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`'); $passed = [];

function profile_request(Application $app, array $input = [], string $method = 'POST', bool $json = false, array $headers = []): array
{
    $response = $app->router()->dispatch(new Request($method, '/account', [], $input, '', $headers + ($json ? ['HTTP_ACCEPT' => 'application/json'] : [])), $app);
    $field = static fn($key) => (new ReflectionProperty(Response::class, $key))->getValue($response);
    return ['status' => $field('status'), 'body' => $field('body'), 'headers' => $field('headers')];
}
function profile_check(Application $app, int $expected, string $identity = '1:1', bool $json = true): void
{
    $response = profile_request($app, [], 'GET', $json, ['HTTP_X_SITECRITTER_PROFILE' => $identity]);
    test_assert_same($expected, $response['status']);
    test_assert_same('no-store', $response['headers']['Cache-Control']);
    test_assert_same('application/json; charset=utf-8', $response['headers']['Content-Type']);
    test_assert_same(false, isset($response['headers']['Location']));
    $body = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
    if ($expected === 200) {
        test_assert_same(['ok' => true, 'identity' => '1:1', 'csrf' => 'profile-fixture-csrf'], $body);
    } else {
        test_assert_same(false, $body['ok']);
        test_assert_same([], array_diff(array_keys($body), ['ok', 'message']));
        foreach (['Original Business', 'Other Business', 'Owner 1', 'profile-fixture-csrf'] as $private) {
            test_assert_same(false, str_contains($response['body'], $private));
        }
    }
}
function profile_version(string $body): string
{
    test_assert_same(1, preg_match('/name="profile_version" value="([a-f0-9]{64})"/', $body, $match)); return $match[1];
}
function profile_submit(string $version, array $values = []): array
{
    return array_replace(['_csrf' => 'profile-fixture-csrf', 'profile_identity' => '1:1', 'profile_version' => $version,
        'full_name' => 'Updated Owner', 'company_name' => 'Updated Business'], $values);
}
function profile_names(PDO $pdo): array
{
    return [$pdo->query('SELECT id,name FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC), $pdo->query('SELECT id,name FROM customers ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)];
}

try {
    $app = new Application(['name' => 'Synthetic profile', 'url' => 'https://profile.invalid',
        'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
        'db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => (string) getenv('MIGRATION_TEST_USER'), 'pass' => (string) getenv('MIGRATION_TEST_PASSWORD'),
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]]);
    $app->router()->get('/account', [ProfileController::class, 'show']);
    $app->router()->post('/account', [ProfileController::class, 'save']);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) { $pdo->exec((string) file_get_contents($migration)); }
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin');
        INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Original Business','billing-one@example.invalid',NOW(),NOW()),(2,'Other Business','billing-two@example.invalid',NOW(),NOW())");
    $hash = password_hash('SYNTHETIC-PROFILE-UNCHANGED-CREDENTIAL', PASSWORD_DEFAULT);
    $insert = $pdo->prepare("INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(:id,:customer,:name,:email,:hash,NOW(),NOW())");
    foreach ([1 => 1, 2 => 1, 3 => 2] as $id => $customer) {
        $insert->execute(['id' => $id, 'customer' => $customer, 'name' => 'Owner ' . $id, 'email' => 'owner-' . $id . '@example.invalid', 'hash' => $hash]);
        $pdo->exec("INSERT INTO user_roles(user_id,role_id,created_at) VALUES($id,1,NOW())");
    }
    test_assert_same('/login', profile_request($app, [], 'GET')['headers']['Location']);
    $unchanged = profile_names($pdo);
    profile_check($app, 401);
    $_SESSION['auth_user_id'] = 1;
    profile_check($app, 403, '1:1', false);
    foreach (['', '1', '1:2', '2:1', '3:2', '1:1,2:1'] as $identity) {
        profile_check($app, 403, $identity);
    }
    $_SESSION['admin_customer_preview'] = ['customer_id' => 1];
    profile_check($app, 403);
    unset($_SESSION['admin_customer_preview']);
    // A support session is rejected by the router, before it reaches the profile controller.
    $_SESSION['customer_support_session'] = ['customer_id' => 1];
    $support = profile_request($app, [], 'GET', true, ['HTTP_X_SITECRITTER_PROFILE' => '1:1']);
    test_assert_same(403, $support['status']);
    test_assert_same('private, no-store, max-age=0', $support['headers']['Cache-Control']);
    test_assert_same('Customer support is no longer authorized. Open the admin panel again.', $support['body']);
    test_assert_same(false, isset($_SESSION['customer_support_session']));
    foreach ([2, 3] as $other) {
        $_SESSION['auth_user_id'] = $other;
        profile_check($app, 403);
    }
    $_SESSION['auth_user_id'] = 1;
    profile_check($app, 200);
    test_assert_same($unchanged, profile_names($pdo));
    $passed[] = 'Reconnection requires a direct session for both original user and customer and returns no profile data';
    $get = profile_request($app, [], 'GET'); test_assert_same(200, $get['status']); $version = profile_version($get['body']);
    test_assert_true(str_contains($get['body'], 'billing-one@example.invalid'));
    test_assert_same(false, str_contains($get['body'], 'billing-two@example.invalid'));
    $credentials = $pdo->query('SELECT id,email,password_hash,customer_id FROM users ORDER BY id')->fetchAll();
    $billings = $pdo->query('SELECT id,billing_email FROM customers ORDER BY id')->fetchAll();
    $response = profile_request($app, profile_submit($version, ['user_id' => 3, 'customer_id' => 2, 'email' => 'attacker@example.invalid', 'password' => 'PRIVATE-POST-SECRET', 'is_active' => 0]), 'POST', true);
    test_assert_same(200, $response['status']);
    test_assert_same('no-store', $response['headers']['Cache-Control']);
    test_assert_same('Accept', $response['headers']['Vary']);
    test_assert_same('application/json; charset=utf-8', $response['headers']['Content-Type']);
    $receipt = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
    $current = (new CustomerProfileService($app))->read(1, 1);
    test_assert_same(['ok' => true, 'message' => 'Account names saved.', 'profile' => ['identity' => '1:1', 'version' => $current['version'], 'full_name' => 'Updated Owner', 'company_name' => 'Updated Business']], $receipt);
    test_assert_true($version !== $receipt['profile']['version']);
    test_assert_same('Updated Owner', $pdo->query('SELECT name FROM users WHERE id=1')->fetchColumn());
    test_assert_same('Owner 2', $pdo->query('SELECT name FROM users WHERE id=2')->fetchColumn());
    test_assert_same('Other Business', $pdo->query('SELECT name FROM customers WHERE id=2')->fetchColumn());
    test_assert_same($credentials, $pdo->query('SELECT id,email,password_hash,customer_id FROM users ORDER BY id')->fetchAll());
    test_assert_same($billings, $pdo->query('SELECT id,billing_email FROM customers ORDER BY id')->fetchAll());
    $view = profile_request($app, [], 'GET')['body']; test_assert_true(str_contains($view, 'Updated Owner'));
    $auditCount = (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
    $retry = profile_request($app, profile_submit($version), 'POST', true);
    test_assert_same($receipt, json_decode($retry['body'], true, 512, JSON_THROW_ON_ERROR));
    test_assert_same('/account', profile_request($app, profile_submit($version))['headers']['Location']);
    test_assert_same($auditCount, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    test_assert_same(false, str_contains(serialize($_SESSION), 'PRIVATE-POST-SECRET'));
    $passed[] = 'Real authorized profile GET and POST update only own personal/shared business names with immutable credentials and idempotent retry';
    $passed[] = 'Inline JSON acknowledgements contain only own names identity and committed revision; no-store receipt and lost-response retry retain the same revision';

    $version = profile_version(profile_request($app, [], 'GET')['body']); $before = profile_names($pdo);
    $response = profile_request($app, profile_submit($version, ['full_name' => '<script>draft</script>', 'company_name' => '', 'arbitrary_secret' => 'PRIVATE-POST-SECRET']));
    test_assert_same(422, $response['status']); test_assert_true(str_contains($response['body'], '&lt;script&gt;draft&lt;/script&gt;'));
    test_assert_same(false, str_contains($response['body'], '<script>draft</script>')); test_assert_same($version, profile_version($response['body']));
    foreach ([str_repeat('x', 1021), ['nested'], "bad\0name", "\xff"] as $bad) { test_assert_same(422, profile_request($app, profile_submit($version, ['full_name' => $bad]))['status']); }
    foreach (['', ['bad'], str_repeat('0', 63)] as $bad) { test_assert_same(422, profile_request($app, profile_submit($version, ['profile_version' => $bad]))['status']); }
    test_assert_same($before, profile_names($pdo));
    test_assert_same(false, str_contains(serialize($_SESSION), 'draft')); test_assert_same(false, str_contains(serialize($_SESSION), 'PRIVATE-POST-SECRET'));
    $invalidJson = profile_request($app, profile_submit($version, ['full_name' => 'Draft', 'company_name' => '']), 'POST', true);
    test_assert_same(422, $invalidJson['status']);
    $invalidBody = json_decode($invalidJson['body'], true, 512, JSON_THROW_ON_ERROR);
    test_assert_same(false, $invalidBody['ok']); test_assert_true(isset($invalidBody['errors']['company_name']));
    test_assert_same(false, isset($invalidBody['profile'])); test_assert_same(false, isset($invalidBody['current']));
    $passed[] = 'Field errors preserve bounded escaped edits and original version inline without session retention or writes';

    $peer = new CustomerProfileService($app); $other = $peer->read(2, 1);
    $peer->save(2, 1, CustomerProfileInput::fromArray(['full_name' => 'Owner 2', 'company_name' => 'Changed by coworker']), $other['version']);
    $invalid = profile_request($app, profile_submit($version, ['company_name' => '']));
    test_assert_same($version, profile_version($invalid['body']));
    $conflict = profile_request($app, profile_submit(profile_version($invalid['body']), ['full_name' => 'My tab edit', 'company_name' => 'My business edit']));
    test_assert_same(409, $conflict['status']); test_assert_true(str_contains($conflict['body'], 'Changed by coworker')); test_assert_true(str_contains($conflict['body'], 'My tab edit'));
    test_assert_same('Changed by coworker', $pdo->query('SELECT name FROM customers WHERE id=1')->fetchColumn());
    $jsonConflict = profile_request($app, profile_submit($version, ['full_name' => 'My tab edit', 'company_name' => 'My business edit']), 'POST', true);
    test_assert_same(409, $jsonConflict['status']);
    $comparison = json_decode($jsonConflict['body'], true, 512, JSON_THROW_ON_ERROR)['current'];
    test_assert_same(['identity', 'version', 'full_name', 'company_name'], array_keys($comparison));
    test_assert_same('1:1', $comparison['identity']); test_assert_same('Changed by coworker', $comparison['company_name']);
    test_assert_same(profile_version($conflict['body']), $comparison['version']);
    $response = profile_request($app, profile_submit(profile_version($conflict['body']), ['full_name' => 'My tab edit', 'company_name' => 'My business edit']));
    test_assert_same('/account', $response['headers']['Location']);
    test_assert_same('My tab edit', $pdo->query('SELECT name FROM users WHERE id=1')->fetchColumn());
    $passed[] = 'Two users/tabs cannot silently overwrite shared account changes even after validation failure; explicit comparison and retry succeeds';

    $version = profile_version(profile_request($app, [], 'GET')['body']); $before = profile_names($pdo);
    $pdo->beginTransaction();
    $pdo->exec("UPDATE customers SET name='Unrelated pending transaction' WHERE id=2");
    test_assert_throws(static fn() => $peer->save(1, 1, CustomerProfileInput::fromArray(['full_name' => 'Retained', 'company_name' => 'Retained']), $version), RuntimeException::class, 'ambient');
    test_assert_same(true, $pdo->inTransaction());
    test_assert_same('Unrelated pending transaction', $pdo->query('SELECT name FROM customers WHERE id=2')->fetchColumn());
    $pdo->rollBack();
    foreach (['users', 'audit_logs'] as $table) {
        $event = $table === 'users' ? 'UPDATE' : 'INSERT';
        $pdo->exec("CREATE TRIGGER profile_reject BEFORE $event ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='PRIVATE-POST-SECRET database rejection'");
        $response = profile_request($app, profile_submit($version, ['full_name' => 'Retained <b>Owner</b>', 'company_name' => 'Retained Business']));
        test_assert_same(503, $response['status']); test_assert_true(str_contains($response['body'], 'Retained &lt;b&gt;Owner&lt;/b&gt;'));
        test_assert_same(false, str_contains($response['body'], 'PRIVATE-POST-SECRET')); test_assert_same($version, profile_version($response['body']));
        test_assert_same($before, profile_names($pdo)); test_assert_same(false, $pdo->inTransaction());
        $failedJson = profile_request($app, profile_submit($version, ['full_name' => 'Unconfirmed Owner', 'company_name' => 'Unconfirmed Business']), 'POST', true);
        test_assert_same(503, $failedJson['status']); test_assert_same(false, str_contains($failedJson['body'], 'PRIVATE-POST-SECRET'));
        test_assert_same(false, isset(json_decode($failedJson['body'], true)['profile']));
        test_assert_same($before, profile_names($pdo)); test_assert_same(false, $pdo->inTransaction());
        $pdo->exec('DROP TRIGGER profile_reject');
    }
    $passed[] = 'User-write and late-audit failures roll back both names and preserve escaped drafts with generic errors and unchanged stale version';

    $before = profile_names($pdo);
    foreach ([['_csrf' => ''], ['_csrf' => ['bad']], ['profile_identity' => '3:2']] as $invalid) {
        $response = profile_request($app, profile_submit($version, $invalid));
        test_assert_true(in_array($response['status'], [302, 403], true)); test_assert_same($before, profile_names($pdo));
        test_assert_same(false, str_contains($response['body'], 'Updated Owner'));
        $jsonResponse = profile_request($app, profile_submit($version, $invalid), 'POST', true);
        test_assert_same(isset($invalid['profile_identity']) ? 403 : 419, $jsonResponse['status']);
        test_assert_same(false, isset($jsonResponse['headers']['Location'])); test_assert_same($before, profile_names($pdo));
    }
    test_assert_throws(static fn() => $peer->save(1, 2, CustomerProfileInput::fromArray(['full_name' => 'Foreign', 'company_name' => 'Foreign']), $version), ProfileAccessDenied::class);
    $app->auth()->user(); $pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
    test_assert_same('/login', profile_request($app, profile_submit($version))['headers']['Location']);
    test_assert_same(401, profile_request($app, profile_submit($version), 'POST', true)['status']);
    profile_check($app, 401);
    $pdo->exec('UPDATE users SET is_active=1 WHERE id=1'); $_SESSION['auth_user_id'] = 1;
    $pdo->exec("UPDATE customers SET status='suspended' WHERE id=1"); test_assert_same(403, profile_request($app, profile_submit($version))['status']);
    profile_check($app, 403);
    $pdo->exec("UPDATE customers SET status='active' WHERE id=1; DELETE FROM user_roles WHERE user_id=1"); test_assert_same(403, profile_request($app, profile_submit($version))['status']);
    profile_check($app, 403);
    $pdo->exec('INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,2,NOW())'); test_assert_same('/admin', profile_request($app, profile_submit($version))['headers']['Location']);
    test_assert_same(403, profile_request($app, profile_submit($version), 'POST', true)['status']);
    test_assert_same($before, profile_names($pdo));
    profile_check($app, 403);
    $passed[] = 'CSRF malformed scope revoked activation suspended customer removed role and cross-tenant service calls cannot update or recover unauthorized drafts';

    test_assert_same(42, $_SESSION['unrelated_cart']);
    test_assert_same(false, isset($_SESSION['_old_input']));
    $audit = json_encode($pdo->query('SELECT context_json FROM audit_logs')->fetchAll(), JSON_THROW_ON_ERROR);
    foreach (['PRIVATE-POST-SECRET', 'Retained', 'My business edit', 'password'] as $private) { test_assert_same(false, str_contains($audit, $private)); }
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $passed[] = 'Profile workflow retains no draft or credential session data and emits only value-free audit without communications or provider jobs';

    require __DIR__ . '/account-review-cases.php';
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
foreach ($passed as $message) { echo '[PASS] ' . $message . PHP_EOL; }
echo 'Passed: ' . count($passed) . '; Failed: 0' . PHP_EOL;
