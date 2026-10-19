<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

// Explicit opt-in: this suite creates and drops only randomly named fixture databases.
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '') {
    fwrite(STDERR, "Set MIGRATION_TEST_ALLOW_CREATE=1 and MIGRATION_TEST_DSN for a disposable MySQL/MariaDB server.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sourceRoot = dirname(__DIR__, 2);

function migration_fixture(PDO $server, string $dsn, string $user, string $password, string $sourceRoot, callable $test): void
{
    $database = 'sitecritter_migration_test_' . bin2hex(random_bytes(6));
    $root = sys_get_temp_dir() . '/' . $database;
    mkdir($root . '/bin', 0700, true);
    mkdir($root . '/bootstrap', 0700);
    mkdir($root . '/migrations', 0700);
    copy($sourceRoot . '/bin/migrate.php', $root . '/bin/migrate.php');
    $server->exec('CREATE DATABASE `' . $database . '`');
    try {
        $config = ['db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
            'paths' => ['migrations' => $root . '/migrations']];
        file_put_contents($root . '/bootstrap/app.php', '<?php require ' . var_export($sourceRoot . '/tests/bootstrap.php', true)
            . '; return new App\\Application(' . var_export($config, true) . ');');
        $pdo = new PDO($config['db']['dsn'], $user, $password, $config['db']['options']);
        $test($root, $pdo);
    } finally {
        $server->exec('DROP DATABASE `' . $database . '`');
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

/** @return array{int, string} */
function run_migration_cli(string $root): array
{
    $command = [PHP_BINARY];
    if (PHP_OS_FAMILY === 'Windows') { $command = array_merge($command, ['-d', 'extension=pdo_mysql']); }
    $command = array_merge($command, ['-d', 'session.save_path=' . $root, $root . '/bin/migrate.php']);
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    test_assert_true(is_resource($process), 'Could not launch migration CLI.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), $output . $error];
}

$tests = [
    'fresh MariaDB install applies every repository migration and repeat execution is a no-op' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function ($root, $pdo) use ($sourceRoot): void {
            $files = glob($sourceRoot . '/migrations/*.sql');
            foreach ($files as $file) { copy($file, $root . '/migrations/' . basename($file)); }
            [$status, $output] = run_migration_cli($root);
            test_assert_same(0, $status, $output);
            test_assert_same(count($files), (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn());
            test_assert_true(str_contains($output, 'Migrations complete.'));
            $ledger = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll();
            [$status, $output] = run_migration_cli($root);
            test_assert_same(0, $status, $output);
            test_assert_same($ledger, $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll());
            test_assert_true(!str_contains($output, 'Applied migration:'));
        });
    },
    'partial DDL failure reports original SQL error and filename without claiming rollback or running later files' => static function () use ($server, $dsn, $user, $password, $sourceRoot): void {
        migration_fixture($server, $dsn, $user, $password, $sourceRoot, static function ($root, $pdo): void {
            file_put_contents($root . '/migrations/001_prior.sql', 'CREATE TABLE fixture_prior (id INT PRIMARY KEY);');
            file_put_contents($root . '/migrations/002_partial.sql', 'CREATE TABLE fixture_partial (id INT PRIMARY KEY); INSERT INTO fixture_missing VALUES (1);');
            file_put_contents($root . '/migrations/003_after.sql', 'CREATE TABLE fixture_after (id INT PRIMARY KEY);');
            [$status, $output] = run_migration_cli($root);
            test_assert_true($status !== 0, 'Failed migration must exit nonzero.');
            test_assert_true(str_contains($output, '002_partial.sql'), $output);
            test_assert_true(str_contains($output, 'SQLSTATE') && str_contains($output, 'fixture_missing'), $output);
            test_assert_true(str_contains($output, 'may already be applied') && str_contains($output, 'no rollback'), $output);
            test_assert_true(!str_contains($output, 'There is no active transaction'), $output);
            test_assert_true(!str_contains($output, 'Migrations complete.'), $output);
            test_assert_same(['001_prior.sql'], $pdo->query('SELECT migration FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
            test_assert_same(['fixture_partial', 'fixture_prior', 'migrations'], $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        });
    },
];
$failed = 0;
foreach ($tests as $name => $test) {
    try { $test(); echo '[PASS] ' . $name . PHP_EOL; }
    catch (Throwable $e) { ++$failed; echo '[FAIL] ' . $name . ': ' . $e->getMessage() . PHP_EOL; }
}
echo 'Passed: ' . (count($tests) - $failed) . '; Failed: ' . $failed . PHP_EOL;
exit($failed > 0 ? 1 : 0);
