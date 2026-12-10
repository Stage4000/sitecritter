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
copy($source . '/bin/hosting-site-config.php', $root . '/bin/hosting-site-config.php');
test_assert_same(hash_file('sha256', $source . '/bin/hosting-pool-config.php'), hash_file('sha256', $root . '/bin/hosting-pool-config.php'));
$server->exec('CREATE DATABASE `' . $database . '`');

function pool_cli_state(PDO $pdo, string $root): array
{
    $state = [];
    foreach (['services','websites','domains','jobs','audit_logs','service_events'] as $table) {
        $state[$table] = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($entries as $entry) {
        $path = $entry->getPathname();
        $state['files'][$path] = [$entry->getPerms(), $entry->isLink() ? readlink($path) : ($entry->isFile() ? hash_file('sha256', $path) : 'directory')];
    }
    return $state;
}
function pool_cli(PDO $pdo, string $root, array $arguments, string $script = 'hosting-pool-config.php'): array
{
    $before = pool_cli_state($pdo, $root);
    $process = proc_open(array_merge([PHP_BINARY, $root . '/bin/' . $script], $arguments), [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes,
        null, array_merge(getenv(), ['SYNTHETIC_POOL_SECRET' => 'SYNTHETIC-POOL-PRIVATE-MARKER']));
    test_assert_true(is_resource($process)); fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    $status = proc_close($process);
    test_assert_same($before, pool_cli_state($pdo, $root));
    test_assert_same(false, str_contains($output . $error, 'SYNTHETIC-POOL-PRIVATE-MARKER'));
    return [$status, $output, $error];
}

function apache_syntax(string $root, array $configs): void
{
    $binary = '/usr/sbin/apache2'; $moduleRoot = '/usr/lib/apache2/modules';
    $modules = ['mpm_event','authz_core','dir','proxy','proxy_fcgi'];
    if (!is_executable($binary) || array_filter($modules, static fn($module): bool => !is_file($moduleRoot . '/mod_' . $module . '.so')) !== []) {
        echo "[UNVERIFIED] Trusted installed Apache parser/modules unavailable; no packages installed and no syntax acceptance claimed\n";
        return;
    }
    $base = 'ServerRoot "' . $root . '"' . "\nServerName parser.invalid\nPidFile \"" . $root . "/parser.pid\"\nErrorLog \"" . $root . "/parser-error.log\"\nUser www-data\nGroup www-data\n";
    foreach ($configs as $index => $config) {
        $loaded = $index === 2 ? ['mpm_event','authz_core','dir'] : $modules;
        $header = $base;
        foreach ($loaded as $module) { $header .= 'LoadModule ' . $module . '_module "' . $moduleRoot . '/mod_' . $module . '.so"' . "\n"; }
        $file = $root . '/parser.conf'; file_put_contents($file, $header . $config);
        $run = static function() use($binary, $file): array {
            $process = proc_open([$binary, '-t', '-f', $file], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
            test_assert_true(is_resource($process)); fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
            return [proc_close($process), $output];
        };
        [$status, $output] = $run(); test_assert_same(0, $status, $output); test_assert_true(str_contains($output, 'Syntax OK'));
        // Demonstrate that this is a real rejecting parser, not a stub.
        file_put_contents($file, $header . $config . "\nSiteCritterInvalidFixtureDirective yes\n");
        test_assert_true($run()[0] !== 0);
    }
    echo "[PASS] Installed Apache -t accepts active hold and missing-proxy configurations and rejects malformed fixtures; no listener started\n";
}

try {
    $config = ['url' => 'https://panel.control.invalid', 'db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password,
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
        $pdo->exec("INSERT INTO domains(customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
            VALUES($id,$id,'site.customer-$id.invalid',1,'dns_ready',NOW(),NOW())");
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

    $script = 'hosting-site-config.php';
    $pdo->exec("UPDATE services SET status='active' WHERE id=1");
    [$status, $preview, $error] = pool_cli($pdo, $root, ['1','1'], $script); test_assert_same(0, $status, $error);
    test_assert_true(str_contains($preview, 'ServerName site.customer-1.invalid'));
    test_assert_true(str_contains($preview, 'Standalone preview: refuses all requests'));
    test_assert_true(!str_contains($preview, 'ProxyPassMatch') && !str_contains($preview, 'Require expr'));
    foreach (['suspending', 'suspended', 'reactivating', 'failed'] as $state) {
        $pdo->exec("UPDATE services SET status='$state' WHERE id=1");
        [$status, $hold, $error] = pool_cli($pdo, $root, ['1','1'], $script); test_assert_same(0, $status, $error);
        test_assert_same(false, str_contains($hold, 'ProxyPassMatch')); test_assert_true(str_contains($hold, 'Service temporarily unavailable.'));
    }
    $pdo->exec("UPDATE services SET status='active' WHERE id=1");
    test_assert_same($preview, pool_cli($pdo, $root, ['1','1'], $script)[1]);
    $pdo->exec('UPDATE services SET parent_hold_service_id=2 WHERE id=1');
    test_assert_same(false, str_contains(pool_cli($pdo, $root, ['1','1'], $script)[1], 'ProxyPassMatch'));
    $pdo->exec('UPDATE services SET parent_hold_service_id=NULL WHERE id=1');
    echo "[PASS] Standalone Apache preview refuses content and upstream forwarding even for an active saved service\n";

    foreach ([['1','2'], ['2','1'], ['999','1'], ['1','1','--apply']] as $arguments) {
        [$status, $output] = pool_cli($pdo, $root, $arguments, $script); test_assert_true($status !== 0); test_assert_same('', $output);
    }
    foreach ([['domain_name' => "evil.invalid\nInclude /evil"], ['domain_name' => 'sibling.control.invalid'],
        ['domain_name' => 'nested.customer-2.invalid'], ['customer_id' => 2], ['status' => 'pending_dns']] as $change) {
        $field = array_key_first($change); $statement = $pdo->prepare('UPDATE domains SET ' . $field . '=:value WHERE service_id=1');
        $original = $pdo->query('SELECT ' . $field . ' FROM domains WHERE service_id=1')->fetchColumn();
        $statement->execute(['value' => $change[$field]]);
        [$status, $output] = pool_cli($pdo, $root, ['1','1'], $script); test_assert_same(1, $status); test_assert_same('', $output);
        $statement->execute(['value' => $original]);
    }
    $update->execute(['path' => $root . '/sites/service-2/public']);
    test_assert_same(1, pool_cli($pdo, $root, ['1','1'], $script)[0]);
    $update->execute(['path' => $root . '/sites/service-1/public']);
    test_assert_same(false, $app->hostingRuntime()->capabilities()->supports('reactivate'));
    echo "[PASS] Native site CLI rejects foreign tenants paths domains control-plane origins stale readiness and apply mode without effects\n";
    // The active parser fixture is generated explicitly, never by the legacy preview CLI.
    $target=App\Hosting\RuntimeTarget::fromService(['id'=>1,'customer_id'=>1,'service_type'=>'website_hosting'],$root.'/sites');
    $domains=$pdo->query('SELECT * FROM domains ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $active=(new App\Hosting\ApacheSiteConfig())->render($target,$domains,'panel.control.invalid','active');
    apache_syntax($root, [$active, $preview, $active]);
    file_put_contents($root . '/active.conf', $active);
    file_put_contents($root . '/hold.conf', $hold);
    file_put_contents($root . '/preview.conf', $preview);
    $process = proc_open(['python3', $source . '/tests/Integration/ApacheRequestAcceptance.py', $root,
        $root . '/active.conf', $root . '/hold.conf', $root . '/preview.conf'], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
    test_assert_true(is_resource($process)); fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    echo $output;
    test_assert_same(0, proc_close($process), $error);
    $admission=new App\Hosting\ApacheAdmissionConfig();
    file_put_contents($root.'/admitted.conf',$admission->render($target,$domains,'panel.control.invalid','active',true));
    file_put_contents($root.'/admission-disabled.conf',$admission->render($target,$domains,'panel.control.invalid','active'));
    file_put_contents($root.'/admission-held.conf',$admission->render($target,$domains,'panel.control.invalid','suspended',true));
    $process=proc_open(['python3',$source.'/tests/Integration/ApacheAdmissionAcceptance.py',$root,$root.'/admitted.conf',$root.'/admission-disabled.conf',$root.'/admission-held.conf'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
    test_assert_true(is_resource($process));fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);echo $output;
    test_assert_same(0,proc_close($process),$error);
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); }
    }
    rmdir($root);
}
echo "Passed: 5; Failed: 0\n";
