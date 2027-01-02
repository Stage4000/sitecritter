<?php

declare(strict_types=1);

use App\Services\OperatorAlertConflict;
use Tests\Support\OperatorAlertQueueFixture;
use Tests\Support\OperatorAlertQueueNativePdo;

require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/OperatorAlertQueueFixture.php';

$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB server fixture configuration is required.\n");exit(1);
}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
$server=new PDO($dsn,$user,$password,$options);$database='sitecritter_alert_triage_test_'.bin2hex(random_bytes(8));$server->exec('CREATE DATABASE `'.$database.'`');
$passed=0;$pass=static function(string $label)use(&$passed):void{++$passed;echo '[PASS] MariaDB '.$label."\n";};
try{
    $pdo=new OperatorAlertQueueNativePdo($dsn.';dbname='.$database,$user,$password,$options);
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[]as$migration){$sql=file_get_contents($migration);test_assert_true(is_string($sql));$pdo->exec($sql);}
    $pdo->exec("INSERT INTO users(id,name,email,password_hash,is_active,created_at,updated_at) VALUES(1,'Synthetic owner','owner@example.invalid','unused',1,NOW(),NOW()),(2,'Synthetic delegate','delegate@example.invalid','unused',1,NOW(),NOW()),(3,'Ordinary admin','admin@example.invalid','unused',1,NOW(),NOW()),(4,'Customer','customer@example.invalid','unused',1,NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,1,NOW()),(3,1,NOW()),(4,2,NOW());
        UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1;INSERT INTO platform_super_admin_grants(user_id,granted_at) VALUES(2,NOW());
        INSERT INTO jobs(id,type,status,payload_json,attempts,max_attempts,available_at,created_at,updated_at) VALUES(10,'service.provision','failed','{\"private\":\"PRIVATE_JOB_PAYLOAD\"}',1,5,NOW(),NOW(),NOW())");
    $f=new OperatorAlertQueueFixture($pdo,false);$s=$f->service();
    $peerPdo=new PDO($dsn.';dbname='.$database,$user,$password,$options);$peer=new OperatorAlertQueueFixture($peerPdo,false);$other=$peer->service();
    for($id=100;$id<108;++$id){$f->insertAlert($id);}
    $f->insertAlert(108,'acknowledged','warning','job_queue',999,'2026-10-31 00:00:00');
    $tables=['operator_alerts','operator_alert_triage_heads','operator_alert_triage_events','audit_logs'];
    $state=static function()use($pdo,$tables):array{$result=[];foreach($tables as$table){$result[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);}return$result;};
    $act=static function(string$action,int$id=100,int$actor=1,?string$reason=null)use($s):array{$a=$s->detail($actor,$id)['alert'];return$s->act($actor,$id,$action,$a['revision'],$a['fingerprint'],$reason,true);};
    $private=static function(array$value):void{$json=json_encode($value,JSON_THROW_ON_ERROR);foreach(['PRIVATE','owner@example.invalid','delegate@example.invalid','SQLSTATE']as$secret){test_assert_true(!str_contains($json,$secret),'Private synthetic value reached a projected record.');}};

    $before=$state();test_assert_count(9,$s->listing(1)['alerts']);test_assert_count(9,$s->listing(2)['alerts']);
    foreach([3,4,999]as$actor){test_assert_throws(fn()=>$s->listing($actor),DomainException::class);}
    foreach(['customer_support_session','admin_customer_preview']as$key){$_SESSION[$key]=[];test_assert_throws(fn()=>$s->listing(1),DomainException::class);unset($_SESSION[$key]);}
    $private($s->listing(1));test_assert_true($before===$state());
    $pdo->exec(file_get_contents(dirname(__DIR__,2).'/migrations/083_operator_alert_triage.sql'));
    test_assert_true($before===$state());$pass('real083 is repeatable and direct owner/delegate reads make no writes or private projections');

    $overview = $s->overview(2);
    test_assert_same(8, $overview['open']);
    test_assert_same(['critical' => 0, 'error' => 8, 'warning' => 1], $overview['unresolved']);
    test_assert_same(range(108, 101), array_column($overview['alerts'], 'id'));
    test_assert_same(false, $overview['alerts'][0]['jobAvailable']);
    test_assert_same('Service setup', $overview['alerts'][1]['jobLabel']);
    test_assert_throws(fn() => $s->overview(3), DomainException::class);
    $private($overview);
    [$code, $headers, $body] = $f->dispatch('GET', '/admin');
    test_assert_same(200, $code);
    test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
    test_assert_true(str_contains($body, 'href="/admin/alerts/108"'));
    test_assert_true(!str_contains($body, 'href="/admin/alerts/100"'));
    test_assert_true(!str_contains($body, 'PRIVATE'));
    test_assert_same($before, $state());
    $pass('dashboard limits the latest alerts and keeps an independent redacted count without writes');

    $group = ['state'=>'open','severity'=>'error','source'=>'job:service.provision'];
    $queue = $s->listing(2, $group);
    $row = $s->detail(1, 104, $group);
    test_assert_same(range(107,100), array_column($queue['alerts'], 'id'));
    test_assert_same(8, $queue['patterns'][0]['count']);
    test_assert_same('Service setup', $row['alert']['jobLabel']);
    test_assert_same(['id'=>105, 'before'=>null], $row['navigation']['newer']);
    test_assert_same(['id'=>103, 'before'=>null], $row['navigation']['older']);
    $older = $s->detail(1, 104, $group, 105)['navigation'];
    test_assert_same(['id'=>105, 'before'=>null], $older['newer']);
    test_assert_same(['id'=>103, 'before'=>105], $older['older']);
    $private($queue);
    $private($row);
    test_assert_same($before, $state());
    $pdo->beginTransaction();
    try {
        $pdo->exec("UPDATE jobs SET type='SERVICE.PROVISION' WHERE id=10");
        test_assert_same([], $s->listing(1, $group)['alerts']);
        test_assert_same(null, $s->detail(1, 104, $group)['navigation']['position']);
    } finally { $pdo->rollBack(); }
    $pass('group filters and detail neighbors agree on job types with byte-exact matching');

    $pdo->beginTransaction();
    try {
        for ($id = 401; $id <= 520; ++$id) {
            $f->insertAlert($id, 'open', $id % 2 === 0 ? 'error' : 'info');
        }
        $snapshot = $state();
        $matches = $group + ['number'=>'10', 'since'=>'7d'];
        $third = $s->listing(2, $matches, 422);
        test_assert_same(472, $third['previousBefore']);
        $second = $s->listing(1, $matches, $third['previousBefore']);
        test_assert_same(range(470, 422, -2), array_column($second['alerts'], 'id'));
        test_assert_same(null, $second['previousBefore']);
        test_assert_same(422, $second['nextBefore']);
        test_assert_throws(fn () => $s->listing(3, $matches, 422), DomainException::class);
        $private($third);
        test_assert_same($snapshot, $state());
    } finally { $pdo->rollBack(); }
    $pass('service-alert pagination preserves filters and permissions across three pages without writes');

    $a=$s->detail(1,100)['alert'];$competing=$other->detail(2,100)['alert'];
    test_assert_same(0,$a['revision']);$first=$s->act(1,100,'acknowledge',0,$a['fingerprint'],null,true);
    test_assert_same(1,$first['revision']);$committed=$state();
    test_assert_throws(fn()=>$other->act(2,100,'resolve',0,$competing['fingerprint'],'fixed',true),OperatorAlertConflict::class);
    test_assert_true($committed===$state());test_assert_same($first,$other->detail(1,100)['alert']);
    test_assert_same($first,$other->act(1,100,'acknowledge',0,$a['fingerprint'],null,true));test_assert_true($committed===$state());
    $pass('two missing-head reviews produce only one committed head decision and bound replay emits no duplicate');

    test_assert_same(7, $s->overview(2)['open']);
    test_assert_same(8, $s->overview(2)['unresolved']['error']);
    $ack=$pdo->query('SELECT acknowledged_at,acknowledged_by_user_id FROM operator_alerts WHERE id=100')->fetch(PDO::FETCH_ASSOC);
    $resolved=$act('resolve',100,2,'fixed');test_assert_same('resolved',$resolved['status']);test_assert_same('acknowledged',$pdo->query('SELECT status FROM operator_alerts WHERE id=100')->fetchColumn());
    test_assert_same(7, $s->overview(2)['unresolved']['error']);
    $act('reopen',100,1,'needs_review');$act('acknowledge',100,2);
    test_assert_same(8, $s->overview(1)['unresolved']['error']);
    test_assert_same($ack,$pdo->query('SELECT acknowledged_at,acknowledged_by_user_id FROM operator_alerts WHERE id=100')->fetch(PDO::FETCH_ASSOC));
    test_assert_same(['acknowledge','reopen','resolve','acknowledge'],array_column($other->detail(1,100)['history'],'action'));
    $legacy=$pdo->query('SELECT acknowledged_at,acknowledged_by_user_id FROM operator_alerts WHERE id=108')->fetch(PDO::FETCH_ASSOC);
    $pdo->beginTransaction();
    try {
        for ($id = 401; $id <= 410; ++$id) { $f->insertAlert($id); }
        $s->overview(2);
        $pdo->exec("UPDATE operator_alert_triage_heads SET state='ACKNOWLEDGED' WHERE alert_id=100");
        test_assert_throws(fn () => $s->overview(2), OperatorAlertConflict::class);
        $pdo->exec("UPDATE operator_alert_triage_heads SET state='resolved',resolution_code='FIXED' WHERE alert_id=100");
        test_assert_throws(fn () => $s->overview(2), OperatorAlertConflict::class);
    } finally { $pdo->rollBack(); }
    $pass('inconsistent older alert decisions cannot silently suppress an unresolved count');
    $act('resolve',108,2,'no_action');$act('reopen',108,2,'needs_review');$act('acknowledge',108,2);
    test_assert_same($legacy,$pdo->query('SELECT acknowledged_at,acknowledged_by_user_id FROM operator_alerts WHERE id=108')->fetch(PDO::FETCH_ASSOC));
    $private($s->detail(1,100));$private($s->detail(1,108));$pass('state cycles preserve structured append-only decisions and first acknowledgements including historical rows');

    $old=$s->detail(1,101)['alert'];$peerPdo->exec("UPDATE operator_alerts SET status='acknowledged',acknowledged_at='2026-12-02 02:00:00',acknowledged_by_user_id=2 WHERE id=101");$before=$state();
    test_assert_throws(fn()=>$s->act(1,101,'acknowledge',0,$old['fingerprint'],null,true),OperatorAlertConflict::class);test_assert_true($before===$state());
    $fresh=$s->detail(1,101)['alert'];$receipt=$s->act(1,101,'resolve',0,$fresh['fingerprint'],'superseded',true);
    $peerPdo->exec("UPDATE operator_alerts SET acknowledged_at='2026-12-02 03:00:00' WHERE id=101");$before=$state();
    test_assert_throws(fn()=>$s->act(1,101,'resolve',0,$fresh['fingerprint'],'superseded',true),OperatorAlertConflict::class);test_assert_true($before===$state());
    test_assert_same('resolved',$other->detail(1,101)['alert']['status']);
    $act('reopen',101,1,'needs_review');$pass('legacy acknowledgement drift invalidates first-action and replay receipts while fresh deliberate correction remains possible');

    $a=$s->detail(1,102)['alert'];$before=$state();
    $pdo->exec("CREATE TRIGGER deny_alert_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try{test_assert_throws(fn()=>$other->act(1,102,'acknowledge',0,$a['fingerprint'],null,true),PDOException::class);}finally{$pdo->exec('DROP TRIGGER deny_alert_audit');}
    test_assert_true($before===$state());test_assert_true(!$peerPdo->inTransaction());$pass('audit insertion failure rolls back legacy state first acknowledgement head and history atomically');

    $peerPdo->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach(['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE','SELECT singleton FROM platform_owner WHERE singleton=1 FOR UPDATE','SELECT id FROM operator_alerts WHERE id=102 FOR UPDATE']as$lock){
        $pdo->beginTransaction();try{$pdo->query($lock)->fetchAll();test_assert_throws(fn()=>$other->act(1,102,'acknowledge',0,$a['fingerprint'],null,true),PDOException::class);}finally{$pdo->rollBack();}
        test_assert_true($before===$state());test_assert_true(!$peerPdo->inTransaction());
    }
    $act('acknowledge',102);$a=$s->detail(1,102)['alert'];$before=$state();
    $pdo->beginTransaction();try{$pdo->query('SELECT alert_id FROM operator_alert_triage_heads WHERE alert_id=102 FOR UPDATE')->fetchAll();test_assert_throws(fn()=>$other->act(1,102,'resolve',1,$a['fingerprint'],'fixed',true),PDOException::class);}finally{$pdo->rollBack();}
    test_assert_true($before===$state());$pass('overlapping authority alert and existing-head locks refuse unconfirmed competing writes');

    $raceId=107;$race=$s->detail(1,$raceId)['alert'];$racePeer=$other->detail(2,$raceId)['alert'];
    $countsBefore=[(int)$pdo->query('SELECT COUNT(*) FROM operator_alert_triage_heads')->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM operator_alert_triage_events')->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()];
    $childCode='require '.var_export(dirname(__DIR__).'/bootstrap.php',true).';require '.var_export(dirname(__DIR__).'/Support/OperatorAlertQueueFixture.php',true).';'. <<<'CHILD'
        $pdo=new PDO(getenv('ALERT_TRIAGE_CHILD_DSN'),getenv('ALERT_TRIAGE_CHILD_USER'),getenv('ALERT_TRIAGE_CHILD_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');$fixture=new Tests\Support\OperatorAlertQueueFixture($pdo,false);
        fwrite(STDOUT,"READY\n");fflush(STDOUT);
        try{$receipt=$fixture->service()->act((int)$argv[1],(int)$argv[2],'acknowledge',0,$argv[3],null,true);fwrite(STDOUT,"SAVED\n");}
        catch(App\Services\OperatorAlertConflict){fwrite(STDOUT,"CONFLICT\n");}
        catch(Throwable $error){fwrite(STDOUT,'ERROR:'.$error::class."\n");exit(1);}
        finally{$fixture->close();}
        CHILD;
    $childEnv=array_merge(getenv(),['ALERT_TRIAGE_CHILD_DSN'=>$dsn.';dbname='.$database,'ALERT_TRIAGE_CHILD_USER'=>$user,'ALERT_TRIAGE_CHILD_PASSWORD'=>$password]);
    $readLine=static function($pipe):string{$buffer='';$deadline=microtime(true)+15;stream_set_blocking($pipe,false);while(!str_contains($buffer,"\n")){test_assert_true(microtime(true)<$deadline,'Native race child did not finish within its bounded fixture deadline.');$read=[$pipe];$write=null;$except=null;$ready=stream_select($read,$write,$except,1);test_assert_true($ready!==false);if($ready>0){$part=fread($pipe,4096);test_assert_true($part!==false&&$part!=='','Native race child exited before its fixed outcome.');$buffer.=$part;}}return trim($buffer);};
    $children=[];$pdo->beginTransaction();$pdo->query('SELECT id FROM operator_alerts WHERE id='.$raceId.' FOR UPDATE')->fetchAll();
    try{
        foreach([[1,$race['fingerprint']],[2,$racePeer['fingerprint']]]as[$actor,$fingerprint]){$process=proc_open([PHP_BINARY,'-r',$childCode,(string)$actor,(string)$raceId,$fingerprint],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,$childEnv);test_assert_true(is_resource($process));fclose($pipes[0]);$children[]=[$process,$pipes[1],$pipes[2]];test_assert_same('READY',$readLine($pipes[1]));}
        $pdo->rollBack();$outcomes=[];
        foreach($children as[$process,$output,$errors]){$outcomes[]=$readLine($output);fclose($output);test_assert_same('',stream_get_contents($errors));fclose($errors);test_assert_same(0,proc_close($process));}
        $children=[];sort($outcomes);test_assert_same(['CONFLICT','SAVED'],$outcomes);
    }finally{if($pdo->inTransaction()){$pdo->rollBack();}foreach($children as[$process,$output,$errors]){proc_terminate($process);fclose($output);fclose($errors);proc_close($process);}}
    $countsAfter=[(int)$pdo->query('SELECT COUNT(*) FROM operator_alert_triage_heads')->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM operator_alert_triage_events')->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()];
    test_assert_same(array_map(static fn(int$value):int=>$value+1,$countsBefore),$countsAfter);test_assert_same(1,$s->detail(1,$raceId)['alert']['revision']);
    $pass('simultaneous native processes competing for an absent head produce one receipt one conflict and one atomic decision');

    $a=$s->detail(1,103)['alert'];
    foreach(['UPDATE users SET is_active=0 WHERE id=1','DELETE FROM user_roles WHERE user_id=1','UPDATE platform_owner SET user_id=2 WHERE singleton=1']as$change){
        $before=$state();$pdo->exec($change);test_assert_throws(fn()=>$other->act(1,103,'acknowledge',0,$a['fingerprint'],null,true),DomainException::class);
        $pdo->exec('UPDATE users SET is_active=1 WHERE id=1;DELETE FROM user_roles WHERE user_id=1;INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW());UPDATE platform_owner SET user_id=1 WHERE singleton=1');test_assert_true($before===$state());
    }
    $a=$s->detail(2,103)['alert'];$pdo->exec('DELETE FROM platform_super_admin_grants WHERE user_id=2');$before=$state();
    test_assert_throws(fn()=>$other->act(2,103,'acknowledge',0,$a['fingerprint'],null,true),DomainException::class);test_assert_true($before===$state());
    $pdo->exec('INSERT INTO platform_super_admin_grants(user_id,granted_at) VALUES(2,NOW())');$pass('committed admin role activation owner-binding and delegated-grant revocations prevent all mutations');

    $a=$s->detail(1,104)['alert'];$before=$state();$pdo->commitFault='before';
    test_assert_throws(fn()=>$s->act(1,104,'acknowledge',0,$a['fingerprint'],null,true),RuntimeException::class);test_assert_true($before===$state());test_assert_true(!$pdo->inTransaction());
    $pdo->commitFault='after';test_assert_throws(fn()=>$s->act(1,104,'acknowledge',0,$a['fingerprint'],null,true),RuntimeException::class);test_assert_true(!$pdo->inTransaction());$committed=$state();
    $receipt=$other->act(1,104,'acknowledge',0,$a['fingerprint'],null,true);test_assert_same(1,$receipt['revision']);test_assert_true($committed===$state());
    $pass('precommit failure and postcommit uncertainty produce no false receipt or duplicated reconciliation');

    $q=$pdo->prepare('UPDATE operator_alerts SET context_json=? WHERE id=105');$q->execute([str_repeat('PRIVATE_CONTEXT_SECRET',150000)]);
    $private($s->listing(1));$private($s->detail(1,105));$private($s->detail(1,108));test_assert_same(false,$s->detail(1,108)['alert']['jobAvailable']);
    foreach($pdo->query('SELECT context_json FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN)as$json){$value=json_decode($json,true,32,JSON_THROW_ON_ERROR);test_assert_true(is_array($value));$private($value);}
    $pass('huge raw context historical secrets and absent jobs remain safely projected with value-free audit metadata');

    $before=$state();$pdo->exec('RENAME TABLE audit_logs TO fixture_saved_alert_audit');
    try{$pdo->exec('CREATE TABLE audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,actor_user_id BIGINT UNSIGNED NULL,action VARCHAR(150) NOT NULL,entity_type VARCHAR(100) NOT NULL,entity_id BIGINT UNSIGNED NULL,context_json LONGTEXT NOT NULL,created_at DATETIME NOT NULL) ENGINE=MyISAM');$a=$s->detail(1,106)['alert'];test_assert_throws(fn()=>$other->act(1,106,'acknowledge',0,$a['fingerprint'],null,true),RuntimeException::class,'transactional');test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());}finally{$pdo->exec('DROP TABLE IF EXISTS audit_logs;RENAME TABLE fixture_saved_alert_audit TO audit_logs');}
    test_assert_true($before===$state());test_assert_true(!$peerPdo->inTransaction());$pass('nontransactional participant refuses action before any alert or audit write');

    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn());
    $pass('triage never creates jobs notifications provider actions or new captured alerts');
    echo 'Passed: '.$passed."; Failed: 0\n";
}finally{
    if(isset($pdo)&&$pdo->inTransaction()){$pdo->rollbackFault=false;$pdo->rollBack();}
    if(isset($peerPdo)&&$peerPdo->inTransaction()){$peerPdo->rollBack();}
    $server->exec('DROP DATABASE `'.$database.'`');
    if(isset($peer)){$peer->close();}if(isset($f)){$f->close();}
}
