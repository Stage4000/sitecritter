<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;

$serverDsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($serverDsn) || $serverDsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i', $serverDsn) === 1) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$connect = static fn (string $db): Application => new Application([
    'db' => ['dsn'=>$serverDsn . ';dbname=' . $db, 'user'=>$user, 'pass'=>$password,
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
    'backup' => ['offsite_enabled'=>true],
]);
if (($argv[1] ?? '') === '--worker') {
    $database = trim((string) fgets(STDIN));
    if (preg_match('/\Asc_offsite_enqueue_[a-f0-9]{16}\z/D', $database) !== 1) { exit(2); }
    $worker = $connect($database);
    $pdo = $worker->db()->pdo();
    $pdo->exec('SET innodb_lock_wait_timeout=10');
    echo 'ready:' . $pdo->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n";
    flush();
    echo 'job:' . $worker->backups()->queueOffsiteReplication(5, null) . "\n";
    exit;
}

$server = new PDO($serverDsn, $user, $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database = 'sc_offsite_enqueue_' . bin2hex(random_bytes(8));
$server->exec("CREATE DATABASE `$database`");
$workers = [];
$pdo = null;
try {
    $app = $connect($database);
    $pdo = $app->db()->pdo();
    $pdo->exec("CREATE TABLE backups(id INT PRIMARY KEY,service_id INT NOT NULL,status VARCHAR(30)) ENGINE=InnoDB;
        CREATE TABLE backup_offsite_replications(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,service_id INT NOT NULL,
            backup_id INT NOT NULL,provider VARCHAR(20),status VARCHAR(20),encrypted TINYINT,created_at DATETIME,
            destination_path TEXT,size_bytes BIGINT,checksum_sha256 CHAR(64),
            CONSTRAINT fixture_offsite_backup FOREIGN KEY(backup_id) REFERENCES backups(id)) ENGINE=InnoDB;
        CREATE TABLE jobs(id INT AUTO_INCREMENT PRIMARY KEY,type VARCHAR(80),status VARCHAR(30),payload_json JSON,
            attempts INT,max_attempts INT,available_at DATETIME,created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB;
        CREATE TABLE audit_logs(actor_user_id INT NULL,action VARCHAR(80),entity_type VARCHAR(80),entity_id INT,context_json JSON,created_at DATETIME) ENGINE=InnoDB;
        INSERT INTO backups VALUES(5,10,'completed'),(6,20,'completed'),(7,20,'completed')");
    $pdo->beginTransaction();
    $parentLock = $pdo->query('SELECT id FROM backups WHERE id=5 FOR UPDATE');
    test_assert_same(5, (int) $parentLock->fetchColumn());
    $parentLock->closeCursor();
    $threads = [];
    for ($i = 0; $i < 2; $i++) {
        $proc = proc_open([PHP_BINARY,__FILE__,'--worker'], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
        test_assert_true(is_resource($proc), 'Could not start competing fixture worker.');
        $workers[] = [$proc,$pipes[1],$pipes[2]];
        fwrite($pipes[0], $database."\n");
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 10);
        stream_set_timeout($pipes[2], 10);
        $ready = trim((string) fgets($pipes[1]));
        test_assert_true(preg_match('/\Aready:([1-9][0-9]*)\z/D', $ready, $match) === 1);
        $threads[] = (int) $match[1];
    }
    $waits = $server->prepare('SELECT COUNT(DISTINCT r.trx_mysql_thread_id) FROM information_schema.INNODB_LOCK_WAITS w
        JOIN information_schema.INNODB_TRX r ON r.trx_id=w.requesting_trx_id WHERE r.trx_mysql_thread_id IN (?,?)');
    $deadline = microtime(true) + 6;
    do {
        $waits->execute($threads);
        $locked = (int) $waits->fetchColumn();
        $waits->closeCursor();
        if ($locked === 2) { break; }
        usleep(250000);
    } while (microtime(true) < $deadline);
    test_assert_same(2, $locked, 'Both live workers must be waiting before the lock is released.');
    $pdo->commit();
    $jobs = [];
    while ($workers !== []) {
        [$proc,$stdout,$stderr] = $workers[0];
        $result = trim((string) stream_get_contents($stdout));
        $error = (string) stream_get_contents($stderr);
        $timedOut = stream_get_meta_data($stdout)['timed_out'];
        fclose($stdout);
        fclose($stderr);
        if ($timedOut) { proc_terminate($proc); }
        array_shift($workers);
        test_assert_same(0, proc_close($proc), 'Competing fixture failed: '.$error);
        test_assert_true(preg_match('/\Ajob:([0-9]+)\z/D', $result, $match) === 1);
        $jobs[] = (int) $match[1];
    }
    sort($jobs);
    test_assert_same(0, $jobs[0]);
    test_assert_true($jobs[1] > 0);
    $copy = $pdo->query("SELECT * FROM backup_offsite_replications WHERE backup_id=5")->fetchAll(PDO::FETCH_ASSOC);
    test_assert_count(1, $copy);
    test_assert_same(10, (int) $copy[0]['service_id']);
    test_assert_same('queued', $copy[0]['status']);
    $payload = $pdo->query("SELECT payload_json FROM jobs WHERE id=" . $jobs[1])->fetchColumn();
    test_assert_same(['backup_id'=>5,'replication_id'=>(int) $copy[0]['id']], json_decode((string) $payload, true, 16, JSON_THROW_ON_ERROR));
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    echo "[PASS] Two waiting workers queue one exact offsite copy and one job.\n";

    $pdo->exec("CREATE TRIGGER break_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    test_assert_throws(static fn () => $app->backups()->queueOffsiteReplication(6, null), PDOException::class);
    test_assert_same(false, $pdo->inTransaction());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM backup_offsite_replications WHERE backup_id=6')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $pdo->exec('DROP TRIGGER break_audit');
    $pdo->exec('ALTER TABLE audit_logs ENGINE=MyISAM');
    test_assert_throws(static fn () => $app->backups()->queueOffsiteReplication(7, null), RuntimeException::class, 'transactional tables');
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM backup_offsite_replications WHERE backup_id=7')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    echo "[PASS] Audit failure and nontransactional storage cannot strand a queued copy.\n";
} finally {
    if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
    foreach ($workers as [$proc,$stdout,$stderr]) {
        proc_terminate($proc);
        fclose($stdout);
        fclose($stderr);
        proc_close($proc);
    }
    $server->exec("DROP DATABASE `$database`");
}
