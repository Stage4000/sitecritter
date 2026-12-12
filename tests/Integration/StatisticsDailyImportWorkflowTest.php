<?php

declare(strict_types=1);

use App\Services\StatisticsDailyImport;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn)
    || preg_match('~\Amysql:(?:unix_socket=/[A-Za-z0-9_./-]+|host=127[.]0[.]0[.]1;port=[1-9][0-9]{0,4});charset=utf8mb4\z~D', $dsn) !== 1) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n");
    exit(1);
}
$user = (string)getenv('MIGRATION_TEST_USER');
$pass = (string)getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$server = new PDO($dsn, $user, $pass, $options);
$database = 'sitecritter_stats_tx_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE ' . $database);
try {
    $pdo = new PDO($dsn . ';dbname=' . $database, $user, $pass, $options);
    $pdo->exec("CREATE TABLE services(id BIGINT UNSIGNED PRIMARY KEY,customer_id BIGINT UNSIGNED NOT NULL,service_type VARCHAR(30),status VARCHAR(30)) ENGINE=InnoDB;
        CREATE TABLE websites(id BIGINT PRIMARY KEY,service_id BIGINT NOT NULL) ENGINE=InnoDB;
        CREATE TABLE website_statistics_pilot_days(
            service_id BIGINT NOT NULL,customer_id BIGINT NOT NULL,website_binding BIGINT NOT NULL,
            reporting_zone VARCHAR(100) NOT NULL,local_date DATE NOT NULL,views INT NOT NULL,
            visitor_days INT NOT NULL,finalized_at_utc DATETIME NOT NULL,
            PRIMARY KEY(service_id,customer_id,website_binding,reporting_zone,local_date)
        ) ENGINE=InnoDB;
        INSERT INTO services VALUES(10,1,'website_hosting','active')");
    $batch = static function (int $later) : string {
        return json_encode(['service_id'=>10,'customer_id'=>1,'website_binding'=>0,'timezone'=>'UTC','days'=>[
            ['date'=>'2026-11-01','views'=>3,'visitor_days'=>2,'finalized_at_utc'=>'2026-11-02T01:00:00Z'],
            ['date'=>'2026-11-02','views'=>$later,'visitor_days'=>1,'finalized_at_utc'=>'2026-11-03T01:00:00Z'],
        ]], JSON_THROW_ON_ERROR);
    };
    $now = new DateTimeImmutable('2026-11-04T10:00:00Z');
    $json = $batch(5);
    $digest = hash('sha256',$json);
    $count = static fn (): int => (int)$pdo->query('SELECT COUNT(*) FROM website_statistics_pilot_days')->fetchColumn();

    foreach (['services','websites','website_statistics_pilot_days'] as $table) {
        $pdo->exec('ALTER TABLE ' . $table . ' ENGINE=MyISAM');
        test_assert_throws(fn () => StatisticsDailyImport::process($pdo,$json,10,'UTC',$now), DomainException::class, 'transactional InnoDB');
        test_assert_throws(fn () => StatisticsDailyImport::process($pdo,$json,10,'UTC',$now,$digest), DomainException::class, 'transactional InnoDB');
        test_assert_same(0,$count());
        test_assert_same(false,$pdo->inTransaction());
        $pdo->exec('ALTER TABLE ' . $table . ' ENGINE=InnoDB');
    }
    echo "[PASS] Private statistics preview and apply refuse nontransactional owner, binding or aggregate tables\n";

    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_SILENT);
    test_assert_throws(fn () => StatisticsDailyImport::process($pdo,$json,10,'UTC',$now,$digest), DomainException::class, 'supported database transaction');
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    test_assert_same(0,$count());
    $pdo->exec("INSERT INTO website_statistics_pilot_days VALUES(10,1,0,'UTC','2026-11-02',6,1,'2026-11-03 01:00:00')");
    test_assert_throws(fn () => StatisticsDailyImport::process($pdo,$json,10,'UTC',$now,$digest), DomainException::class, 'already exists');
    test_assert_same(['2026-11-02'], $pdo->query('SELECT local_date FROM website_statistics_pilot_days')->fetchAll(PDO::FETCH_COLUMN));
    $corrected = $batch(6);
    $reviewed = StatisticsDailyImport::process($pdo,$corrected,10,'UTC',$now);
    test_assert_same(['new'=>1,'unchanged'=>1,'batch_sha256'=>hash('sha256',$corrected)],$reviewed);
    test_assert_same(1,$count());
    test_assert_same($reviewed,StatisticsDailyImport::process($pdo,$corrected,10,'UTC',$now,$reviewed['batch_sha256']));
    test_assert_same(2,$count());
    echo "[PASS] A late immutable-day conflict rolls back the earlier insert; reviewed InnoDB import still works\n";
    $pdo->exec("DROP TABLE website_statistics_pilot_days;
        CREATE TABLE customers(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB;
        INSERT INTO customers VALUES (1)");
    foreach (['097_statistics_aggregate_pilot.sql','112_statistics_optional_visitor_estimates.sql'] as $migration) {
        $sql = file_get_contents(dirname(__DIR__,2) . '/migrations/' . $migration);
        if (!is_string($sql)) { throw new RuntimeException('Missing statistics migration.'); }
        $pdo->exec($sql);
        if (str_starts_with($migration,'097_')) {
            $pdo->exec("INSERT INTO website_statistics_pilot_days VALUES(10,1,0,'UTC','2026-11-01',0,0,'2026-11-02 01:00:00')");
        }
    }
    $viewsOnly = '{"service_id":10,"customer_id":1,"website_binding":0,"timezone":"UTC","days":[{"date":"2026-11-02","views":5,"visitor_days":null,"finalized_at_utc":"2026-11-03T01:00:00Z"}]}';
    $proof = StatisticsDailyImport::process($pdo,$viewsOnly,10,'UTC',$now);
    test_assert_same(1,$count());
    test_assert_same($proof,StatisticsDailyImport::process($pdo,$viewsOnly,10,'UTC',$now,$proof['batch_sha256']));
    test_assert_same([0,null],$pdo->query('SELECT visitor_days FROM website_statistics_pilot_days ORDER BY local_date')->fetchAll(PDO::FETCH_COLUMN));
    test_assert_same(1,StatisticsDailyImport::process($pdo,$viewsOnly,10,'UTC',$now)['unchanged']);
    test_assert_throws(static fn () => $pdo->exec("INSERT INTO website_statistics_pilot_days VALUES(10,1,0,'UTC','2026-11-03',100000001,NULL,'2026-11-04 01:00:00')"),PDOException::class);
    echo "[PASS] Real migrations retain zero, allow unknown estimates and preserve the views constraint\n";
} finally {
    $server->exec('DROP DATABASE ' . $database);
}
