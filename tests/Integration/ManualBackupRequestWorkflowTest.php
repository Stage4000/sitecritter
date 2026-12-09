<?php

declare(strict_types=1);

use App\Application;
use App\Services\BackupSnapshotIntegrity;
use App\Services\ManualBackupPending;
use App\Services\ServiceQueryService;

require dirname(__DIR__) . '/bootstrap.php';
$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB server fixture configuration is required.\n");exit(1);
}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$childDb=$argv[1]??null;
if($childDb!==null&&!preg_match('/^sitecritter_manual_backup_test_[a-f0-9]{16}$/D',$childDb)){throw new RuntimeException('Invalid disposable child database.');}
$database=$childDb??'sitecritter_manual_backup_test_'.bin2hex(random_bytes(8));
$config=['db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>$user,'pass'=>$password,'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]];
if($childDb!==null && ($argv[2]??'') === 'capture'){
    $root = $argv[3] ?? '';
    if ($root !== sys_get_temp_dir() . '/' . $childDb || is_link($root) || !is_dir($root)) {
        throw new RuntimeException('Invalid disposable capture directory.');
    }
    $config['paths']['backups'] = $root;
    $config['backup']['offsite_enabled'] = true; // Queue rows only; no transport runs.
    $app = new class($config) extends Application {
        public function services(): ServiceQueryService
        {
            return new class($this) extends ServiceQueryService {
                public function forAdmin(int $serviceId): ?array
                {
                    $row = parent::forAdmin($serviceId);
                    // Both workers must have read the queued record first.
                    echo "CAPTURED\n";
                    fflush(STDOUT);
                    if (fgets(STDIN) !== "GO\n") {
                        throw new RuntimeException('Capture barrier was not released.');
                    }
                    return $row;
                }
            };
        }
    };
    $app->backups()->handle(['payload' => ['backup_id' => 100, 'service_id' => 10]]);
    echo "DONE\n";
    exit(0);
}
if($childDb!==null){
    try{$receipt=(new Application($config))->backups()->requestManualBackupForCustomer(1,10,1);echo "QUEUED ".$receipt['backup_id']."\n";exit(0);}
    catch(ManualBackupPending $pending){echo "PENDING ".$pending->getCode()."\n";exit(0);}
    catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
}
$server=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$server->exec('CREATE DATABASE `'.$database.'`');
$children=[];$passed=0;
$captureRoot = sys_get_temp_dir() . '/' . $database;
$createdCaptureRoot = false;
try{
    $app=new Application($config);$pdo=$app->db()->pdo();
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration){$sql=file_get_contents($migration);test_assert_true(is_string($sql));$pdo->exec($sql);}
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Fixture','fixture@example.invalid',NOW(),NOW()),(2,'Other','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES(1,1,'Fixture','fixture@example.invalid','not-a-login',1,NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Fixture','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Fixture',0,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Fixture','website_hosting','active','paid',NOW(),NOW());");
    $counts=static function()use($pdo):array{$out=[];foreach(['backups','service_events','notifications','jobs','audit_logs'] as $table){$out[$table]=(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();}return $out;};
    $pdo->exec("CREATE TRIGGER reject_backup_job BEFORE INSERT ON jobs FOR EACH ROW BEGIN IF NEW.type='backup.create' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic late job failure'; END IF; END");
    $before=$counts();test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),RuntimeException::class);test_assert_same($before,$counts());
    $pdo->exec('DROP TRIGGER reject_backup_job');echo "[PASS] MariaDB late job failure rolls back backup notification jobs event and audit\n";$passed++;
    // Real overlapping processes must serialize at the service row, not merely pass sequential checks.
    $pdo->exec('CREATE TRIGGER slow_backup_request BEFORE INSERT ON backups FOR EACH ROW DO SLEEP(1)');
    for($i=0;$i<2;$i++){$pipes=[];$process=proc_open([PHP_BINARY,__FILE__,$database],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($process)){throw new RuntimeException('Unable to start request process.');}fclose($pipes[0]);$children[]=[$process,$pipes];}
    $outcomes=[];
    foreach($children as [$process,$pipes]){$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);test_assert_same(0,$code,(string)$stderr);$outcomes[]=trim((string)$stdout);}
    $children=[];sort($outcomes);$firstBackup=(int)$pdo->query('SELECT id FROM backups')->fetchColumn();
    test_assert_true($firstBackup>0);test_assert_same(['PENDING '.$firstBackup,'QUEUED '.$firstBackup],$outcomes);test_assert_same(['backups'=>1,'service_events'=>1,'notifications'=>1,'jobs'=>2,'audit_logs'=>3],$counts());
    $pdo->exec('DROP TRIGGER slow_backup_request');echo "[PASS] MariaDB concurrent customer requests return the same exact saved backup reference without duplicate work\n";$passed++;
    $pdo->exec("UPDATE backups SET status='running'");test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),ManualBackupPending::class);
    $pdo->exec("UPDATE backups SET status='completed'; UPDATE jobs SET status='completed' WHERE type='backup.create'");$secondJob=$app->backups()->queueManualBackupForCustomer(1,10,1);test_assert_same(2,$counts()['backups']);
    echo "[PASS] MariaDB running work blocks duplicates and terminal work permits a new explicit request\n";$passed++;
    $secondBackup=(int)$pdo->query("SELECT JSON_EXTRACT(payload_json, '$.backup_id') FROM jobs WHERE id=".$secondJob)->fetchColumn();
    test_assert_true($secondBackup>0);
    $pdo->exec("UPDATE backups SET status='failed' WHERE id=".$secondBackup);test_assert_true($app->backups()->hasPendingManualBackup(10));
    test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),ManualBackupPending::class);
    $pdo->exec("UPDATE backups SET status='queued' WHERE id=".$secondBackup);
    $pdo->exec("UPDATE jobs SET status='failed' WHERE type='backup.create'");
    test_assert_same(false,$app->backups()->hasPendingManualBackup(10));
    $pdo->exec("UPDATE jobs SET status='queued' WHERE id=".$secondJob);
    echo "[PASS] MariaDB dedup follows job state across stale and failed backup statuses\n";$passed++;
    // The real hosting-fence trigger rejects malformed JSON on write. Do not
    // disable it to manufacture a fixture that this schema cannot accept.
    $malformed=$app->queue()->dispatch('backup.create',[],null);
    test_assert_throws(fn()=>$pdo->exec("UPDATE jobs SET payload_json='not-json' WHERE id=".$malformed),PDOException::class);
    test_assert_same('[]',$pdo->query('SELECT payload_json FROM jobs WHERE id='.$malformed)->fetchColumn());
    test_assert_true($app->backups()->hasPendingManualBackup(10));test_assert_same(false,$app->backups()->hasPendingManualBackup(20));
    echo "[PASS] MariaDB rejects malformed payload writes and retains service-scoped work detection\n";$passed++;
    $before=$counts();$pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),DomainException::class);test_assert_same($before,$counts());
    $pdo->exec('UPDATE services SET customer_id=1 WHERE id=10');$pdo->exec('UPDATE users SET is_active=0 WHERE id=1');test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),DomainException::class);test_assert_same($before,$counts());
    echo "[PASS] MariaDB ownership and actor revocation refuse requests without writes\n";$passed++;
    test_assert_true(mkdir($captureRoot, 0700));
    $createdCaptureRoot = true;
    $captureConfig = $config;
    $captureConfig['paths']['backups'] = $captureRoot;
    $captureConfig['backup']['offsite_enabled'] = true;
    $capture = new Application($captureConfig);
    $pdo->exec("INSERT INTO backups (id, service_id, backup_type, status, created_at)
        VALUES (100, 10, 'manual', 'queued', NOW()), (101, 10, 'manual', 'queued', NOW())");
    $captureJob = static fn (int $id): array => ['payload' => ['backup_id' => $id, 'service_id' => 10]];
    $copyCounts = static function () use ($pdo): array {
        return [
            (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='backup_completed'")->fetchColumn(),
            (int) $pdo->query('SELECT COUNT(*) FROM backup_offsite_replications')->fetchColumn(),
            (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='backup.offsite_replicate'")->fetchColumn(),
        ];
    };
    $pdo->exec("CREATE TRIGGER reject_copy_job BEFORE INSERT ON jobs FOR EACH ROW
        BEGIN IF NEW.type='backup.offsite_replicate' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic copy dispatch failure'; END IF; END");
    $beforeCopy = $copyCounts();
    test_assert_throws(fn () => $capture->backups()->handle($captureJob(101)), PDOException::class, 'synthetic copy dispatch failure');
    test_assert_same($beforeCopy, $copyCounts());
    test_assert_same('failed', $pdo->query('SELECT status FROM backups WHERE id=101')->fetchColumn());
    test_assert_same(null, $pdo->query('SELECT content_summary_json FROM backups WHERE id=101')->fetchColumn());
    $pdo->exec('DROP TRIGGER reject_copy_job');
    echo "[PASS] MariaDB copy dispatch failure leaves no completed capture or stranded copy record\n"; $passed++;

    for ($i = 0; $i < 2; $i++) {
        $process = proc_open([PHP_BINARY, __FILE__, $database, 'capture', $captureRoot],
            [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
        test_assert_true(is_resource($process));
        stream_set_timeout($pipes[1], 8);
        $children[] = [$process, $pipes];
    }
    foreach ($children as [, $pipes]) {
        test_assert_same("CAPTURED\n", fgets($pipes[1]), 'Both workers must stage from a queued backup.');
    }
    foreach ($children as [, $pipes]) {
        fwrite($pipes[0], "GO\n");
    }
    foreach ($children as $key => [$process, $pipes]) {
        test_assert_same("DONE\n", fgets($pipes[1]));
        foreach ($pipes as $pipe) { fclose($pipe); }
        $code = proc_close($process);
        unset($children[$key]);
        test_assert_same(0, $code);
    }
    test_assert_same([1, 1, 1], $copyCounts());
    $saved = $pdo->query('SELECT * FROM backups WHERE id=100')->fetch();
    test_assert_same('completed', $saved['status']);
    $summary = json_decode($saved['content_summary_json'], true, 512, JSON_THROW_ON_ERROR);
    $original = BackupSnapshotIntegrity::read($saved['storage_path'], $summary['integrity']);
    $pdo->exec("UPDATE services SET name='Edited after first capture' WHERE id=10");
    $capture->backups()->handle($captureJob(100));
    test_assert_same($saved, $pdo->query('SELECT * FROM backups WHERE id=100')->fetch());
    test_assert_same($original, BackupSnapshotIntegrity::read($saved['storage_path'], $summary['integrity']));
    test_assert_same([1, 1, 1], $copyCounts());
    $capture->backups()->handle($captureJob(101));
    test_assert_same('completed', $pdo->query('SELECT status FROM backups WHERE id=101')->fetchColumn());
    test_assert_same([2, 2, 2], $copyCounts());
    echo "[PASS] MariaDB duplicate capture preserves exact completed snapshot and only queues one copy; a failed capture retries\n"; $passed++;

    $before = $counts();
    // A nontransactional audit table would break the all-or-nothing guarantee.
    $pdo->exec('ALTER TABLE audit_logs DROP INDEX idx_audit_store_variant_history, DROP FOREIGN KEY fk_audit_logs_actor');$pdo->exec('ALTER TABLE audit_logs ENGINE=MyISAM');
    test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),RuntimeException::class);test_assert_same($before,$counts());
    echo "[PASS] MariaDB nontransactional table refused before writes\n";$passed++;
    echo "Passed: $passed; Failed: 0\n";
}finally{
    foreach($children as [$process,$pipes]){if(is_resource($process)){proc_terminate($process);foreach($pipes as $pipe){if(is_resource($pipe)){fclose($pipe);}}proc_close($process);}}
    if ($createdCaptureRoot) {
        foreach (glob($captureRoot . '/service-10/backup-*.json') ?: [] as $snapshot) { unlink($snapshot); }
        if (is_dir($captureRoot . '/service-10')) { rmdir($captureRoot . '/service-10'); }
        rmdir($captureRoot);
    }
    $server->exec('DROP DATABASE `'.$database.'`');
}
