<?php

declare(strict_types=1);

use Tests\Support\AnnualDomainFixture;

$dsn = getenv('MIGRATION_TEST_DSN');
if (PHP_SAPI !== 'cli' || getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn)
    || !preg_match('~\Amysql:(?:host=127\.0\.0\.1;port=[1-9][0-9]{0,4}|unix_socket=/[^;\x00-\x1f]+);charset=utf8mb4\z~D', $dsn)) {
    throw new RuntimeException('An explicitly disposable local MariaDB instance is required.');
}
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/AnnualDomainFixture.php';
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$server = new PDO($dsn, $user, $password, $options);
$schema = 'sc_annual_test_' . bin2hex(random_bytes(8));
$server->exec("CREATE DATABASE $schema");
try {
    $dsn .= ';dbname=' . $schema;
    $pdo = new PDO($dsn, $user, $password, $options);
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $path) {
        $pdo->exec((string) file_get_contents($path));
    }
    AnnualDomainFixture::legacyOwner($pdo);
    $test = new AnnualDomainFixture(['dsn' => $dsn, 'user' => $user, 'pass' => $password, 'options' => $options]);
    echo "{\"ready\":true}\n";
    $expectedWebsites = [];
    $holdPrices = false;
    while (($input = fgets(STDIN)) !== false) {
        $request = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
        if (($request['newAccount'] ?? false) === true) {
            $_SESSION = [];
            $test->app->auth()->refreshUser();
            echo "{\"ready\":true}\n";
            continue;
        }
        if (($request['existingWebsite'] ?? false) === true) {
            $owner = (int) $test->app->auth()->refreshUser()['customer_id'];
            test_assert_true($owner > 0);
            $ids = $test->website($owner, 'Silver Pine ' . $owner);
            $expectedWebsites[] = $ids['site'];
            echo json_encode($ids + ['owner'=>$owner], JSON_THROW_ON_ERROR) . "\n";
            continue;
        }
        if (($request['holdNextPriceLookup'] ?? false) === true) {
            $holdPrices = true;
            echo "{\"ready\":true}\n";
            continue;
        }
        if ($holdPrices && $request['path'] === '/domains' && $request['form'] === []) {
            $holdPrices = false;
            $connection = $test->app->db()->pdo();
            $connection->exec('CREATE TEMPORARY TABLE annual_domain_offers (fixture_only INT)');
            try {
                $result = $test->visit('/domains');
            } finally {
                $connection->exec('DROP TEMPORARY TABLE annual_domain_offers');
            }
        } else {
            $result = $test->visit($request['path'], $request['form']);
        }
        test_assert_same($expectedWebsites, array_map('intval',
            $pdo->query('SELECT id FROM websites ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));
        foreach (['payments','invoices','jobs','dns_records','dns_zones','subscriptions','mailboxes'] as $name) {
            test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM $name")->fetchColumn(), $name);
        }
        echo json_encode($result, JSON_THROW_ON_ERROR) . "\n";
    }
} finally {
    $server->exec("DROP DATABASE $schema");
}
