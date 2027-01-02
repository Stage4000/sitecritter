<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Controllers\AuthController;
use App\Http\Request;
use App\Http\Response;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$private = 'SYNTHETIC-AUTH-PRIVATE-PASSWORD';
$root = sys_get_temp_dir() . '/sitecritter-real-auth-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
mkdir($root . '/sessions', 0700);
// Real PHP session persistence, confined to this disposable test directory.
session_save_path($root . '/sessions');
session_id('synthetic-auth-' . bin2hex(random_bytes(8)));
session_start();
$_SESSION = ['_csrf_token' => 'synthetic-auth-csrf', 'unrelated_cart' => 42];
$sessionFile = $root . '/sessions/sess_' . session_id();
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_auth_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$passed = [];

function real_auth_request(Application $app, string $path, array $input = [], string $method = 'POST'): array
{
    $url = parse_url($path); parse_str($url['query'] ?? '', $query);
    $_SERVER['REQUEST_URI'] = $path;
    $response = $app->router()->dispatch(new Request($method, $url['path'], $query, $input, '', ['REMOTE_ADDR' => '192.0.2.88']), $app);
    $field = static fn(string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);
    return ['body' => $field('body'), 'headers' => $field('headers'), 'status' => $field('status')];
}

function real_auth_private_session(string $sessionFile, string $private): void
{
    test_assert_same(false, str_contains(serialize($_SESSION), $private));
    test_assert_same(42, $_SESSION['unrelated_cart']);
    session_write_close();
    test_assert_same(false, str_contains((string) file_get_contents($sessionFile), $private));
    session_start();
}

try {
    $app = new Application(['name' => 'Synthetic auth', 'url' => 'https://fixture.invalid',
        'paths' => ['views' => dirname(__DIR__, 2) . '/views', 'storage' => $root],
        'db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'security' => ['auth_rate_limit' => ['login_attempts' => 10, 'register_attempts' => 10]]], new Tests\Support\BuilderOfferRuntime());
    foreach (['/login' => ['showLogin', 'login'], '/register' => ['showRegister', 'register']] as $path => [$get, $post]) {
        $app->router()->get($path, [AuthController::class, $get]);
        $app->router()->post($path, [AuthController::class, $post]);
    }
    $app->router()->post('/logout', [AuthController::class, 'logout']);
    $app->router()->get('/catalog', [App\Controllers\CustomerController::class, 'catalog']);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO roles(name) VALUES('customer'),('admin')");
    $pdo->exec("INSERT INTO products(id,name,description,service_type,is_active,created_at,updated_at) VALUES
        (50,'Synthetic Hosting','Fixture','website_hosting',1,NOW(),NOW()),(51,'Synthetic Email','Fixture','email_service',1,NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,storage_gb,email_accounts,builder_enabled,is_active,created_at,updated_at) VALUES
        (501,50,'Signup plan','12.00','USD',10,0,1,1,NOW(),NOW()),(502,51,'Email add-on','2.00','USD',1,5,0,1,NOW(),NOW())");
    require_once __DIR__ . '/dev-registration-window.php';
    $window = ['APP_URL' => 'https://test.sitecritter.com', 'DB_DSN' => $dsn . ';dbname=' . $database,
        'DB_USER' => $user, 'DB_PASS' => $password];
    check_registration_window($window, static function () use ($app): void {
        // Even a request that reaches the app may leave the counters unchanged.
        test_assert_same(200, real_auth_request($app, '/register', [], 'GET')['status']);
        test_assert_same('/register', real_auth_request($app, '/register', [])['headers']['Location']);
    }, 0);
    check_registration_window(['APP_URL' => 'https://test.sitecritter.com.invalid'] + $window, null, 2);
    check_registration_window(['DB_DSN' => $dsn . ';dbname=' . $database . '_absent'] + $window, null, 2);
    check_registration_window($window, static function (): void {}, 2, '');
    check_registration_window($window, static function (): void {}, 2, "wrong\n");
    $passed[] = 'Registration observation reports no change without claiming edge protection, and refuses wrong hosts, missing databases and interrupted windows';

    $input = ['_csrf' => 'synthetic-auth-csrf', 'company_name' => 'Synthetic business', 'full_name' => 'Owner <script>private</script>',
        'email' => 'OWNER@EXAMPLE.INVALID', 'password' => $private, 'password_confirmation' => $private, 'arbitrary_secret' => $private];

    $response = real_auth_request($app, '/register', $input);
    test_assert_same('/register', $response['headers']['Location']);
    foreach (['users', 'customers', 'user_roles', 'audit_logs'] as $table) {
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
    }
    test_assert_same(false, $app->auth()->check());
    real_auth_private_session($sessionFile, $private);
    $view = real_auth_request($app, '/register', [], 'GET')['body'];
    test_assert_same(false, str_contains($view, '<script>private</script>'));
    test_assert_true(str_contains($view, '&lt;script&gt;private&lt;/script&gt;'));
    test_assert_same(false, str_contains($view, $private));
    $passed[] = 'Signup rejects markup before account creation and returns only an escaped, editable name';

    $input['full_name'] = 'Élodie “Jo” O’Neill & 李';
    check_registration_window($window, static function () use ($app, $input): void {
        $response = real_auth_request($app, '/register', $input);
        test_assert_same('/catalog', $response['headers']['Location']);
    }, 3);
    test_assert_same($input['full_name'], $pdo->query('SELECT name FROM users')->fetchColumn());
    test_assert_same(false, isset($_SESSION['_old_input']));
    test_assert_true($app->auth()->check());
    test_assert_same(true, $app->auth()->hasRole('customer'));
    $hash = $pdo->query('SELECT password_hash FROM users')->fetchColumn();
    test_assert_true(is_string($hash) && password_verify($private, $hash) && $hash !== $private);
    real_auth_private_session($sessionFile, $private);
    $passed[] = 'Real MariaDB signup creates a hashed credential customer role and authenticated session without retaining the password';

    real_auth_request($app, '/logout', ['_csrf' => 'synthetic-auth-csrf']);
    test_assert_same(false, $app->auth()->check());
    $response = real_auth_request($app, '/register', $input);
    test_assert_same('/register', $response['headers']['Location']);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn());
    real_auth_private_session($sessionFile, $private);
    $view = real_auth_request($app, '/register', [], 'GET')['body'];
    test_assert_same(false, str_contains($view, $input['full_name']));
    test_assert_true(str_contains($view, 'Élodie “Jo” O’Neill &amp; 李'));
    test_assert_true(str_contains($view, 'An account with that email already exists.'));
    test_assert_same(false, str_contains($view, $private));
    $passed[] = 'Duplicate registration preserves escaped identity fields and useful errors without duplicate accounts or session secrets';

    $pdo->exec("CREATE TRIGGER reject_auth_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC-AUTH-PRIVATE-PASSWORD backend rejection'");
    // Allocated account IDs still advance when an audit failure rolls the rows back.
    check_registration_window($window, static function () use ($app, $input): void {
        $response = real_auth_request($app, '/register', array_replace($input, ['email' => 'another@example.invalid']));
        test_assert_same('/register', $response['headers']['Location']);
    }, 3);
    test_assert_same(false, $pdo->inTransaction());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn());
    test_assert_same(false, isset($_SESSION['auth_user_id']));
    real_auth_private_session($sessionFile, $private);
    $view = real_auth_request($app, '/register', [], 'GET')['body'];
    test_assert_true(str_contains($view, 'Account creation could not be confirmed.'));
    test_assert_same(false, str_contains($view, $private));
    $pdo->exec('DROP TRIGGER reject_auth_audit');
    $passed[] = 'Late signup failure rolls back customer user and role writes and redacts backend errors from persisted session and rendered output';

    real_auth_request($app, '/login', ['_csrf' => 'synthetic-auth-csrf', 'email' => 'owner@example.invalid', 'password' => 'wrong-' . $private]);
    test_assert_same(false, $app->auth()->check());
    test_assert_same(['email' => 'owner@example.invalid'], $_SESSION['_old_input']);
    real_auth_private_session($sessionFile, $private);
    $response = real_auth_request($app, '/login', ['_csrf' => 'synthetic-auth-csrf', 'email' => 'OWNER@EXAMPLE.INVALID', 'password' => $private]);
    test_assert_same('/dashboard', $response['headers']['Location']);
    test_assert_true($app->auth()->check());
    test_assert_same(false, isset($_SESSION['_old_input']));
    real_auth_request($app, '/logout', ['_csrf' => 'wrong']);
    test_assert_true($app->auth()->check());
    $messages = consume_flashes();
    test_assert_true(str_contains(serialize($messages), 'Sign out could not be completed.'));
    test_assert_same(false, str_contains(serialize($messages), 'You have been signed out.'));
    remember_input(['email' => 'another-tab@example.invalid']);
    real_auth_request($app, '/logout', ['_csrf' => 'synthetic-auth-csrf']);
    test_assert_same(false, isset($_SESSION['auth_user_id']));
    test_assert_same(false, isset($_SESSION['_old_input']));
    real_auth_private_session($sessionFile, $private);
    foreach (glob($root . '/rate-limits/*.json') ?: [] as $file) {
        test_assert_same(false, str_contains((string) file_get_contents($file), $private));
    }
    test_assert_same(false, str_contains(json_encode($pdo->query('SELECT * FROM audit_logs')->fetchAll(), JSON_THROW_ON_ERROR), $private));
    $passed[] = 'Wrong-password retry real password verification and logout preserve unrelated session state without password persistence or log exposure';

    $view = real_auth_request($app, '/register?plan=501', [], 'GET')['body'];
    test_assert_true(str_contains($view, 'name="plan" value="501"'));
    test_assert_true(str_contains($view, '/login?plan=501'));
    test_assert_true(str_contains($view, 'Signup plan'));
    $selected = array_replace($input, ['plan' => '501']);
    test_assert_same('/register?plan=501', real_auth_request($app, '/register', array_replace($selected, ['password' => 'short']))['headers']['Location']);
    test_assert_same('/register?plan=501', real_auth_request($app, '/register', $selected)['headers']['Location']);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
    test_assert_same('/login?plan=501', real_auth_request($app, '/login', ['_csrf'=>'synthetic-auth-csrf','plan'=>'501','email'=>'owner@example.invalid','password'=>'wrong'])['headers']['Location']);
    $response = real_auth_request($app, '/login', ['_csrf'=>'synthetic-auth-csrf','plan'=>'501','email'=>'owner@example.invalid','password'=>$private,'return_to'=>'https://evil.example']);
    test_assert_same('/catalog?plan=501#plan-501', $response['headers']['Location']);
    real_auth_request($app, '/logout', ['_csrf'=>'synthetic-auth-csrf']);
    $response = real_auth_request($app, '/register', array_replace($selected, ['email'=>'selected@example.invalid']));
    test_assert_same('/catalog?plan=501#plan-501', $response['headers']['Location']);
    test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
    real_auth_private_session($sessionFile, $private);
    foreach (['services','invoices','jobs'] as $table) { test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn()); }
    $passed[] = 'Real signup and existing-customer login preserve a bounded plan hint through validation and duplicate retries without creating orders services jobs or retaining secrets';

    $pdo->exec("UPDATE plans SET price_monthly='17.75' WHERE id=501");
    $view = real_auth_request($app, '/catalog?plan=501', [], 'GET')['body'];
    test_assert_same(1, preg_match('~<article\b[^>]*\bid="plan-501"[^>]*\sdata-signup-choice(?=\s|>)~', $view));
    test_assert_true(str_contains($view, '$17.75'));
    test_assert_same(false, str_contains($view, '$12.00'));
    $pdo->exec('UPDATE plans SET is_active=0 WHERE id=501');
    $view = real_auth_request($app, '/catalog?plan=501', [], 'GET')['body'];
    test_assert_true(str_contains($view, 'Your earlier plan choice is no longer available.'));
    test_assert_same(0, preg_match('~<article\b[^>]*\sdata-signup-choice(?=\s|>)~', $view));
    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    test_assert_same('/catalog?plan=501#plan-501', real_auth_request($app, '/register?plan=501', [], 'GET')['headers']['Location']);
    test_assert_same('/catalog?plan=501#plan-501', real_auth_request($app, '/register', array_replace($selected, ['email'=>'stale-tab@example.invalid']))['headers']['Location']);
    test_assert_same($count, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
    real_auth_request($app, '/logout', ['_csrf'=>'synthetic-auth-csrf']);
    foreach (['501','502','999'] as $id) {
        $view = real_auth_request($app, '/register?plan=' . $id, [], 'GET')['body'];
        test_assert_true(str_contains($view, 'That plan can’t be confirmed right now.'));
    }
    foreach (['plan[]=501','plan=001','plan=https%3A%2F%2Fevil.example'] as $query) {
        $view = real_auth_request($app, '/register?' . $query, [], 'GET')['body'];
        test_assert_same(false, str_contains($view, 'name="plan"'));
    }
    foreach (['services','invoices','jobs'] as $table) { test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn()); }
    real_auth_private_session($sessionFile, $private);
    check_registration_window($window, static function () use ($app): void {
        $app->audit()->log(null, 'unrelated.event', 'fixture', null);
    }, 0);
    check_registration_window($window, static function () use ($app): void {
        $app->audit()->log(null, 'customer.registered', 'customer', null);
    }, 3);
    check_observation_isolation($app, $window);
    $passed[] = 'Read-only development observations exclude pending writes and see new commits between reads';
    $pdo->exec('RENAME TABLE user_roles TO unavailable_roles');
    try {
        check_registration_window($window, null, 2);
    } finally {
        $pdo->exec('RENAME TABLE unavailable_roles TO user_roles');
    }
    $passed[] = 'Registration window distinguishes signup audit changes from other events and refuses an incomplete schema';
    $passed[] = 'Current MariaDB catalog governs signup review after price changes or withdrawal and refuses retired email unknown structured and redirect-shaped hints without automatic ordering';
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
        else { unlink($entry->getPathname()); }
    }
    rmdir($root);
}
foreach ($passed as $message) { echo '[PASS] ' . $message . PHP_EOL; }
echo 'Passed: ' . count($passed) . '; Failed: 0' . PHP_EOL;
