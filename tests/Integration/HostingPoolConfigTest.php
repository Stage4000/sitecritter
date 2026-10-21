<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER'); $password = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_pool_test_' . bin2hex(random_bytes(8));
$root = sys_get_temp_dir() . '/' . $database;
mkdir($root . '/bin', 0700, true); mkdir($root . '/bootstrap', 0700); mkdir($root . '/sites', 0700);
$source = dirname(__DIR__, 2);
copy($source . '/bin/hosting-pool-config.php', $root . '/bin/hosting-pool-config.php');
test_assert_same(hash_file('sha256', $source . '/bin/hosting-pool-config.php'), hash_file('sha256', $root . '/bin/hosting-pool-config.php'));
$server->exec('CREATE DATABASE `' . $database . '`');

function pool_cli_state(PDO $pdo, string $root): array
{
    $state = [];
    foreach (['services','websites','jobs','audit_logs','service_events'] as $table) {
        $state[$table] = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($entries as $entry) {
        $path = $entry->getPathname();
        $state['files'][$path] = [$entry->getPerms(), $entry->isLink() ? readlink($path) : ($entry->isFile() ? hash_file('sha256', $path) : 'directory')];
    }
    return $state;
}
function pool_cli(PDO $pdo, string $root, array $arguments): array
{
    $before = pool_cli_state($pdo, $root);
    $process = proc_open(array_merge([PHP_BINARY, $root . '/bin/hosting-pool-config.php'], $arguments), [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes,
        null, array_merge(getenv(), ['SYNTHETIC_POOL_SECRET' => 'SYNTHETIC-POOL-PRIVATE-MARKER']));
    test_assert_true(is_resource($process)); fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    $status = proc_close($process);
    test_assert_same($before, pool_cli_state($pdo, $root));
    test_assert_same(false, str_contains($output . $error, 'SYNTHETIC-POOL-PRIVATE-MARKER'));
    return [$status, $output, $error];
}

try {
    $config = ['db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'paths' => ['sites' => $root . '/sites']];
    file_put_contents($root . '/bootstrap/app.php', '<?php require ' . var_export($source . '/tests/bootstrap.php', true)
        . '; return new App\\Application(' . var_export($config, true) . ');');
    $app = new App\Application($config); $pdo = $app->db()->pdo();
    foreach (glob($source . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic one','one@example.invalid',NOW(),NOW()),(2,'Synthetic two','two@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Synthetic plan',19.99,NOW(),NOW())");
    foreach ([1, 2] as $id) {
        mkdir($root . '/sites/service-' . $id . '/public', 0700, true);
        mkdir($root . '/sites/service-' . $id . '/data', 0700);
        file_put_contents($root . '/sites/service-' . $id . '/public/index.php', '<?php /* synthetic customer file: never executed */');
        $pdo->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES($id,$id,1,'Synthetic hosting','website_hosting','suspended','current',NOW(),NOW())");
        $insert = $pdo->prepare("INSERT INTO websites(service_id,name,site_path,created_at,updated_at) VALUES(:id,'Synthetic website',:path,NOW(),NOW())");
        $insert->execute(['id' => $id, 'path' => $root . '/sites/service-' . $id . '/public']);
    }
    foreach ([1, 2] as $id) {
        [$status, $output, $error] = pool_cli($pdo, $root, [(string) $id, (string) $id]);
        test_assert_same(0, $status, $error); test_assert_same('', $error);
        $parsed = parse_ini_string($output, true, INI_SCANNER_RAW); test_assert_true(is_array($parsed));
        test_assert_same($root . '/sites/service-' . $id, $parsed['sitecritter_' . $id]['chroot']);
        test_assert_same('scsite_' . $id, $parsed['sitecritter_' . $id]['user']);
        test_assert_same('yes', $parsed['sitecritter_' . $id]['clear_env']);
    }
    echo "[PASS] Real database CLI emits distinct native tenant pool INI without changing files permissions lifecycle jobs or audit state\n";

    foreach ([['1','2'], ['2','1'], ['999','1']] as $arguments) {
        [$status, $output, $error] = pool_cli($pdo, $root, $arguments);
        test_assert_same(1, $status); test_assert_same('', $output); test_assert_true(str_contains($error, 'Unable to render'));
    }
    $pdo->exec("UPDATE services SET service_type='email_service' WHERE id=2");
    test_assert_same(1, pool_cli($pdo, $root, ['2','2'])[0]);
    $pdo->exec("UPDATE services SET service_type='website_hosting' WHERE id=2");
    $update = $pdo->prepare('UPDATE websites SET site_path=:path WHERE service_id=1');
    $update->execute(['path' => $root . '/sites/service-2/public']);
    test_assert_same(1, pool_cli($pdo, $root, ['1','1'])[0]);
    $update->execute(['path' => $root . '/sites/service-1/public']);
    echo "[PASS] Wrong customer missing service nonhosting service and cross-tenant website metadata fail without emitting a pool\n";

    rename($root . '/sites/service-1/public', $root . '/sites/service-1/saved-public');
    symlink($root . '/sites/service-2/public', $root . '/sites/service-1/public');
    test_assert_same(1, pool_cli($pdo, $root, ['1','1'])[0]);
    unlink($root . '/sites/service-1/public'); rename($root . '/sites/service-1/saved-public', $root . '/sites/service-1/public');
    foreach ([[], ['1'], ['01','1'], ['-1','1'], ['1','9999999999999999999999999'], ['1','1','--apply'], ['1;evil','1']] as $arguments) {
        [$status, $output] = pool_cli($pdo, $root, $arguments); test_assert_same(64, $status); test_assert_same('', $output);
    }
    test_assert_same(false, $app->hostingRuntime()->capabilities()->supports('provision'));
    test_assert_same(false, $app->hostingRuntime()->capabilities()->supports('reactivate'));
    echo "[PASS] Symlink substitution malformed CLI identities and apply mode are rejected; production runtime remains unavailable\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); }
    }
    rmdir($root);
}
echo "Passed: 3; Failed: 0\n";
