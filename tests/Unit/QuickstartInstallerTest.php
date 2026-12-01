<?php

declare(strict_types=1);
use App\Installer\InitialAdmin;
use App\Installer\InstallerRenderer;

// Isolated SQLite fixture; only INSERT IGNORE syntax is adapted, never real server state.
class QuickstartFixturePdo extends PDO
{
    public function exec(string $statement): int|false
    {
        return parent::exec(str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $statement));
    }
}
function quickstartFixture(): PDO
{
    $pdo = new QuickstartFixturePdo('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-01-01 00:00:00');
    $pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, billing_email TEXT, status TEXT, created_at TEXT, updated_at TEXT);
        CREATE TABLE platform_owner (singleton INTEGER PRIMARY KEY, user_id INTEGER, bound_at TEXT);
        INSERT INTO platform_owner VALUES (1,NULL,NULL);
        CREATE TABLE users (id INTEGER PRIMARY KEY, customer_id INTEGER, name TEXT, email TEXT UNIQUE, password_hash TEXT, is_active INTEGER, created_at TEXT, updated_at TEXT);
        CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT UNIQUE);
        CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER, created_at TEXT, UNIQUE(user_id,role_id));');
    return $pdo;
}
return [
    'quickstart administrator is atomic and existing accounts cannot be reset' => static function (): void {
        $pdo = quickstartFixture();
        $identity = ['email'=>'admin@example.test','password_hash'=>InitialAdmin::hash('Synthetic account test!')];
        InitialAdmin::create($pdo, $identity);
        test_assert_same(1, (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
        test_assert_same(2, (int)$pdo->query('SELECT COUNT(*) FROM user_roles')->fetchColumn());
        test_assert_same(1, (int)$pdo->query('SELECT user_id FROM platform_owner WHERE singleton=1')->fetchColumn());
        test_assert_same($identity['password_hash'], $pdo->query('SELECT password_hash FROM users')->fetchColumn());
        test_assert_throws(static fn () => InitialAdmin::create($pdo, $identity), RuntimeException::class, 'already exist');
        test_assert_same(1, (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn());
        $broken = quickstartFixture();
        $broken->exec("CREATE TRIGGER fail_role BEFORE INSERT ON user_roles BEGIN SELECT RAISE(ABORT,'synthetic failure'); END");
        test_assert_throws(static fn () => InitialAdmin::create($broken, $identity), PDOException::class);
        test_assert_same(0, (int)$broken->query('SELECT COUNT(*) FROM users')->fetchColumn());
        test_assert_same(0, (int)$broken->query('SELECT COUNT(*) FROM customers')->fetchColumn());
        test_assert_same(null, $broken->query('SELECT user_id FROM platform_owner WHERE singleton=1')->fetchColumn());
        test_assert_true(!$broken->inTransaction());
    },
    'initial account and roles roll back when the owner binding cannot be saved' => static function (): void {
        $pdo = quickstartFixture();
        $pdo->exec("CREATE TRIGGER reject_owner BEFORE UPDATE ON platform_owner BEGIN SELECT RAISE(ABORT,'synthetic owner storage failure'); END");
        $identity = ['email'=>'admin@example.test','password_hash'=>InitialAdmin::hash('Synthetic account test!')];
        test_assert_throws(static fn () => InitialAdmin::create($pdo, $identity), PDOException::class);
        foreach (['users','customers','roles','user_roles'] as $table) {
            test_assert_same(0, (int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
        }
        test_assert_same(null, $pdo->query('SELECT user_id FROM platform_owner WHERE singleton=1')->fetchColumn());
        test_assert_true(!$pdo->inTransaction());
    },
    'quickstart identity validates sign-in email and bounded password' => static function (): void {
        test_assert_same('admin@example.test', InitialAdmin::email(' Admin@Example.test '));
        foreach (['', 'admin', "a\nb@example.test", 'a b@example.test', str_repeat('x', 255).'@example.test'] as $bad) {
            test_assert_throws(static fn () => InitialAdmin::email($bad), RuntimeException::class);
        }
        foreach (['', 'short', str_repeat('x', 73), "some-long-secret\0"] as $bad) {
            test_assert_throws(static fn () => InitialAdmin::hash($bad), RuntimeException::class);
        }
        $password = 'Synthetic only passphrase!';
        $hash = InitialAdmin::hash($password);
        test_assert_true(password_verify($password, $hash));
        test_assert_true(!password_verify('different synthetic value', $hash));
        test_assert_true(!str_contains($hash, $password));
        $identity = InitialAdmin::identity(json_encode(['email'=>'admin@example.test', 'password_hash'=>$hash], JSON_THROW_ON_ERROR));
        test_assert_same($hash, $identity['password_hash']);
        test_assert_throws(static fn () => InitialAdmin::identity('{"email":"admin@example.test","password_hash":"plaintext"}'), RuntimeException::class);
        test_assert_throws(static fn () => InitialAdmin::identity(json_encode($identity + ['password'=>$password], JSON_THROW_ON_ERROR)), RuntimeException::class);
    },
    'quickstart rendering never persists seed credentials and binds panel locally' => static function (): void {
        $input = ['quickstart'=>true,'hostname'=>'localhost','app_url'=>'http://127.0.0.1:8080',
            'db_name'=>'sitecritter','db_user'=>'sitecritter','db_pass'=>'synthetic-db-secret',
            'mail_ip'=>'127.0.0.1','seed_admin_email'=>'admin@example.test'];
        $renderer = new InstallerRenderer();
        $env = $renderer->renderEnv($input);
        test_assert_true(!str_contains($env, 'SEED_'));
        test_assert_true(!str_contains($env, 'ChangeMe'));
        test_assert_true(str_contains($env, 'APP_URL="http://127.0.0.1:8080"'));
        $vhost = $renderer->renderApacheVhost($input);
        test_assert_true(str_contains($vhost, 'Listen 127.0.0.1:8080'));
        test_assert_true(str_contains($vhost, '<VirtualHost 127.0.0.1:8080>'));
        test_assert_true(!str_contains($vhost, '*:80'));
    },
    'quickstart source retains immutable fresh-host and recovery gates without demo seeds' => static function (): void {
        $script = file_get_contents(dirname(__DIR__,2).'/install/ubuntu-24.04/quickstart.sh');
        foreach (['set +x','umask 077','--check-quickstart','assert_fresh_installation',
            'read -r -s', 'unset password confirmation', '127.0.0.1:8080',
            'ss -H -ltn', 'initial-admin.json', 'INSTALLER_MIGRATION_MARKER',
            'check_quickstart_services', 'validate_configuration'] as $guard) {
            test_assert_true(str_contains($script,$guard), 'Missing guard: '.$guard);
        }
        test_assert_true(!str_contains($script, '/bin/seed.php'));
        test_assert_true(!str_contains($script, 'export password'));
        test_assert_true(!str_contains($script, 'ufw'));
        $cli = file_get_contents(dirname(__DIR__,2).'/bin/install-initial-admin.php');
        test_assert_true(str_contains($cli, "PHP_SAPI !== 'cli'"));
        test_assert_true(str_contains($cli, 'stream_get_contents(STDIN'));
        test_assert_true(!str_contains($cli, '$argv[2]'));
    },
];
