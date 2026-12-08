<?php

declare(strict_types=1);

use App\Application;
use App\Services\ManualBackupPending;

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
if($childDb!==null){
    try{
        $backup=(new Application($config))->backups();
        if (($argv[2]??null)==='daily') {$backup->handleDailySweep([]);echo "DONE\n";exit(0);}
        $backup->queueManualBackupForCustomer(1,10,1);echo "QUEUED\n";exit(0);
    }
    catch(ManualBackupPending){echo "PENDING\n";exit(0);}
    catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
}
$server=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$server->exec('CREATE DATABASE `'.$database.'`');
$children=[];$passed=0;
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
    $children=[];sort($outcomes);test_assert_same(['PENDING','QUEUED'],$outcomes);test_assert_same(['backups'=>1,'service_events'=>1,'notifications'=>1,'jobs'=>2,'audit_logs'=>3],$counts());
    $pdo->exec('DROP TRIGGER slow_backup_request');echo "[PASS] MariaDB concurrent customer requests produce one complete request only\n";$passed++;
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
    $pdo->exec("CREATE TRIGGER reject_daily_job BEFORE INSERT ON jobs FOR EACH ROW BEGIN IF NEW.type='backup.create' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic daily queue fault'; END IF; END");
    test_assert_throws(fn()=>$app->backups()->handleDailySweep([]),RuntimeException::class);
    test_assert_same($before,$counts());
    $pdo->exec('DROP TRIGGER reject_daily_job');
    echo "[PASS] MariaDB daily queue fault leaves no orphan backup receipt\n";$passed++;
    $pdo->exec("CREATE TRIGGER slow_daily_request BEFORE INSERT ON backups FOR EACH ROW DO SLEEP(1)");
    for ($i=0;$i<3;$i++) {
        $process=proc_open([PHP_BINARY,__FILE__,$database,'daily'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        test_assert_true(is_resource($process));fclose($pipes[0]);$children[]=[$process,$pipes];
    }
    foreach ($children as [$process,$pipes]) {
        $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        test_assert_same(0,proc_close($process),(string)$stderr);test_assert_same("DONE\n",$stdout);
    }
    $children=[];
    $pdo->exec('DROP TRIGGER slow_daily_request');
    $daily=(int)$pdo->query("SELECT id FROM backups WHERE service_id=10 AND backup_type='daily'")->fetchColumn();
    test_assert_true($daily>0);
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM backups WHERE backup_type='daily'")->fetchColumn());
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE type='backup.create' AND JSON_EXTRACT(payload_json,'$.backup_id')=".$daily." AND JSON_EXTRACT(payload_json,'$.service_id')=10")->fetchColumn());
    $pdo->exec("UPDATE backups SET status='completed' WHERE id=".$daily);
    $app->backups()->handleDailySweep([]);
    test_assert_same($before['backups']+1,$counts()['backups']);
    test_assert_same($before['jobs']+1,$counts()['jobs']);
    $before=$counts();
    echo "[PASS] Concurrent and repeated daily sweeps share one saved backup and its exact queue job\n";$passed++;
    // A nontransactional audit table would break the all-or-nothing guarantee.
    $pdo->exec('ALTER TABLE audit_logs DROP INDEX idx_audit_store_variant_history, DROP FOREIGN KEY fk_audit_logs_actor');$pdo->exec('ALTER TABLE audit_logs ENGINE=MyISAM');
    test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),RuntimeException::class);test_assert_same($before,$counts());
    echo "[PASS] MariaDB nontransactional table refused before writes\n";$passed++;
    echo "Passed: $passed; Failed: 0\n";
}finally{
    foreach($children as [$process,$pipes]){if(is_resource($process)){proc_terminate($process);foreach($pipes as $pipe){if(is_resource($pipe)){fclose($pipe);}}proc_close($process);}}
    $server->exec('DROP DATABASE `'.$database.'`');
}
