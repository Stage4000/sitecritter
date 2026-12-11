<?php

declare(strict_types=1);

use App\Application;

require dirname(__DIR__) . '/bootstrap.php';
$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB server fixture configuration is required.\n");exit(1);
}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$childDb=$argv[1]??null;
if($childDb!==null&&!preg_match('/^sitecritter_restore_execution_test_[a-f0-9]{16}$/D',$childDb)){throw new RuntimeException('Invalid disposable child database.');}
$database=$childDb??'sitecritter_restore_execution_test_'.bin2hex(random_bytes(8));
$config=['db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>$user,'pass'=>$password,'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]];
if($childDb!==null){
    $restore=filter_var($argv[2]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $backup=filter_var($argv[3]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($restore===false||$backup===false){throw new RuntimeException('Invalid fixture identity.');}
    if (($argv[4] ?? '') === 'enqueue') {
        $app = new Application($config);
        $app->db()->pdo()->exec("INSERT INTO fixture_restore_results(outcome) VALUES('ENQUEUE_ENTERED')");
        try {
            $app->backups()->queueRestore($restore, $backup, 1);
            echo "QUEUED\n";
        } catch (RuntimeException $error) {
            test_assert_true(str_contains($error->getMessage(), 'already queued or running'));
            echo "REFUSED\n";
        }
        exit(0);
    }
    try{
        $app=new Application($config);$claims=new App\Services\RestoreExecutionClaims($app);$execution=$claims->claim($restore,$backup);
        if($execution===null){$app->db()->pdo()->exec("INSERT INTO fixture_restore_results(outcome) VALUES('NOOP')");echo "NOOP\n";exit(0);}
        $q=$app->db()->pdo()->prepare('INSERT INTO fixture_restore_effects(restore_id,service_id) VALUES(:restore,:service)');
        $q->execute(['restore'=>$restore,'service'=>$execution['restore']['service_id']]);
        if(($argv[4]??'')==='wait-peer'){
            $deadline=microtime(true)+8;
            while((int)$app->db()->pdo()->query('SELECT COUNT(*) FROM fixture_restore_effects')->fetchColumn()<2){if(microtime(true)>$deadline){throw new RuntimeException('Different-service admission did not progress while first claim was running.');}usleep(10000);}
        }else{
            // The first admitted child stays running until its peer has actually
            // observed rejection/no-op; process startup speed cannot fake overlap.
            $deadline=microtime(true)+8;
            while((int)$app->db()->pdo()->query('SELECT COUNT(*) FROM fixture_restore_results')->fetchColumn()<1){if(microtime(true)>$deadline){throw new RuntimeException('Competing delivery did not report its result while claim was running.');}usleep(10000);}
        }
        $claims->finish($execution,null);$app->db()->pdo()->exec("INSERT INTO fixture_restore_results(outcome) VALUES('ADMITTED')");echo "ADMITTED\n";exit(0);
    }catch(App\Services\RestoreExecutionRejected){$app->db()->pdo()->exec("INSERT INTO fixture_restore_results(outcome) VALUES('BLOCKED')");echo "BLOCKED\n";exit(0);}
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
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'); INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(20,2,1,'Other','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO backups(id,service_id,backup_type,status,created_at) VALUES(1,10,'manual','completed',NOW()),(2,10,'manual','completed',NOW()),(3,20,'manual','completed',NOW());");
    $q=$pdo->prepare('UPDATE backups SET content_summary_json=:summary');
    $q->execute(['summary'=>json_encode(['has_website'=>true,'integrity'=>['sha256'=>str_repeat('a',64),'size_bytes'=>12]],JSON_THROW_ON_ERROR)]);
    $pdo->exec("CREATE TABLE fixture_restore_effects(id INTEGER AUTO_INCREMENT PRIMARY KEY,restore_id BIGINT,service_id BIGINT) ENGINE=InnoDB;
        CREATE TABLE fixture_restore_results(id INTEGER AUTO_INCREMENT PRIMARY KEY,outcome VARCHAR(20)) ENGINE=InnoDB;
        INSERT INTO backup_restores(id,service_id,backup_id,status,created_at) VALUES(1,10,1,'queued',NOW()),(2,10,2,'queued',NOW()),(3,20,3,'queued',NOW());
        UPDATE backups SET storage_path='/fixture/admission-does-not-read-files'");
    $pdo->exec("UPDATE backup_restores SET status='failed';
        CREATE TRIGGER reject_restore_enqueue BEFORE INSERT ON jobs FOR EACH ROW
        BEGIN IF NEW.type='backup.restore' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture queue write rejected'; END IF; END");
    $tables=['backup_restores','jobs','service_events','notifications','audit_logs'];
    $totals=static fn (): array => array_map(static fn (string $table): int =>
        (int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn(), $tables);
    $before=$totals();
    test_assert_throws(fn () => $app->backups()->queueRestore(10,1,1),RuntimeException::class);
    test_assert_same($before,$totals(),'A final queue write failure must leave no restore request or receipt.');
    $pdo->exec("DROP TRIGGER reject_restore_enqueue; UPDATE backup_restores SET status='queued'");
    echo "[PASS] MariaDB restore queue refusal rolls back every request write\n";$passed++;
    $claims=new App\Services\RestoreExecutionClaims($app);
    $run=static function(array $ids,string $mode='')use(&$children,$database):array{
        foreach($ids as $id){$pipes=[];$process=proc_open([PHP_BINARY,__FILE__,$database,(string)$id,(string)$id,$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($process)){throw new RuntimeException('Unable to start claim process.');}fclose($pipes[0]);$children[]=[$process,$pipes];}
        $out=[];
        foreach($children as [$process,$pipes]){$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);test_assert_same(0,$code,(string)$stderr);$out[]=trim((string)$stdout);}
        $children=[];sort($out);return $out;
    };
    $pdo->exec("UPDATE backup_restores SET status='failed'");
    $locker = (new Application($config))->db()->pdo();
    $locker->beginTransaction();
    $locker->query('SELECT id FROM services WHERE id=10 FOR UPDATE')->closeCursor();
    $enqueueChildren = [];
    try {
        foreach ([1, 2] as $candidate) {
            $pipes = [];
            $process = proc_open([PHP_BINARY,__FILE__,$database,'10',(string)$candidate,'enqueue'],
                [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if (!is_resource($process)) { throw new RuntimeException('Unable to start queue request process.'); }
            fclose($pipes[0]);
            $enqueueChildren[] = [$process,$pipes];
        }
        $deadline = microtime(true) + 8;
        while ((int)$pdo->query("SELECT COUNT(*) FROM fixture_restore_results WHERE outcome='ENQUEUE_ENTERED'")->fetchColumn() !== 2) {
            if (microtime(true) >= $deadline) { throw new RuntimeException('Both queue requests did not reach the service lock.'); }
            usleep(10000);
        }
        test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM backup_restores WHERE status='queued'")->fetchColumn());
    } finally {
        $locker->rollBack();
    }
    $outcomes = [];
    foreach ($enqueueChildren as [$process,$pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        test_assert_same(0,proc_close($process),(string)$stderr);
        $outcomes[] = trim((string)$stdout);
    }
    sort($outcomes);
    test_assert_same(['QUEUED','REFUSED'],$outcomes);
    $request = $pdo->query("SELECT id,backup_id FROM backup_restores WHERE status='queued'")->fetch(PDO::FETCH_ASSOC);
    $jobs = $pdo->query("SELECT payload_json FROM jobs WHERE type='backup.restore'")->fetchAll(PDO::FETCH_COLUMN);
    test_assert_same(1,count($jobs));
    $payload = json_decode((string)$jobs[0],true,8,JSON_THROW_ON_ERROR);
    test_assert_same(['service_id'=>10,'backup_id'=>(int)$request['backup_id'],'backup_restore_id'=>(int)$request['id'],
        'recovery_scope'=>'builder_metadata'],$payload);
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='backup_restore_queued'")->fetchColumn());
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE event_type='backup.restore_queued'")->fetchColumn());
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='backup.restore_queued'")->fetchColumn());
    $pdo->exec("DELETE FROM backup_restores WHERE id>3; DELETE FROM jobs; DELETE FROM service_events;
        DELETE FROM notifications; DELETE FROM audit_logs; UPDATE backup_restores SET status='queued'; TRUNCATE fixture_restore_results");
    echo "[PASS] MariaDB concurrent restore requests commit exactly one matching job and receipt\n";$passed++;
    $out=$run([1,1]);test_assert_same(1,count(array_filter($out,fn($x)=>$x==='ADMITTED')));test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM fixture_restore_effects')->fetchColumn());
    echo "[PASS] MariaDB competing deliveries admit one same-request effect only\n";$passed++;
    $pdo->exec("UPDATE backup_restores SET status='queued',execution_claim=NULL; TRUNCATE fixture_restore_effects; TRUNCATE fixture_restore_results");
    $out=$run([1,2]);test_assert_same(['ADMITTED','BLOCKED'],$out);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM fixture_restore_effects')->fetchColumn());
    echo "[PASS] MariaDB different queued restores for one service cannot execute together\n";$passed++;
    $pdo->exec("UPDATE backup_restores SET status='queued',execution_claim=NULL; TRUNCATE fixture_restore_effects; TRUNCATE fixture_restore_results");
    test_assert_same(['ADMITTED','ADMITTED'],$run([1,3],'wait-peer'));test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM fixture_restore_effects')->fetchColumn());
    echo "[PASS] MariaDB separate services admit work while another claim remains running\n";$passed++;
    $pdo->exec("UPDATE backup_restores SET status='failed' WHERE id=1; UPDATE backup_restores SET status='queued' WHERE id=2");
    test_assert_same(null,$claims->claim(1,1));$execution=$claims->claim(2,2);test_assert_true(is_array($execution));
    $claims->finish($execution,new RuntimeException('synthetic stopped effects'));$retry=$claims->claim(2,2);test_assert_true(is_array($retry)&&$execution['claim']!==$retry['claim']);
    test_assert_throws(fn()=>$claims->finish($execution,null),App\Services\RestoreExecutionRejected::class);
    echo "[PASS] MariaDB failed supersession and latest-failed retry retain exact claim ownership\n";$passed++;
    $pdo->exec("CREATE TRIGGER reject_execution_final BEFORE INSERT ON service_events FOR EACH ROW BEGIN IF NEW.event_type='backup_restore_completed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='final publication failure'; END IF; END");
    test_assert_throws(fn()=>$claims->finish($retry,null),RuntimeException::class);test_assert_same('running',$pdo->query('SELECT status FROM backup_restores WHERE id=2')->fetchColumn());
    test_assert_throws(fn()=>$claims->claim(2,2),App\Services\RestoreExecutionRejected::class);$pdo->exec('DROP TRIGGER reject_execution_final');
    echo "[PASS] MariaDB failed final publication remains running and cannot retry effects\n";$passed++;
    $pdo->exec("UPDATE backup_restores SET execution_claim=NULL,started_at='2000-01-01 00:00:00' WHERE id=2");
    test_assert_throws(fn()=>$claims->claim(2,2),App\Services\RestoreExecutionRejected::class);
    $before=(int)$pdo->query('SELECT COUNT(*) FROM fixture_restore_effects')->fetchColumn();
    test_assert_throws(fn()=>$claims->claim(3,1),App\Services\RestoreExecutionRejected::class);test_assert_same($before,(int)$pdo->query('SELECT COUNT(*) FROM fixture_restore_effects')->fetchColumn());
    echo "[PASS] MariaDB legacy running cannot be adopted and foreign backup binding is refused\n";$passed++;
    // Exercise the actual queue, bounded retries and admission together. Existing
    // notification jobs belong to this disposable fixture and are postponed.
    $pdo->exec("UPDATE jobs SET available_at=DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE status='queued';
        UPDATE backup_restores SET status='queued',execution_claim=NULL,started_at=NULL WHERE id=3");
    $running=$claims->claim(3,3);test_assert_true(is_array($running));
    $pdo->exec("INSERT INTO backup_restores(id,service_id,backup_id,status,created_at) VALUES(4,20,3,'queued',NOW())");
    $original=$pdo->query('SELECT * FROM backup_restores WHERE id=3')->fetch(PDO::FETCH_ASSOC);
    $jobId=$app->queue()->dispatch('backup.restore',['backup_restore_id'=>4,'backup_id'=>3]);
    $pdo->exec('UPDATE jobs SET max_attempts=2 WHERE id='.$jobId);
    $first=null;
    for($number=1;$number<=2;$number++){
        $job=$app->queue()->claimNext('restore-exhaustion-real-mariadb');test_assert_true(is_array($job));
        test_assert_same($jobId,(int)$job['id']);
        test_assert_throws(fn()=>$app->backups()->handleRestore($job),App\Services\RestoreExecutionRejected::class,'running');
        if($first!==null){test_assert_same(false,$app->queue()->fail($jobId,'stale failure',false,(int)$first['attempt_id']));}
        test_assert_same(true,$app->queue()->fail($jobId,new RuntimeException('private raw diagnostic'),true,(int)$job['attempt_id']));
        test_assert_same($number===1?'queued':'failed',$pdo->query('SELECT status FROM backup_restores WHERE id=4')->fetchColumn());
        test_assert_same($original,$pdo->query('SELECT * FROM backup_restores WHERE id=3')->fetch(PDO::FETCH_ASSOC));
        $first=$job;$pdo->exec('UPDATE jobs SET available_at=NOW() WHERE id='.$jobId);
    }
    test_assert_same('failed',$pdo->query('SELECT status FROM jobs WHERE id='.$jobId)->fetchColumn());
    test_assert_same(2,(int)$pdo->query('SELECT attempts FROM jobs WHERE id='.$jobId)->fetchColumn());
    test_assert_same(null,$pdo->query('SELECT execution_claim FROM backup_restores WHERE id=4')->fetchColumn());
    test_assert_same(null,$pdo->query('SELECT started_at FROM backup_restores WHERE id=4')->fetchColumn());
    test_assert_same(App\Services\RestoreExecutionClaims::NOT_STARTED,$pdo->query('SELECT last_error FROM backup_restores WHERE id=4')->fetchColumn());
    $saved = $pdo->query('SELECT * FROM backup_restores WHERE id=4')->fetch(PDO::FETCH_ASSOC);
    $boundBackup = $pdo->query('SELECT id FROM backups WHERE id='.(int)$saved['backup_id'])->fetch(PDO::FETCH_ASSOC);
    $note = (string) App\Services\BackupRecoveryScope::savedRestoreNote(['backup_restores'=>[$saved], 'backups'=>[$boundBackup]], 4);
    test_assert_true(str_contains($note, 'This restore did not start.'));
    test_assert_true(!str_contains($note, 'private raw diagnostic'));
    $claims->finish($running,null);
    $replacementJob=$app->backups()->queueRestore(20,3,1);
    $replacementPayload=json_decode((string)$pdo->query('SELECT payload_json FROM jobs WHERE id='.$replacementJob)->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
    $replacement=(int)$replacementPayload['backup_restore_id'];
    test_assert_true($replacement>4);
    test_assert_same('queued',$pdo->query('SELECT status FROM backup_restores WHERE id='.$replacement)->fetchColumn());
    echo "[PASS] MariaDB exhausted deferred sibling fails without clearing original; a fresh restore can enqueue after resolution\n";$passed++;

    $pdo->exec("UPDATE jobs SET available_at=DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE status='queued'");
    $replacementJob=(int)$pdo->query("SELECT id FROM jobs WHERE type='backup.restore' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $pdo->exec('UPDATE jobs SET max_attempts=1,available_at=NOW() WHERE id='.$replacementJob);
    $attempt=$app->queue()->claimNext('terminal-recording-rollback');test_assert_true(is_array($attempt));
    test_assert_same($replacementJob,(int)$attempt['id']);
    $pdo->exec("CREATE TRIGGER refuse_unstarted_failure BEFORE INSERT ON service_events FOR EACH ROW
        BEGIN IF NEW.event_type='backup_restore_not_started' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='terminal record fault'; END IF; END");
    test_assert_throws(fn()=>$app->queue()->fail($replacementJob,'failure',false,(int)$attempt['attempt_id']),RuntimeException::class);
    test_assert_same('running',$pdo->query('SELECT status FROM jobs WHERE id='.$replacementJob)->fetchColumn());
    test_assert_same('running',$pdo->query('SELECT status FROM job_attempts WHERE id='.(int)$attempt['attempt_id'])->fetchColumn());
    test_assert_same('queued',$pdo->query('SELECT status FROM backup_restores WHERE id='.$replacement)->fetchColumn());
    $pdo->exec('DROP TRIGGER refuse_unstarted_failure');
    test_assert_same(true,$app->queue()->fail($replacementJob,'failure',false,(int)$attempt['attempt_id']));
    test_assert_same('failed',$pdo->query('SELECT status FROM backup_restores WHERE id='.$replacement)->fetchColumn());
    echo "[PASS] MariaDB terminal recording fault rolls back job attempt and restore together, then retries only recording\n";$passed++;

    $pdo->exec("INSERT INTO backup_restores(id,service_id,backup_id,status,created_at) VALUES(100,20,3,'queued',NOW());
        UPDATE jobs SET available_at=DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE status='queued'");
    $engineJob=$app->queue()->dispatch('backup.restore',['backup_restore_id'=>100,'backup_id'=>3]);
    $engineAttempt=$app->queue()->claimNext('engine-refusal');test_assert_true(is_array($engineAttempt));
    test_assert_same($engineJob,(int)$engineAttempt['id']);
    $pdo->exec('ALTER TABLE hosting_admission_acceptance DROP FOREIGN KEY fk_admission_attempt;
        ALTER TABLE job_attempts DROP FOREIGN KEY fk_job_attempts_job; ALTER TABLE job_attempts ENGINE=MyISAM');
    test_assert_throws(fn()=>$app->queue()->fail($engineJob,'failure',false,(int)$engineAttempt['attempt_id']),RuntimeException::class,'InnoDB');
    test_assert_same('running',$pdo->query('SELECT status FROM jobs WHERE id='.$engineJob)->fetchColumn());
    test_assert_same('queued',$pdo->query('SELECT status FROM backup_restores WHERE id=100')->fetchColumn());
    $pdo->exec('ALTER TABLE job_attempts ENGINE=InnoDB;
        ALTER TABLE job_attempts ADD CONSTRAINT fk_job_attempts_job FOREIGN KEY(job_id) REFERENCES jobs(id) ON DELETE CASCADE;
        ALTER TABLE hosting_admission_acceptance ADD CONSTRAINT fk_admission_attempt FOREIGN KEY(attempt_id) REFERENCES job_attempts(id) ON DELETE CASCADE');
    echo "[PASS] MariaDB refuses nontransactional job-attempt participation before terminal writes\n";$passed++;
    $pdo->exec("UPDATE backup_restores SET status='queued',execution_claim=NULL WHERE id=3; ALTER TABLE audit_logs DROP INDEX idx_audit_store_variant_history, DROP FOREIGN KEY fk_audit_logs_actor; ALTER TABLE audit_logs ENGINE=MyISAM");
    $rejected=false;try{$claims->claim(3,3);}catch(RuntimeException $error){$rejected=$error->getPrevious()?->getMessage()==='Restore execution transitions require InnoDB tables.';}
    test_assert_true($rejected);test_assert_same('queued',$pdo->query('SELECT status FROM backup_restores WHERE id=3')->fetchColumn());
    echo "[PASS] MariaDB execution admission refuses nontransactional participating tables\n";$passed++;
    echo "Passed: $passed; Failed: 0\n";
}finally{
    foreach($children as [$process,$pipes]){if(is_resource($process)){proc_terminate($process);foreach($pipes as $pipe){if(is_resource($pipe)){fclose($pipe);}}proc_close($process);}}
    $server->exec('DROP DATABASE `'.$database.'`');
}
