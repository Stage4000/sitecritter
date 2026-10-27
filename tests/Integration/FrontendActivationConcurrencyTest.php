<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/FrontendActivationFixture.php';

use App\Hosting\ClaimedJobAttempt;
use App\Services\ServiceLifecycleTransaction;
use SiteCritter\Native\FrontendActivation;
use SiteCritter\Native\FrontendActivationLedger;
use SiteCritter\Native\FrontendMaintenance;

// Only CI's explicitly opted-in disposable MariaDB server. No application
// configuration, native service, host observer, real tenant or message transport.
$serverDsn=getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($serverDsn)||$serverDsn===''||preg_match('/(?:^|;)dbname\s*=/i',$serverDsn)) {
    fwrite(STDERR,"Explicit disposable MariaDB fixture configuration is required.\n");exit(1);
}
$fixtureUser=(string)getenv('MIGRATION_TEST_USER');$fixturePassword=(string)getenv('MIGRATION_TEST_PASSWORD');

function activation_database(string $serverDsn,string $database): PDO
{
    if (preg_match('/\Asitecritter_activation_test_[a-f0-9]{12}\z/D',$database)!==1) { throw new RuntimeException('synthetic_database_name'); }
    $pdo=new PDO($serverDsn.';dbname='.$database,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=1');return $pdo;
}

if (($argv[1]??'')==='--worker') {
    $raw=stream_get_contents(STDIN,16385);test_assert_true(is_string($raw)&&strlen($raw)<=16384);
    $input=json_decode($raw,true,32,JSON_THROW_ON_ERROR);$action=$input['action'];
    test_assert_true(in_array($action,['activate','phase','suspend','deliver'],true));
    $pdo=activation_database($serverDsn,$input['database']);$app=new FrontendMaintenanceApplication($pdo);
    // Explicit fake OS/profile/TLS/cohort observations. All database statements,
    // row locks, migration022 triggers and queue operations below are real MariaDB.
    $observer=new ActivationFixtureObserver($pdo);$activation=new FrontendActivation($app,$observer);$sink=new ActivationFixtureNoticeSink();
    try {
        if ($action==='activate') { $activation->run($input['job']); }
        elseif ($action==='phase') {
            ServiceLifecycleTransaction::run($pdo,1,static function(array $service) use($pdo,$input): void {
                $ledger=new FrontendActivationLedger($pdo);$ledger->current((int)$input['activation_id'],true);
                // This must wait on the separately held real ledger row. A lock
                // timeout must roll back every row acquired by this transaction.
                $ledger->phase((int)$input['activation_id'],'active-held','reproved',[]);
            });
        } elseif ($action==='suspend') {
            ServiceLifecycleTransaction::run($pdo,1,static function(array $service) use($pdo,$app): void {
                (new FrontendActivationLedger($pdo))->lockFence(1);
                $pdo->exec("UPDATE services SET status='suspending' WHERE id=1");
                $app->queue()->dispatch('service.suspend',['service_id'=>1,'expected_customer_id'=>2]);
            });
        } else {
            // Rehydrate only the explicitly synthetic observation seam in this
            // child; no claim that SQL receipt bytes prove actual serving state.
            $row=(new FrontendActivationLedger($pdo))->record((int)$input['activation_id']);
            $observer->published=FrontendActivationLedger::decode($row['receipt_json']);
            $observer->observed=$observer->published;$observer->observed['purpose']='observed-frontend-v2';
            $activation->deliverNotice((int)$input['activation_id'],$sink);
        }
        $status='COMMITTED';
    } catch (PDOException $error) {
        if (($error->errorInfo[1]??null)!==1205) { throw $error; }
        test_assert_same(false,$pdo->inTransaction());$status='LOCKED';
    } catch (RuntimeException $error) {
        if (!in_array($error->getMessage(),['frontend_claim_refused','activation_claim','activation_revoked','activation_reconciliation_required','fpm_authority_refused','activation_fpm_revoked'],true)) { throw $error; }
        test_assert_same(false,$pdo->inTransaction());$status='REFUSED';
    }
    echo json_encode(['status'=>$status,'hold_called'=>in_array('hold',$observer->events,true),'sent'=>count($sink->sent)],JSON_THROW_ON_ERROR)."\n";exit(0);
}
if (count($argv)!==1) { throw new RuntimeException('synthetic_test_arguments'); }

/** Separate process/connection with bounded lock and pipe waits, following the
 * existing LifecycleConcurrencyTest fixture. No background worker survives it.
 */
function activation_competitor(string $database,string $action,array $job=[],int $activationId=1): array
{
    $deadline=hrtime(true)+10000000000;$child=null;$pipes=[];$exitCode=null;$closeCode=null;$output='';$error='';
    $payload=json_encode(['database'=>$database,'action'=>$action,'job'=>$job,'activation_id'=>$activationId],JSON_THROW_ON_ERROR);
    test_assert_true(strlen($payload)<=16384,'Disposable competitor input exceeded bound.');$offset=0;
    try {
        $child=proc_open([PHP_BINARY,__FILE__,'--worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        test_assert_true(is_resource($child),'Cannot start disposable MariaDB competitor.');
        foreach ($pipes as $pipe) { stream_set_blocking($pipe,false); }
        while (true) {
            $remaining=$deadline-hrtime(true);
            if ($remaining<=0) { throw new RuntimeException('Disposable competitor exceeded single ten-second deadline.'); }
            $read=[];$write=[];$except=[];
            foreach ([1,2] as $index) { if (isset($pipes[$index])) { $read[]=$pipes[$index]; } }
            if (isset($pipes[0])) { $write[]=$pipes[0]; }
            if ($read!==[]||$write!==[]) {
                if (stream_select($read,$write,$except,0,(int)min(50000,max(1,intdiv($remaining,1000))))===false) { throw new RuntimeException('Disposable competitor pipe selection failed.'); }
                foreach ($write as $pipe) {
                    $written=fwrite($pipe,substr($payload,$offset));
                    if ($written===false) { throw new RuntimeException('Disposable competitor input failed.'); }$offset+=$written;
                    if ($offset===strlen($payload)) { fclose($pipes[0]);unset($pipes[0]); }
                }
                foreach ($read as $pipe) {
                    $chunk=fread($pipe,8192);if ($chunk===false) { throw new RuntimeException('Disposable competitor output failed.'); }
                    $index=isset($pipes[1])&&$pipe===$pipes[1]?1:2;
                    if ($index===1) { $output.=$chunk; } else { $error.=$chunk; }
                    if (strlen($output)+strlen($error)>65536) { throw new RuntimeException('Disposable competitor output exceeded bound.'); }
                    if (feof($pipe)) { fclose($pipes[$index]);unset($pipes[$index]); }
                }
            } else { usleep((int)min(10000,max(1,intdiv($remaining,1000)))); }
            if ($exitCode===null) {
                $status=proc_get_status($child);
                // Preserve the first exit code: PHP8.2 may return -1 after this
                // observation reaps the child. Never signal that reaped PID.
                if (!$status['running']) { $exitCode=$status['exitcode']; }
            }
            if ($exitCode!==null&&!isset($pipes[1])&&!isset($pipes[2])) { break; }
        }
    } finally {
        if (is_resource($child)) {
            // No child spawns workers/host commands. Kill only an unreaped child
            // on timeout/exception, then close every pipe and reap it.
            if ($exitCode===null) { proc_terminate($child,9); }
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            $closeCode=proc_close($child);
        }
    }
    test_assert_same(0,$exitCode!==null&&$exitCode>=0?$exitCode:$closeCode,'Disposable activation competitor failed: '.$error);
    $reply=json_decode($output,true,16,JSON_THROW_ON_ERROR);test_assert_true(is_array($reply));return $reply;
}

/** A new random database per scenario; use actual migrations plus dormant DDL
 * only in this explicitly created fixture. Never touch deployed migration state.
 */
function activation_scenario(PDO $server,string $serverDsn,Closure $scenario): void
{
    $database='sitecritter_activation_test_'.bin2hex(random_bytes(6));$server->exec('CREATE DATABASE `'.$database.'`');
    $pdo=null;
    try {
        $pdo=activation_database($serverDsn,$database);
        foreach (glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration) { $pdo->exec((string)file_get_contents($migration)); }
        $pdo->exec((string)file_get_contents(dirname(__DIR__,2).'/native/frontend-activation-schema.sql'));
        $pdo->exec("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at) VALUES(2,'Synthetic activation','activation@example.invalid','active',NOW(),NOW());
            INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
            INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Synthetic plan',19.99,NOW(),NOW());
            INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(1,2,1,'Synthetic activation','website_hosting','queued','paid',NOW(),NOW())");
        $payload=json_encode(['service_id'=>1,'expected_customer_id'=>2],JSON_THROW_ON_ERROR);
        $q=$pdo->prepare("INSERT INTO jobs(id,type,status,payload_json,attempts,reserved_by,available_at,created_at,updated_at) VALUES(10,'service.provision','running',:payload,1,'synthetic-origin',NOW(),NOW(),NOW())");$q->execute(['payload'=>$payload]);
        $q=$pdo->prepare("INSERT INTO job_attempts(id,job_id,attempt_number,status,worker_name,payload_json,started_at) VALUES(20,10,1,'running','synthetic-origin',:payload,NOW())");$q->execute(['payload'=>$payload]);
        $pdo->exec("INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(1,2,1,'site.customer.invalid',1,'dns_ready',NOW(),NOW());
            INSERT INTO websites(service_id,name,site_path,created_at,updated_at) VALUES(1,'Synthetic','/var/lib/sitecritter/tenants/service-1/public',NOW(),NOW());
            UPDATE services SET status='runtime_ready' WHERE id=1;
            UPDATE jobs SET status='completed',reserved_by=NULL WHERE id=10; UPDATE job_attempts SET status='completed' WHERE id=20");
        $app=new FrontendMaintenanceApplication($pdo);$observer=new ActivationFixtureObserver($pdo);$activation=new FrontendActivation($app,$observer);
        $executor=new class implements SiteCritter\Native\FrontendMaintenanceExecutor {
            public function assertAvailable(): void {}
            public function publish(ClaimedJobAttempt $claim): array { throw new RuntimeException('synthetic_disabled_executor'); }
        };
        $id=(new FrontendMaintenance($app,$executor))->enqueue(1,new ClaimedJobAttempt(10,20));$job=$app->queue()->claimNext('synthetic-mariadb-activation');
        test_assert_true(is_array($job));test_assert_same($id,(int)$job['id']);
        $scenario($database,$app,$pdo,$observer,$job,$activation);
    } finally {
        if ($pdo instanceof PDO&&$pdo->inTransaction()) { $pdo->rollBack(); }
        $server->exec('DROP DATABASE `'.$database.'`');
    }
}

$server=new PDO($serverDsn,$fixtureUser,$fixturePassword,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);

activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation) use($serverDsn): void {
    $before=(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=1')->fetchColumn();
    $observer->hook=static function(string $stage) use($database,$pdo,$serverDsn): void {
        if ($stage!=='observe') { return; }
        $locker=activation_database($serverDsn,$database);$locker->beginTransaction();
        try {
            $locker->query('SELECT id FROM hosting_frontend_activations WHERE id=1 FOR UPDATE')->fetchColumn();
            $reply=activation_competitor($database,'phase');test_assert_same('LOCKED',$reply['status']);
            test_assert_same(false,$reply['hold_called']);test_assert_same(0,$reply['sent']);
            test_assert_same('active-held',$pdo->query('SELECT phase FROM hosting_frontend_activations WHERE id=1')->fetchColumn());
        } finally { if ($locker->inTransaction()) { $locker->rollBack(); } }
    };
    $activation->run($job);$context=FrontendActivationLedger::decode($pdo->query('SELECT context_json FROM hosting_frontend_activations WHERE id=1')->fetchColumn());
    test_assert_same($before,$context['epoch_before']);test_assert_same($before+1,$context['epoch_after']);
    test_assert_same($before+1,(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=1')->fetchColumn());
    test_assert_same('accepted',$pdo->query('SELECT phase FROM hosting_frontend_activations WHERE id=1')->fetchColumn());
    echo "[PASS] Real ledger row excludes competing phase writer; actual migration022 epoch edge reproves\n";
});

activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation): void {
    $observer->hook=static function(string $stage) use($database): void {
        if ($stage==='observe') { $reply=activation_competitor($database,'suspend');test_assert_same('COMMITTED',$reply['status']); }
    };
    test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class);
    test_assert_same('suspending',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
    test_assert_same('held',$activation->deliveryStatus(1));test_assert_same([],$app->messages->notifications);
    echo "[PASS] Separate committed suspension revokes in-flight E1 activation before acceptance or notice\n";
});

activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation): void {
    $activation->run($job);
    ServiceLifecycleTransaction::run($pdo,1,static function(array $service) use($pdo,$database,$app): void {
        (new FrontendActivationLedger($pdo))->lockFence(1);
        $reply=activation_competitor($database,'deliver');test_assert_same('LOCKED',$reply['status']);test_assert_same(0,$reply['sent']);
        $pdo->exec("UPDATE services SET status='suspending' WHERE id=1");
        $app->queue()->dispatch('service.suspend',['service_id'=>1,'expected_customer_id'=>2]);
    });
    $reply=activation_competitor($database,'deliver');test_assert_same('REFUSED',$reply['status']);test_assert_same(0,$reply['sent']);
    test_assert_same('pending',$pdo->query('SELECT status FROM hosting_frontend_activation_notices WHERE activation_id=1')->fetchColumn());
    test_assert_same('held',$activation->deliveryStatus(1));test_assert_same([],$app->messages->notifications);
    echo "[PASS] Notice claimant waits on owned service/fence; committed revocation prevents pending claim and send\n";
});

activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation): void {
    $observer->hook=static function(string $stage) use($database,$job): void {
        if ($stage!=='hold') { return; }$reply=activation_competitor($database,'activate',$job);
        test_assert_same('REFUSED',$reply['status']);test_assert_same(false,$reply['hold_called']);test_assert_same(0,$reply['sent']);
    };
    $activation->run($job);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
    echo "[PASS] Simultaneous same-exact-claim executor cannot adopt prepared activation or duplicate notice\n";
});

activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation): void {
    $pdo->beginTransaction();
    try {
        $pdo->query('SELECT id FROM jobs WHERE id='.(int)$job['id'].' FOR UPDATE')->fetchColumn();
        $reply=activation_competitor($database,'activate',$job);test_assert_same('LOCKED',$reply['status']);test_assert_same(false,$reply['hold_called']);
    } finally { $pdo->rollBack(); }
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());
    test_assert_true($app->queue()->fail((int)$job['id'],'Known before-effect disposable fixture refusal',true,(int)$job['attempt_id']));
    $pdo->exec('UPDATE jobs SET available_at=NOW() WHERE id='.(int)$job['id']);$next=$app->queue()->claimNext('synthetic-competing-new-attempt');test_assert_true(is_array($next));
    test_assert_true((int)$next['attempt_id']!==(int)$job['attempt_id']);
    $old=activation_competitor($database,'activate',$job);test_assert_same('REFUSED',$old['status']);test_assert_same(false,$old['hold_called']);
    $new=activation_competitor($database,'activate',$next);test_assert_same('COMMITTED',$new['status']);test_assert_same(true,$new['hold_called']);
    test_assert_same(false,$app->queue()->complete((int)$job['id'],(int)$job['attempt_id']));
    test_assert_same((int)$next['attempt_id'],(int)$pdo->query('SELECT attempt_id FROM hosting_frontend_activations')->fetchColumn());
    test_assert_same('completed',$pdo->query('SELECT status FROM job_attempts WHERE id='.(int)$next['attempt_id'])->fetchColumn());
    echo "[PASS] Real queue lock fences old worker; replacement exact attempt alone creates accepted activation\n";
});
echo "Passed: 5; Failed: 0 (MariaDB SQL contention with synthetic OS observations only)\n";
