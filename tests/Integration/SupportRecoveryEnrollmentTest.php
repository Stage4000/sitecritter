<?php
declare(strict_types=1);

use App\SupportDesk\Actor;
use App\SupportDesk\Desk;
use App\SupportDesk\Recovery;
use App\SupportDesk\RecoveryEnrollment;
use App\SupportDesk\Schema;
use App\SupportDesk\Settings;
use App\SupportDesk\SupportError;

require dirname(__DIR__).'/bootstrap.php';

/** Real MariaDB, with only transaction-outcome and process-barrier instrumentation. */
final class RecoveryEnrollmentNativePdo extends PDO
{
    public ?string $commitFault=null;
    public bool $beginFault=false;
    public bool $rollbackFault=false;
    public ?string $pausePrefix=null;
    public function beginTransaction():bool {return $this->beginFault?false:parent::beginTransaction();}
    public function commit():bool
    {
        $fault=$this->commitFault;$this->commitFault=null;
        if($fault==='before') {return false;}
        $result=parent::commit();
        if($fault==='after') {throw new RuntimeException('Synthetic unconfirmed recovery-enrollment commit.');}
        return $result;
    }
    public function rollBack():bool {return $this->rollbackFault?false:parent::rollBack();}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        if($this->pausePrefix!==null && str_starts_with(ltrim($query),$this->pausePrefix)) {
            $this->pausePrefix=null;echo "AUTHORIZED\n";flush();
            if(fgets(STDIN)!=="CONTINUE\n") {throw new RuntimeException('Native continuation missing.');}
        }
        return parent::prepare($query,$options);
    }
}

function recovery_enrollment_line($pipe):string
{
    $line='';$until=microtime(true)+15;stream_set_blocking($pipe,false);
    while(!str_contains($line,"\n")) {
        test_assert_true(microtime(true)<$until,'Native recovery child exceeded the bounded fixture deadline.');
        $read=[$pipe];$write=null;$except=null;$ready=stream_select($read,$write,$except,1);
        test_assert_true($ready!==false);
        if($ready>0) {$chunk=fread($pipe,8192);test_assert_true(is_string($chunk)&&$chunk!=='','Native child stopped before a fixed result.');$line.=$chunk;}
    }
    return trim($line);
}
function recovery_enrollment_status(callable $action,int $expected):void
{
    try {$action();throw new LogicException('Expected recovery enrollment denial.');}
    catch(SupportError $error) {test_assert_same($expected,$error->status);}
}

$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1' || !is_string($dsn) || !str_starts_with($dsn,'mysql:') || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    fwrite(STDERR,"Explicit disposable MariaDB DSN without dbname and MIGRATION_TEST_ALLOW_CREATE=1 required.\n");exit(1);
}
$user=(string)getenv('MIGRATION_TEST_USER');$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];

if(($argv[1]??'')==='--child') {
    $database=(string)getenv('SUPPORT_ENROLLMENT_TEST_DATABASE');
    if(preg_match('/\Asc_recovery_enrollment_[a-f0-9]{16}\z/D',$database)!==1) {exit(2);}
    $db=new RecoveryEnrollmentNativePdo($dsn.';dbname='.$database,$user,$password,$options);
    $db->exec('SET SESSION innodb_lock_wait_timeout=8');
    $input=json_decode((string)fgets(STDIN),true,16,JSON_THROW_ON_ERROR);
    $db->pausePrefix=$input['pause']??null;
    echo "READY\n";flush();if(fgets(STDIN)!=="GO\n") {exit(2);}
    try {
        $clock=static fn():int=>$input['now'];
        $result=match($input['action']) {
            'save'=>(new RecoveryEnrollment($db,$clock))->save('native-recovery-site',1,$input['conversation'],$input['capability'],$input['operation'],$input['state'],$input['proof']),
            'recover'=>(new Recovery($db,$clock))->recover('native-recovery-site',$input['creation'],$input['proof'],$input['operation'],$input['capability'],$input['replacement']),
            'settings'=>(new Settings($db))->change(1,'synthetic-manager-password',$input['operation'],$input['kind'],1,$input['version'],$input['data']),
            default=>throw new LogicException('Unexpected native child action.'),
        };
        echo json_encode(['status'=>200,'result'=>$result],JSON_THROW_ON_ERROR),"\n";
    } catch(Throwable $error) {echo json_encode(['status'=>$error instanceof SupportError?$error->status:503,'class'=>$error::class],JSON_THROW_ON_ERROR),"\n";}
    exit;
}

$server=new PDO($dsn,$user,$password,$options);$database='sc_recovery_enrollment_'.bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `'.$database.'`');$children=[];$passed=0;
$pass=static function(string $label)use(&$passed):void {++$passed;echo '[PASS] MariaDB '.$label."\n";};
try {
    $db=new RecoveryEnrollmentNativePdo($dsn.';dbname='.$database,$user,$password,$options);
    $peer=new PDO($dsn.';dbname='.$database,$user,$password,$options);$peer->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration) {$sql=file_get_contents($migration);test_assert_true(is_string($sql));$db->exec($sql);}
    Schema::install($db);Schema::install($db);
    test_assert_same('InnoDB',$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='support_recovery_enrollments'")->fetchColumn());
    $db->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic support customer','owner@example.invalid',NOW(),NOW()),(2,'Foreign support customer','foreign@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES(1,1,'Synthetic manager','manager@example.invalid','fixture',1,NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer');INSERT INTO user_roles VALUES(1,1,NOW());
        INSERT INTO support_workspaces VALUES(1,1,'Synthetic support',1,0),(2,2,'Foreign support',1,0);
        INSERT INTO support_members VALUES(1,1,'manager',1);
        INSERT INTO support_sites VALUES(1,1,'native-recovery-site','Synthetic site','https://fixture.example',1),(2,2,'foreign-recovery-site','Foreign site','https://foreign.example',1);
        INSERT INTO support_workspace_settings VALUES(1,1,2),(2,1,2)");
    $db->prepare('UPDATE users SET password_hash=? WHERE id=1')->execute([password_hash('synthetic-manager-password',PASSWORD_DEFAULT)]);
    $now=time();$clock=static fn():int=>$now;
    $desk=new Desk($db,$clock);$enrollment=new RecoveryEnrollment($db,$clock);
    $start=static function(string $original='')use($desk):array {
        $creation=bin2hex(random_bytes(16));$ticket=$desk->start('native-recovery-site',$creation,str_repeat('a',64),'Synthetic recovery topic','Synthetic first message',$original);
        return ['id'=>(int)$ticket['id'],'creation'=>$creation,'capability'=>str_repeat('a',64),'original'=>$original];
    };
    $state=static fn(array $ticket):array=>$enrollment->status('native-recovery-site',1,$ticket['id'],$ticket['capability']);
    $save=static function(array $ticket,string $proof,?string $operation=null,?array $expected=null)use($state,$enrollment):array {
        $expected??=$state($ticket);
        return $enrollment->save('native-recovery-site',1,$ticket['id'],$ticket['capability'],$operation??bin2hex(random_bytes(16)),$expected['state_token'],$proof);
    };
    $snapshot=static function(int $id)use($db):array {
        $out=[];
        foreach(['support_conversations','support_messages','support_events','support_requester_keys','support_recovery_enrollments'] as $table) {
            $column=$table==='support_conversations'?'id':'conversation_id';$q=$db->prepare('SELECT * FROM '.$table.' WHERE '.$column.'=? ORDER BY 1');$q->execute([$id]);
            $out[$table]=hash('sha256',json_encode($q->fetchAll(PDO::FETCH_ASSOC),JSON_THROW_ON_ERROR));
        }
        return $out;
    };
    $spawn=static function(array $input)use(&$children,$database):array {
        $env=getenv();$env['SUPPORT_ENROLLMENT_TEST_DATABASE']=$database;
        $child=proc_open([PHP_BINARY,'-d','zend.exception_ignore_args=1',__FILE__,'--child'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,$env);
        test_assert_true(is_resource($child));fwrite($pipes[0],json_encode($input,JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);
        test_assert_same('READY',recovery_enrollment_line($pipes[1]));$children[]=[$child,$pipes];return [$child,$pipes];
    };
    $finish=static function(array $worker):array {
        [$child,$pipes]=$worker;$result=json_decode(recovery_enrollment_line($pipes[1]),true,16,JSON_THROW_ON_ERROR);
        fclose($pipes[0]);fclose($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[2]);test_assert_same('', $errors);test_assert_same(0,proc_close($child));return $result;
    };
    $request=static fn(array $ticket,string $proof,string $operation,array $status):array=>['action'=>'save','now'=>$now,'conversation'=>$ticket['id'],'capability'=>$ticket['capability'],'proof'=>$proof,'operation'=>$operation,'state'=>$status['state_token']];
    $together=static function(array $a,array $b)use($spawn,$finish):array {
        $left=$spawn($a);$right=$spawn($b);fwrite($left[1][0],"GO\n");fflush($left[1][0]);fwrite($right[1][0],"GO\n");fflush($right[1][0]);return [$finish($left),$finish($right)];
    };
    $pass('explicit sidecar installation is repeatable and enrollment receipts use InnoDB without numbered migrations');

    $ticket=$start();$created=$now-3600;$db->prepare('UPDATE support_conversations SET created_at=? WHERE id=?')->execute([$created,$ticket['id']]);
    $before=$state($ticket);test_assert_same('absent',$before['state']);
    $statusKeys=array_keys($before);sort($statusKeys);test_assert_same(['access_expires','creation_id','recovery_expires','state','state_token'],$statusKeys);
    test_assert_same($created+2*86400,$before['recovery_expires']);$access=$before['access_expires'];
    $plain=str_repeat('b',64);$proof=hash('sha256',$plain);$operation=bin2hex(random_bytes(16));$result=$save($ticket,$proof,$operation,$before);
    test_assert_same('created',$result['action']);test_assert_same($created+2*86400,$result['recovery_expires']);test_assert_same($access,$result['access_expires']);
    $resultKeys=array_keys($result);sort($resultKeys);test_assert_same(['access_expires','action','conversation_id','creation_id','recovery_expires','workspace_id'],$resultKeys);
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_messages WHERE conversation_id='.(int)$ticket['id'])->fetchColumn());
    test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM support_events WHERE conversation_id='.(int)$ticket['id'])->fetchColumn());
    $frozen=$snapshot($ticket['id']);test_assert_same($result,$save($ticket,$proof,$operation,$before));test_assert_same($frozen,$snapshot($ticket['id']));
    recovery_enrollment_status(fn()=>$save($ticket,hash('sha256',str_repeat('c',64)),$operation,$before),409);
    test_assert_same($frozen,$snapshot($ticket['id']));
    foreach(['support_requester_keys','support_recovery_enrollments','support_events'] as $table) {
        $raw=json_encode($db->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC),JSON_THROW_ON_ERROR);test_assert_true(!str_contains($raw,$plain));
    }
    $pass('first late enrollment expires from conversation creation and exact receipt replay changes neither browser lifetime nor message event history');

    foreach(['',hash('sha256',str_repeat('e',64))] as $original) {
        $ticket=$start($original);$oldExpiry=$state($ticket)['recovery_expires'];
        $save($ticket,hash('sha256',str_repeat('c',64)));$replace=$save($ticket,hash('sha256',str_repeat('d',64)));
        test_assert_same('replaced',$replace['action']);test_assert_same($oldExpiry,$replace['recovery_expires']);
        $replay=$desk->start('native-recovery-site',$ticket['creation'],$ticket['capability'],'Synthetic recovery topic','Synthetic first message',$original);
        test_assert_same($ticket['id'],(int)$replay['id']);
        recovery_enrollment_status(fn()=>$desk->start('native-recovery-site',$ticket['creation'],$ticket['capability'],'Synthetic recovery topic','Synthetic first message',hash('sha256',str_repeat('d',64))),409);
        recovery_enrollment_status(fn()=>(new Recovery($db,$clock))->recover('native-recovery-site',$ticket['creation'],str_repeat('c',64),bin2hex(random_bytes(16)),str_repeat('f',64),str_repeat('1',64)),404);
        $recovered=(new Recovery($db,$clock))->recover('native-recovery-site',$ticket['creation'],str_repeat('d',64),bin2hex(random_bytes(16)),str_repeat('f',64),str_repeat('1',64));
        test_assert_same($ticket['id'],$recovered['conversation_id']);test_assert_same($oldExpiry,$recovered['recovery_expires']);
    }
    $pass('replacement retains absolute expiry and immutable original creation proof while only the current saved code can recover the same ticket');

    $ticket=$start();$first=$state($ticket);$op=bin2hex(random_bytes(16));$proof=hash('sha256',str_repeat('b',64));$firstResult=$save($ticket,$proof,$op,$first);
    $db->exec('UPDATE support_workspace_settings SET recovery_days=30,version=version+1 WHERE workspace_id=1');
    $replacement=$save($ticket,hash('sha256',str_repeat('c',64)));
    test_assert_same($firstResult['recovery_expires'],$replacement['recovery_expires']);
    test_assert_same($firstResult['access_expires'],$replacement['access_expires']);
    $unchanged=$snapshot($ticket['id']);recovery_enrollment_status(fn()=>$save($ticket,$proof,$op,$first),409);test_assert_same($unchanged,$snapshot($ticket['id']));
    $db->exec('UPDATE support_workspace_settings SET recovery_days=2,version=version+1 WHERE workspace_id=1');
    $pass('a longer new manager lifetime never extends an existing recovery or browser expiry and obsolete enrolled receipts cannot replace the current proof');

    foreach(['same','different'] as $mode) {
        $ticket=$start();$status=$state($ticket);$op=bin2hex(random_bytes(16));
        $a=$request($ticket,hash('sha256',str_repeat('b',64)),$op,$status);
        $b=$request($ticket,hash('sha256',str_repeat($mode==='same'?'b':'c',64)),$mode==='same'?$op:bin2hex(random_bytes(16)),$status);
        $results=$together($a,$b);$statuses=array_column($results,'status');sort($statuses);test_assert_same($mode==='same'?[200,200]:[200,409],$statuses);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_recovery_enrollments WHERE conversation_id='.(int)$ticket['id'])->fetchColumn());
        test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM support_events WHERE conversation_id='.(int)$ticket['id'])->fetchColumn());
        if($mode==='same') {test_assert_same($results[0]['result'],$results[1]['result']);}
    }
    $pass('real simultaneous enrollment processes serialize identical replay and competing state tokens into one key receipt and structural event');

    foreach(['same','different'] as $mode) {
        $ticket=$start();$save($ticket,hash('sha256',str_repeat('b',64)));$status=$state($ticket);$op=bin2hex(random_bytes(16));
        $a=$request($ticket,hash('sha256',str_repeat('c',64)),$op,$status);
        $b=$request($ticket,hash('sha256',str_repeat($mode==='same'?'c':'d',64)),$mode==='same'?$op:bin2hex(random_bytes(16)),$status);
        $results=$together($a,$b);$statuses=array_column($results,'status');sort($statuses);test_assert_same($mode==='same'?[200,200]:[200,409],$statuses);
        test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM support_recovery_enrollments WHERE conversation_id='.(int)$ticket['id'])->fetchColumn());
        test_assert_same(3,(int)$db->query('SELECT COUNT(*) FROM support_events WHERE conversation_id='.(int)$ticket['id'])->fetchColumn());
    }
    $pass('real simultaneous replacement writers preserve a single winning proof and immutable previous receipts without duplicate events');

    foreach(['enroll','replace'] as $phase) {
      foreach(['disabled','origin','revoke','site-disabled'] as $kind) {
        $ticket=$start();
        if($phase==='replace') {$save($ticket,hash('sha256',str_repeat('c',64)));}
        $status=$state($ticket);$input=$request($ticket,hash('sha256',str_repeat('b',64)),bin2hex(random_bytes(16)),$status);
        $input['pause']=$phase==='replace'?'UPDATE support_requester_keys':'INSERT INTO support_requester_keys';
        $worker=$spawn($input);fwrite($worker[1][0],"GO\n");fflush($worker[1][0]);test_assert_same('AUTHORIZED',recovery_enrollment_line($worker[1][1]));
        $version=(int)$db->query('SELECT version FROM support_workspace_settings WHERE workspace_id=1')->fetchColumn();
        $action=$kind==='disabled'?'workspace':($kind==='revoke'?'revoke-visitors':'site');
        $data=$kind==='disabled'?['name'=>'Synthetic support','enabled'=>true,'recovery_days'=>0]
            :($kind==='revoke'?['site'=>1]:['site'=>1,'name'=>'Synthetic site','origin'=>$kind==='origin'?'https://changed.example':'https://fixture.example','color'=>'#17654b','enabled'=>$kind!=='site-disabled']);
        test_assert_throws(fn()=>(new Settings($peer))->change(1,'synthetic-manager-password',bin2hex(random_bytes(16)),$action,1,$version,$data),PDOException::class,'Lock wait timeout');
        fwrite($worker[1][0],"CONTINUE\n");fflush($worker[1][0]);test_assert_same(200,$finish($worker)['status']);
        (new Settings($db))->change(1,'synthetic-manager-password',bin2hex(random_bytes(16)),$action,1,$version,$data);
        $expected=$kind==='disabled'?409:404;
        recovery_enrollment_status(fn()=>$enrollment->save('native-recovery-site',1,$ticket['id'],$ticket['capability'],$input['operation'],$status['state_token'],$input['proof']),$expected);
        if($kind==='disabled') {test_assert_same('unavailable',$state($ticket)['state']);}
        $db->exec("UPDATE support_workspace_settings SET recovery_days=2,version=version+1 WHERE workspace_id=1;UPDATE support_sites SET origin='https://fixture.example',enabled=1 WHERE id=1");
      }
    }
    $pass('fresh enrollment and replacement locks serialize manager recovery disable origin revocation and site disabling and deny every obsolete replay afterward');

    $ticket=$start(hash('sha256',str_repeat('b',64)));$status=$state($ticket);
    $input=$request($ticket,hash('sha256',str_repeat('c',64)),bin2hex(random_bytes(16)),$status);$input['pause']='UPDATE support_requester_keys';
    $writer=$spawn($input);fwrite($writer[1][0],"GO\n");fflush($writer[1][0]);test_assert_same('AUTHORIZED',recovery_enrollment_line($writer[1][1]));
    $recover=$spawn(['action'=>'recover','now'=>$now,'creation'=>$ticket['creation'],'proof'=>str_repeat('b',64),'operation'=>bin2hex(random_bytes(16)),'capability'=>str_repeat('d',64),'replacement'=>str_repeat('e',64)]);
    fwrite($recover[1][0],"GO\n");fflush($recover[1][0]);fwrite($writer[1][0],"CONTINUE\n");fflush($writer[1][0]);
    test_assert_same(200,$finish($writer)['status']);test_assert_same(404,$finish($recover)['status']);
    $ticket=$start(hash('sha256',str_repeat('b',64)));$status=$state($ticket);
    $recover=$spawn(['action'=>'recover','now'=>$now,'creation'=>$ticket['creation'],'proof'=>str_repeat('b',64),'operation'=>bin2hex(random_bytes(16)),'capability'=>str_repeat('d',64),'replacement'=>str_repeat('e',64),'pause'=>'UPDATE support_conversations']);
    fwrite($recover[1][0],"GO\n");fflush($recover[1][0]);test_assert_same('AUTHORIZED',recovery_enrollment_line($recover[1][1]));
    $writer=$spawn($request($ticket,hash('sha256',str_repeat('c',64)),bin2hex(random_bytes(16)),$status));fwrite($writer[1][0],"GO\n");fflush($writer[1][0]);
    fwrite($recover[1][0],"CONTINUE\n");fflush($recover[1][0]);test_assert_same(200,$finish($recover)['status']);test_assert_same(404,$finish($writer)['status']);
    $pass('real recover versus enrollment races in either lock order cannot resurrect an old code or preserve a rotated browser capability');

    foreach(['before','after','event','receipt','begin'] as $fault) {
        $ticket=$start();$status=$state($ticket);$before=$snapshot($ticket['id']);$op=bin2hex(random_bytes(16));$proof=hash('sha256',str_repeat('b',64));
        if($fault==='event') {$db->exec("CREATE TRIGGER enrollment_event_fault BEFORE INSERT ON support_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic event failure'");}
        elseif($fault==='receipt') {$db->exec("CREATE TRIGGER enrollment_receipt_fault BEFORE INSERT ON support_recovery_enrollments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic receipt failure'");}
        elseif($fault==='begin') {$db->beginFault=true;} else {$db->commitFault=$fault;}
        test_assert_throws(fn()=>$save($ticket,$proof,$op,$status),RuntimeException::class);
        $db->beginFault=false;
        if($fault==='event') {$db->exec('DROP TRIGGER enrollment_event_fault');}
        if($fault==='receipt') {$db->exec('DROP TRIGGER enrollment_receipt_fault');}
        if($fault==='after') {
            $committed=$snapshot($ticket['id']);$save($ticket,$proof,$op,$status);test_assert_same($committed,$snapshot($ticket['id']));
        } else {test_assert_same($before,$snapshot($ticket['id']));$save($ticket,$proof,$op,$status);}
    }
    $pass('key structural audit and durable receipt commit atomically across event receipt begin precommit and postcommit-unknown faults');

    $ticket=$start();$status=$state($ticket);$before=$snapshot($ticket['id']);$db->commitFault='before';$db->rollbackFault=true;
    test_assert_throws(fn()=>$save($ticket,hash('sha256',str_repeat('b',64)),bin2hex(random_bytes(16)),$status),RuntimeException::class);
    test_assert_true($db->inTransaction());$db->rollbackFault=false;test_assert_true($db->rollBack());
    test_assert_same($before,$snapshot($ticket['id']));
    $pass('an unconfirmed rollback never returns an activation receipt and requires explicit fixture cleanup before further work');

    $ticket=$start();$status=$state($ticket);$op=bin2hex(random_bytes(16));$proof=hash('sha256',str_repeat('b',64));$save($ticket,$proof,$op,$status);
    $db->prepare('UPDATE support_conversations SET requester_expires=? WHERE id=?')->execute([$now,$ticket['id']]);
    recovery_enrollment_status(fn()=>$save($ticket,$proof,$op,$status),404);
    $ticket=$start();$save($ticket,$proof);$live=$state($ticket);$db->prepare('UPDATE support_requester_keys SET revoked=1 WHERE conversation_id=?')->execute([$ticket['id']]);
    test_assert_same('unavailable',$state($ticket)['state']);recovery_enrollment_status(fn()=>$save($ticket,hash('sha256',str_repeat('c',64)),null,$live),409);
    $ticket=$start();$save($ticket,$proof);$live=$state($ticket);$db->prepare('UPDATE support_requester_keys SET expires_at=? WHERE conversation_id=?')->execute([$now,$ticket['id']]);
    test_assert_same('unavailable',$state($ticket)['state']);recovery_enrollment_status(fn()=>$save($ticket,hash('sha256',str_repeat('c',64)),null,$live),409);
    $pass('expired browser capability denies exact receipt replay and expired or revoked saved codes cannot be reenrolled');

    $ticket=$start();$status=$state($ticket);$before=$snapshot($ticket['id']);
    $db->exec('RENAME TABLE support_recovery_enrollments TO fixture_saved_recovery_enrollments');
    try {test_assert_throws(fn()=>$save($ticket,hash('sha256',str_repeat('b',64)),bin2hex(random_bytes(16)),$status),RuntimeException::class);
        test_assert_same(0,(int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='support_recovery_enrollments'")->fetchColumn());}
    finally {$db->exec('RENAME TABLE fixture_saved_recovery_enrollments TO support_recovery_enrollments');}
    test_assert_same($before,$snapshot($ticket['id']));
    $db->exec('ALTER TABLE support_recovery_enrollments ENGINE=MyISAM');
    try {test_assert_throws(fn()=>$save($ticket,hash('sha256',str_repeat('b',64)),bin2hex(random_bytes(16)),$status),RuntimeException::class);}
    finally {$db->exec('ALTER TABLE support_recovery_enrollments ENGINE=InnoDB');}
    test_assert_same($before,$snapshot($ticket['id']));
    $pass('missing or nontransactional enrollment receipt storage refuses without request-time DDL key mutation or partial structural events');

    $ticket=$start();$status=$state($ticket);$before=$snapshot($ticket['id']);
    recovery_enrollment_status(fn()=>$enrollment->status('foreign-recovery-site',1,$ticket['id'],$ticket['capability']),404);
    recovery_enrollment_status(fn()=>$enrollment->status('NATIVE-RECOVERY-SITE',1,$ticket['id'],$ticket['capability']),404);
    recovery_enrollment_status(fn()=>$enrollment->status('native-recovery-site',2,$ticket['id'],$ticket['capability']),404);
    recovery_enrollment_status(fn()=>$enrollment->status('native-recovery-site',1,$ticket['id'],str_repeat('f',64)),404);
    recovery_enrollment_status(fn()=>$enrollment->save('native-recovery-site',1,$ticket['id'],$ticket['capability'],'short',$status['state_token'],hash('sha256',str_repeat('b',64))),400);
    recovery_enrollment_status(fn()=>$enrollment->save('native-recovery-site',1,$ticket['id'],$ticket['capability'],bin2hex(random_bytes(16)),$status['state_token'],str_repeat('B',64)),400);
    test_assert_same($before,$snapshot($ticket['id']));
    $pass('current site workspace capability and canonical body fields cannot spoof another conversation or mutate storage on malformed input');
    echo 'Passed: '.$passed."; Failed: 0\n";
} finally {
    foreach($children as [$child,$pipes]) {
        foreach($pipes as $pipe) {if(is_resource($pipe)) {fclose($pipe);}}
        if(is_resource($child)) {proc_terminate($child);proc_close($child);}
    }
    $server->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
