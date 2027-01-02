<?php

declare(strict_types=1);

use App\Installer\MigrationInventory;

require_once dirname(__DIR__) . '/bootstrap.php';

/** @return array{int,string,string} */
function migration_status_run(string $root, array $args = []): array
{
    $process = proc_open([PHP_BINARY, $root . '/bin/migration-status.php', ...$args],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    test_assert_true(is_resource($process), 'Could not launch migration status.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($process), $output, $error];
}

return ['read-only migration status reports pending, current, unknown and unavailable states' => static function (): void {
$root = sys_get_temp_dir() . '/sitecritter-migration-status-' . bin2hex(random_bytes(8));
mkdir($root . '/bin', 0700, true);
mkdir($root . '/bootstrap', 0700);
mkdir($root . '/migrations', 0700);
$database = $root . '/ledger.sqlite';
copy(dirname(__DIR__, 2) . '/bin/migration-status.php', $root . '/bin/migration-status.php');
$bootstrap = '<?php require_once ' . var_export(dirname(__DIR__, 2) . '/src/Installer/MigrationInventory.php', true)
    . '; return new class(' . var_export($database, true) . ', '
    . var_export($root . '/migrations', true) . ') {'
    . 'public function __construct(private string $database, private string $directory) {}'
    . 'public function config(string $key): string { if ($key !== "paths.migrations") { throw new RuntimeException(); } return $this->directory; }'
    . 'public function db(): object { return new class($this->database) {'
    . 'public function __construct(private string $database) {}'
    . 'public function pdo(): PDO { $pdo = new PDO("sqlite:" . $this->database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $pdo->exec("PRAGMA query_only = ON"); return $pdo; }'
    . '}; } };';
file_put_contents($root . '/bootstrap/app.php', $bootstrap);

try {
    file_put_contents($root . '/migrations/001_initial.sql', 'CREATE TABLE example (id INT);');
    file_put_contents($root . '/migrations/002_next.sql', 'ALTER TABLE example ADD COLUMN name TEXT;');
    [$code, $out, $error] = migration_status_run($root);
    test_assert_same(2, $code, 'Missing ledger must be unavailable, not an empty applied set.');
    test_assert_same('', $out);
    test_assert_true(str_contains($error, 'No migration was run.'));

    $pdo = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE migrations (migration TEXT NOT NULL); INSERT INTO migrations VALUES (\'001_initial.sql\')');
    $before = $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
    [$code, $out, $error] = migration_status_run($root);
    test_assert_same(3, $code, $error);
    $plan = json_decode($out, true, 16, JSON_THROW_ON_ERROR);
    test_assert_same('pending', $plan['status']);
    test_assert_same(1, $plan['applied_count']);
    test_assert_same(2, $plan['target_count']);
    test_assert_same([['name' => '002_next.sql', 'sha256' => hash_file('sha256', $root . '/migrations/002_next.sql')]], $plan['pending']);
    $digest = $plan['pending'][0]['sha256'];
    $read = static fn (): string => MigrationInventory::verifiedSql($root . '/migrations', '002_next.sql', $digest);
    $sql = $read();
    file_put_contents($root . '/migrations/002_next.sql', str_replace('name', 'note', $sql));
    test_assert_throws($read, RuntimeException::class, 'Migration changed after inventory.');
    file_put_contents($root . '/migrations/002_next.sql', $sql);
    test_assert_same([], $plan['unknown_applied']);
    test_assert_same($before, $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN));
    test_assert_same(['migrations'], $pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN));

    $pdo->exec("INSERT INTO migrations VALUES ('002_next.sql')");
    [$code, $out, $error] = migration_status_run($root);
    test_assert_same(0, $code, $error);
    test_assert_same('current', json_decode($out, true, 16, JSON_THROW_ON_ERROR)['status']);

    symlink($root . '/migrations/002_next.sql', $root . '/migrations/003_symlink.sql');
    [$code, $out, $error] = migration_status_run($root);
    test_assert_same(2, $code); test_assert_same('', $out);
    unlink($root . '/migrations/003_symlink.sql');

    $pdo->exec("INSERT INTO migrations VALUES ('099_unknown.sql')");
    [$code, $out, $error] = migration_status_run($root);
    test_assert_same(1, $code, $error);
    $blocked = json_decode($out, true, 16, JSON_THROW_ON_ERROR);
    test_assert_same('blocked_unknown_applied', $blocked['status']);
    test_assert_same(['099_unknown.sql'], $blocked['unknown_applied']);
    test_assert_same([], $blocked['pending']);

    file_put_contents($root . '/migrations/unexpected.txt', 'unexpected');
    [$code, $out, $error] = migration_status_run($root);
    test_assert_same(2, $code); test_assert_same('', $out);
    test_assert_true(!str_contains($error, 'unexpected.txt'), 'Private paths must not enter CLI errors.');
    unlink($root . '/migrations/unexpected.txt');
    [$code, $out, $error] = migration_status_run($root, ['--apply']);
    test_assert_same(2, $code); test_assert_same('', $out);
    test_assert_true(str_contains($error, 'Usage:'));
    test_assert_same(['001_initial.sql', '002_next.sql', '099_unknown.sql'],
        $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN));
} finally {
    foreach (glob($root . '/migrations/*') ?: [] as $file) { unlink($file); }
    foreach (['bin/migration-status.php', 'bootstrap/app.php', 'ledger.sqlite'] as $file) {
        if (is_file($root . '/' . $file)) { unlink($root . '/' . $file); }
    }
    rmdir($root . '/migrations'); rmdir($root . '/bin'); rmdir($root . '/bootstrap'); rmdir($root);
}
}];
