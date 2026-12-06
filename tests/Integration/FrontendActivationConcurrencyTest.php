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

function activation_reproof_maintenance(App\Application $app): FrontendMaintenance
{
    $executor=new class implements SiteCritter\Native\FrontendMaintenanceExecutor {
        public function assertAvailable(): void {}
        public function publish(ClaimedJobAttempt $claim): array { throw new RuntimeException('synthetic_unused_reproof_executor'); }
    };return new FrontendMaintenance($app,$executor);
}
function activation_global_aba(PDO $pdo): void
{
    // Both real domain updates run migration022's global trigger; the route is
    // restored so own-host equality cannot hide epoch revocation.
    $pdo->exec("UPDATE domains SET domain_name='temporary.customer.invalid' WHERE id=1; UPDATE domains SET domain_name='site.customer.invalid' WHERE id=1");
}
function activation_claim_reproof($app,PDO $pdo,$observer,int $previous=1): array
{
    $observer->generation++;$id=activation_reproof_maintenance($app)->enqueueReproof(1,$previous);$job=$app->queue()->claimNext('synthetic-mariadb-reproof');test_assert_true(is_array($job));test_assert_same($id,(int)$job['id']);return $job;
}

if (($argv[1]??'')==='--worker') {
    $raw=stream_get_contents(STDIN,16385);test_assert_true(is_string($raw)&&strlen($raw)<=16384);
    $input=json_decode($raw,true,32,JSON_THROW_ON_ERROR);$action=$input['action'];
    test_assert_true(in_array($action,['activate','phase','suspend','delete','deliver','renew','reproof-enqueue'],true));
    $pdo=activation_database($serverDsn,$input['database']);$app=new FrontendMaintenanceApplication($pdo);
    // Explicit fake OS/profile/TLS/cohort observations. All database statements,
    // row locks, migration022 triggers and queue operations below are real MariaDB.
    $observer=new ActivationFixtureObserver($pdo);$activation=new FrontendActivation($app,$observer);$sink=new ActivationFixtureNoticeSink();
    try {
        if ($action==='activate'&&isset($input['job']['payload']['previous_activation_id'])) {
            $prior=(new FrontendActivationLedger($pdo))->historical((int)$input['job']['payload']['previous_activation_id']);$priorContext=FrontendActivationLedger::decode($prior['context_json']);$observer->generation=$priorContext['pins']['generation']+1;
        }
        if ($action==='activate') { $activation->run($input['job']); }
        elseif ($action==='phase') {
            ServiceLifecycleTransaction::run($pdo,1,static function(array $service) use($pdo,$input): void {
                $ledger=new FrontendActivationLedger($pdo);$ledger->current((int)$input['activation_id'],true);
                // This must wait on the separately held real ledger row. A lock
                // timeout must roll back every row acquired by this transaction.
                $ledger->phase((int)$input['activation_id'],'active-held','reproved',[]);
            });
        } elseif ($action==='reproof-enqueue') {
            activation_reproof_maintenance($app)->enqueueReproof(1,(int)$input['activation_id']);
        } elseif ($action==='suspend'||$action==='delete') {
            ServiceLifecycleTransaction::run($pdo,1,static function(array $service) use($pdo,$app,$action): void {
                (new FrontendActivationLedger($pdo))->lockFence(1);
                if ($action==='delete') { $pdo->exec('DELETE FROM services WHERE id=1'); }
                else { $pdo->exec("UPDATE services SET status='suspending' WHERE id=1");$app->queue()->dispatch('service.suspend',['service_id'=>1,'expected_customer_id'=>2]); }
            });
        } else {
            // Rehydrate only the explicitly synthetic observation seam in this
            // child; no claim that SQL receipt bytes prove actual serving state.
            $row=(new FrontendActivationLedger($pdo))->record((int)$input['activation_id']);
            $observer->published=FrontendActivationLedger::decode($row['receipt_json']);
            $observer->observed=$observer->published;$observer->observed['purpose']='observed-frontend-v2';
            if ((int)$row['lease_sequence']>0) { $observer->renewed=FrontendActivationLedger::decode($row['lease_json']);$observer->now=$observer->renewed['observed_ns']; }
            if ($action==='renew') { $activation->renew((int)$input['activation_id']); }else { $activation->deliverNotice((int)$input['activation_id'],$sink); }
        }
        $status='COMMITTED';
    } catch (PDOException $error) {
        if (($error->errorInfo[1]??null)!==1205) { throw $error; }
        test_assert_same(false,$pdo->inTransaction());$status='LOCKED';
    } catch (RuntimeException $error) {
        if (!in_array($error->getMessage(),['frontend_claim_refused','activation_claim','activation_revoked','activation_reconciliation_required','fpm_authority_refused','activation_fpm_revoked','activation_renewal_reconciliation','activation_renewal_changed','activation_reproof_not_revoked','activation_reproof_origin','activation_reproof_claim','activation_reproof_revoked','activation_reproof_rebinding','activation_ancestor_missing','activation_notice_reconciliation','frontend_ancestor_refused','activation_missing_or_superseded','frontend_maintenance_already_pending'],true)) { throw $error; }
        test_assert_same(false,$pdo->inTransaction());$status='REFUSED';
    }
    echo json_encode(['status'=>$status,'hold_called'=>in_array('hold',$observer->events,true),'sent'=>count($sink->sent),'renewal_published'=>in_array('renewal-publish',$observer->events,true)],JSON_THROW_ON_ERROR)."\n";exit(0);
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
activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation): void {
    $activation->run($job);$context=$pdo->query('SELECT context_json FROM hosting_frontend_activations WHERE id=1')->fetchColumn();$fpm=$pdo->query('SELECT * FROM hosting_admission_acceptance')->fetch(PDO::FETCH_ASSOC);$observer->expired=true;
    $observer->hook=static function(string $stage) use($database,$pdo): void {
        if ($stage==='renewal-observe') {
            ServiceLifecycleTransaction::run($pdo,1,static function(array $service) use($pdo,$database): void {
                (new FrontendActivationLedger($pdo))->lockFence(1);$reply=activation_competitor($database,'renew');test_assert_same('LOCKED',$reply['status']);test_assert_same(false,$reply['renewal_published']);
            });
        } elseif ($stage==='renewal-publish') {
            test_assert_same('pending',$pdo->query('SELECT renewal_state FROM hosting_frontend_activations WHERE id=1')->fetchColumn());
            foreach (['renew','reproof-enqueue'] as $action) { $reply=activation_competitor($database,$action);test_assert_same('REFUSED',$reply['status']);test_assert_same(false,$reply['renewal_published']); }
        }
    };
    test_assert_same(1,$activation->renew(1));$observer->hook=null;test_assert_same('accepted',$activation->deliveryStatus(1));
    test_assert_same($context,$pdo->query('SELECT context_json FROM hosting_frontend_activations WHERE id=1')->fetchColumn());test_assert_same($fpm,$pdo->query('SELECT * FROM hosting_admission_acceptance')->fetch(PDO::FETCH_ASSOC));
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
    echo "[PASS] Completed expired-lease renewal uses real SQL reservation locks and excludes competing renewal/reproof\n";
});

activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation): void {
    $activation->run($job);$sink=new ActivationFixtureNoticeSink();$activation->deliverNotice(1,$sink);$activation->renew(1);activation_global_aba($pdo);
    ServiceLifecycleTransaction::run($pdo,1,static function(array $service) use($pdo,$database): void {
        (new FrontendActivationLedger($pdo))->lockFence(1);$reply=activation_competitor($database,'reproof-enqueue');test_assert_same('LOCKED',$reply['status']);
    });
    $first=activation_competitor($database,'reproof-enqueue');test_assert_same('COMMITTED',$first['status']);
    $second=activation_competitor($database,'reproof-enqueue');test_assert_same('REFUSED',$second['status']);
    $next=$app->queue()->claimNext('synthetic-new-reproof');test_assert_true(is_array($next));$observer->generation=10;
    $epoch=(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id=1')->fetchColumn();$activation->run($next);
    $context=FrontendActivationLedger::decode($pdo->query('SELECT context_json FROM hosting_frontend_activations WHERE id=2')->fetchColumn());test_assert_same($epoch,$context['epoch_before']);test_assert_same($epoch,$context['epoch_after']);
    $observer->now+=1000000000;test_assert_same(1,$activation->renew(2));test_assert_same('accepted',$activation->deliveryStatus(2));
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());test_assert_same('sent',$pdo->query('SELECT status FROM hosting_frontend_activation_notices')->fetchColumn());
    test_assert_throws(static fn()=>$activation->deliverNotice(1,$sink),RuntimeException::class);test_assert_same(1,count($sink->sent));
    echo "[PASS] Global trigger ABA requires one claimed active reproof; successor renews without duplicate sent notice\n";
});

foreach (['suspend','delete'] as $action) {
    activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation) use($action): void {
        $activation->run($job);$observer->hook=static function(string $stage) use($database,$action): void {
            if ($stage==='renewal-publish') { $reply=activation_competitor($database,$action);test_assert_same('COMMITTED',$reply['status']); }
        };
        test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);test_assert_same('held',$activation->deliveryStatus(1));
        test_assert_same('pending',$pdo->query('SELECT renewal_state FROM hosting_frontend_activations WHERE id=1')->fetchColumn());
        $observer->hook=null;test_assert_throws(static fn()=>$activation->renew(1),RuntimeException::class);
        echo "[PASS] Concurrent $action during renewal retains pending uncertainty and denied delivery\n";
    });
    activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation) use($action): void {
        $activation->run($job);activation_global_aba($pdo);$next=activation_claim_reproof($app,$pdo,$observer);$observer->hook=static function(string $stage) use($database,$action): void {
            if ($stage==='observe') { $reply=activation_competitor($database,$action);test_assert_same('COMMITTED',$reply['status']); }
        };
        test_assert_throws(static fn()=>$activation->run($next),RuntimeException::class);test_assert_same('held',$activation->deliveryStatus(2));
        test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
        echo "[PASS] Concurrent $action revokes running reproof before accepted successor or new notice\n";
    });
}

activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation): void {
    $activation->run($job);activation_global_aba($pdo);$next=activation_claim_reproof($app,$pdo,$observer);
    test_assert_true($app->queue()->fail((int)$next['id'],'Known before-effect reproof refusal',true,(int)$next['attempt_id']));$pdo->exec('UPDATE jobs SET available_at=NOW() WHERE id='.(int)$next['id']);
    $retry=$app->queue()->claimNext('synthetic-reproof-replacement');test_assert_true(is_array($retry));test_assert_true((int)$retry['attempt_id']!==(int)$next['attempt_id']);
    $old=activation_competitor($database,'activate',$next);test_assert_same('REFUSED',$old['status']);test_assert_same(false,$old['hold_called']);
    $observer->hook=static function(string $stage) use($database,$retry): void {
        if ($stage==='hold') { $competing=activation_competitor($database,'activate',$retry);test_assert_same('REFUSED',$competing['status']);test_assert_same(false,$competing['hold_called']); }
    };
    $activation->run($retry);test_assert_same(false,$app->queue()->complete((int)$next['id'],(int)$next['attempt_id']));
    test_assert_same((int)$retry['attempt_id'],(int)$pdo->query('SELECT attempt_id FROM hosting_frontend_activations WHERE id=2')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
    echo "[PASS] Competing/replacement reproof attempts cannot adopt old or prepared successor work\n";
});

activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation) use($serverDsn): void {
    require_once dirname(__DIR__,2).'/native/current-frontend-inventory.php';
    require_once dirname(__DIR__,2).'/native/frontend-bridge.php';
    $readPdo=activation_database($serverDsn,$database);
    $reader=new SiteCritter\Native\CurrentAdmissionAuthority($readPdo,'panel.control.invalid');
    $inventory=new SiteCritter\Native\CurrentFrontendInventory($readPdo);
    $canonical=SiteCritter\Native\FrontendSourceBridge::canonical(
        $inventory->read((int)$job['id'],(int)$job['attempt_id'],'start')['inventory']);
    $observer->inputOverrides=['inventory_sha256'=>hash('sha256',$canonical)];
    $observer->hook=static function(string $stage) use($database,$pdo,$job,$reader,$inventory,$canonical): void {
        if ($stage!=='publish') { return; }
        $row=$pdo->query('SELECT * FROM hosting_frontend_activations')->fetch(PDO::FETCH_ASSOC);
        $receipt=FrontendActivationLedger::decode($row['receipt_json']);
        $identity=[(int)$row['id'],(int)$job['id'],(int)$job['attempt_id'],$receipt['generation'],
            hash('sha256',$row['context_json']),hash('sha256',$row['receipt_json'])];
        $request=frontend_activation_request();
        $projection=$reader->currentArmedProbe($request,...$identity);
        test_assert_same('running',$projection['activation_claim_status']);
        test_assert_same($identity[5],$projection['activation_receipt_sha256']);
        $held=static fn()=>$inventory->readArmedHold($request['host'],'panel.control.invalid',...$identity);
        test_assert_same(['context_json'=>$row['context_json'],'receipt_json'=>$row['receipt_json'],'inventory_json'=>$canonical],$held());
        $wrong=$identity;$wrong[5]=str_repeat('0',64);
        test_assert_throws(static fn()=>$inventory->readArmedHold($request['host'],'panel.control.invalid',...$wrong),
            RuntimeException::class,'frontend_inventory_armed_hold_refused');
        test_assert_throws(static fn()=>$inventory->readArmedHold('other.customer.invalid','panel.control.invalid',...$identity),
            RuntimeException::class,'admission_denied');
        test_assert_throws(static fn()=>$reader->currentActivated($request),RuntimeException::class,'admission_denied');
        $competing=activation_competitor($database,'suspend');
        test_assert_same('COMMITTED',$competing['status']);
        test_assert_throws(static fn()=>$reader->currentArmedProbe($request,...$identity),RuntimeException::class);
        test_assert_throws($held,RuntimeException::class,'admission_denied');
        throw new RuntimeException('private_probe_finished_without_publication');
    };
    test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'private_probe_finished_without_publication');
    test_assert_same('armed',$pdo->query('SELECT phase FROM hosting_frontend_activations')->fetchColumn());
    test_assert_same('held',$activation->deliveryStatus(1));
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
    echo "[PASS] Private armed SQL evidence and inventory refuse wrong identity and committed suspension without public admission\n";
});
activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation) use($serverDsn): void {
    require_once dirname(__DIR__,2).'/native/current-frontend-inventory.php';
    require_once dirname(__DIR__,2).'/native/frontend-bridge.php';
    $readPdo=activation_database($serverDsn,$database);
    $primary=new FrontendActivationLedger($readPdo);
    $inventory=new SiteCritter\Native\CurrentFrontendInventory($readPdo);
    $canonical=SiteCritter\Native\FrontendSourceBridge::canonical(
        $inventory->read((int)$job['id'],(int)$job['attempt_id'],'start')['inventory']);
    $observer->inputOverrides=['inventory_sha256'=>hash('sha256',$canonical)];
    $observer->hook=static function(string $stage) use($database,$job,$primary,$inventory,$canonical): void {
        if ($stage!=='hold') { return; }
        $row=$primary->record(1);
        $identity=[(int)$row['id'],(int)$job['id'],(int)$job['attempt_id'],hash('sha256',$row['context_json'])];
        test_assert_same($row['context_json'],$primary->currentPreparedHold(...$identity));
        test_assert_same(['context_json'=>$row['context_json'],'inventory_json'=>$canonical],$inventory->readPreparedHold(...$identity));
        test_assert_same('COMMITTED',activation_competitor($database,'suspend')['status']);
        test_assert_throws(static fn()=>$primary->currentPreparedHold(...$identity),RuntimeException::class);
        test_assert_throws(static fn()=>$inventory->readPreparedHold(...$identity),RuntimeException::class);
        throw new RuntimeException('prepared_hold_finished_without_effects');
    };
    test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'prepared_hold_finished_without_effects');
    test_assert_same('prepared',$pdo->query('SELECT phase FROM hosting_frontend_activations')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
    echo "[PASS] Prepared primary projection refuses after a separate committed suspension before root effects\n";
});

/** Exercise actual SQL reads through the constructor-only Python source. The
 * pipes, profile and owned filesystem are fixtures, never deployed wiring.
 * The Python peer and all its subprocesses have one bounded Linux deadline.
 */
foreach ([false,true] as $suspend) {
    activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation) use($serverDsn,$suspend): void {
        $readerPdo=activation_database($serverDsn,$database);
        $ledger=new FrontendActivationLedger($readerPdo);
        $inventory=new SiteCritter\Native\CurrentFrontendInventory($readerPdo);
        $canonical=SiteCritter\Native\FrontendSourceBridge::canonical(
            $inventory->read((int)$job['id'],(int)$job['attempt_id'],'start')['inventory']);
        $pipes=[];$diagnostics=tmpfile();
        test_assert_true(is_resource($diagnostics));
        $peer=proc_open(['timeout','--signal=TERM','--kill-after=2s','18s','python3',
            dirname(__DIR__).'/Fixtures/FrontendPreparedHoldPrimary.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>$diagnostics],$pipes);
        test_assert_true(is_resource($peer));
        try {
            $receive=static function() use($pipes): array {
                $line=fgets($pipes[1],65538);
                if (!is_string($line)||!str_ends_with($line,"\n")||strlen($line)>65536) {
                    throw new RuntimeException('prepared_hold_peer_packet');
                }
                return json_decode($line,true,16,JSON_THROW_ON_ERROR);
            };
            $send=static function(array $value) use($pipes): void {
                $data=json_encode($value,JSON_THROW_ON_ERROR)."\n";
                if (strlen($data)>65536||fwrite($pipes[0],$data)!==strlen($data)||!fflush($pipes[0])) {
                    throw new RuntimeException('prepared_hold_peer_send');
                }
            };
            $hello=$receive();test_assert_same(['profile_sha256'],array_keys($hello));
            $observer->inputOverrides=['inventory_sha256'=>hash('sha256',$canonical),
                'profile_sha256'=>FrontendActivationLedger::sha($hello['profile_sha256'])];
            $observer->hook=static function(string $stage) use($database,$job,$ledger,$inventory,$suspend,$send,$receive): void {
                if ($stage!=='hold') { return; }
                $row=$ledger->record(1);
                $identity=[(int)$row['id'],(int)$job['id'],(int)$job['attempt_id'],hash('sha256',$row['context_json'])];
                $send($identity);
                for ($read=1;$read<=4;$read++) {
                    test_assert_same(['read'=>$identity],$receive());
                    if ($suspend&&$read===4) {
                        test_assert_same('COMMITTED',activation_competitor($database,'suspend')['status']);
                        test_assert_throws(static fn()=>$inventory->readPreparedHold(...$identity),RuntimeException::class);
                        $send(['refused'=>true]);
                    } else {
                        $send($inventory->readPreparedHold(...$identity));
                    }
                }
                test_assert_same(['outcome'=>$suspend?'refused':'held','reads'=>4,'untouched'=>$suspend,'reservation'=>!$suspend],$receive());
                // The peer proved only a temporary held floor. Never let this
                // exercise advance the application ledger or publish anything.
                throw new RuntimeException('prepared_hold_peer_finished');
            };
            test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'prepared_hold_peer_finished');
        } finally {
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            $code=proc_close($peer);
            rewind($diagnostics);
            $error=(string)stream_get_contents($diagnostics,8192);
            fclose($diagnostics);
            if ($code!==0&&$error!=='') { fwrite(STDERR,$error); }
        }
        test_assert_same(0,$code,'Disposable E0 hold peer exit.');
        test_assert_same('prepared',$pdo->query('SELECT phase FROM hosting_frontend_activations')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
        echo $suspend
            ? "[PASS] Committed MariaDB suspension inside writer lease preserves the real disposable floor\n"
            : "[PASS] Real MariaDB prepared projection and actual local journal produce only a disposable held floor\n";
    });
}
$nativeAdmission=getenv('MIGRATION_TEST_NATIVE_ADMISSION')==='1';
if ($nativeAdmission) {
    test_assert_true(str_contains($serverDsn,'unix_socket='),'Native admission acceptance requires the disposable local MariaDB socket.');
    activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation) use($serverDsn): void {
        $activation->run($job);
        $password=bin2hex(random_bytes(24));
        $pdo->exec("CREATE USER 'sitecritter_admission'@'localhost' IDENTIFIED BY ".$pdo->quote($password));
        try {
            foreach (['services','customers','domains','websites','jobs','job_attempts','hosting_admission_fences','hosting_admission_acceptance','hosting_frontend_activations'] as $table) {
                $pdo->exec('GRANT SELECT ON `'.$database.'`.`'.$table."` TO 'sitecritter_admission'@'localhost'");
            }
            $reader=new PDO($serverDsn.';dbname='.$database,'sitecritter_admission',$password,
                [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
            $io=new NativeFactoryFixtureIO('mariadb-activated-admission','admission');
            $config=json_decode($io->data['/etc/sitecritter/native.json'],true,16,JSON_THROW_ON_ERROR);
            $config['admission_policy']='activation-v2';
            $io->data['/etc/sitecritter/native.json']=SiteCritter\Native\FrontendSourceBridge::canonical($config);
            $dbPath='/etc/sitecritter/native-admission-db.json';
            $io->data[$dbPath]=SiteCritter\Native\FrontendSourceBridge::canonical(['database'=>$database,'user'=>'sitecritter_admission','password'=>$password]);
            $accepted=json_decode($io->data['/etc/sitecritter/native.accepted.json'],true,16,JSON_THROW_ON_ERROR);
            $accepted['config_sha256']=hash('sha256',$io->data['/etc/sitecritter/native.json']);
            $accepted['db_configs']['admission']=hash('sha256',$io->data[$dbPath]);
            $io->data['/etc/sitecritter/native.accepted.json']=SiteCritter\Native\FrontendSourceBridge::canonical($accepted);
            $context=(new SiteCritter\Native\NativePrimaryFactory($io,new NativeFactoryFixtureConnector($reader)))->open();
            $bridge=new SiteCritter\Native\NativeSqlBridge($reader,$context->role,'panel.control.invalid',4,
                SiteCritter\Native\native_root_readiness($reader),$context->grantPolicy());
            $request=frontend_activation_request();$request['operation']='admit-activated';
            $result=$bridge->dispatch($request);$context->assertCurrent();
            test_assert_same(1,$result['activation_id']);test_assert_same('completed',$result['activation_claim_status']);
            test_assert_throws(static fn()=>$bridge->dispatch(frontend_activation_request()),RuntimeException::class);
            test_assert_throws(static fn()=>$reader->exec("UPDATE services SET status='suspended' WHERE id=1"),PDOException::class);
            test_assert_throws(static fn()=>$reader->query('SELECT * FROM hosting_frontend_activation_notices'),PDOException::class);
            $pdo->exec("UPDATE hosting_frontend_activations SET renewal_state='pending' WHERE id=1");
            test_assert_throws(static fn()=>$bridge->dispatch($request),RuntimeException::class);
            $pdo->exec("UPDATE hosting_frontend_activations SET renewal_state='clear' WHERE id=1");
            $pdo->exec('REVOKE SELECT ON `'.$database."`.`hosting_frontend_activations` FROM 'sitecritter_admission'@'localhost'");
            test_assert_throws(static fn()=>$context->assertCurrent(),RuntimeException::class);
            test_assert_throws(static fn()=>$bridge->dispatch($request),PDOException::class);
            echo "[PASS] Actual local MariaDB admission account validates the activated ledger, rejects legacy fallback, denies writes and notices, and observes renewal/grant revocation\n";
        } finally {
            $pdo->exec("DROP USER 'sitecritter_admission'@'localhost'");
        }
    });
}

// Only constructor and lease evidence: the fixture cannot advance from armed
// or claim the temporary storage measured real serving.
foreach ([false,true] as $revokeArmed) {
    activation_scenario($server,$serverDsn,static function(string $database,$app,PDO $pdo,$observer,array $job,$activation) use($serverDsn,$revokeArmed): void {
        $reader=activation_database($serverDsn,$database);
        $ledger=new FrontendActivationLedger($reader);
        $inventory=new SiteCritter\Native\CurrentFrontendInventory($reader);
        $inventoryJson=SiteCritter\Native\FrontendSourceBridge::canonical(
            $inventory->read((int)$job['id'],(int)$job['attempt_id'],'start')['inventory']);
        $pipes=[];$diagnostics=tmpfile();
        test_assert_true(is_resource($diagnostics));
        $peer=proc_open(['timeout','--signal=TERM','--kill-after=2s','20s','python3',
            dirname(__DIR__).'/Fixtures/FrontendArmedHoldPrimary.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>$diagnostics],$pipes);
        test_assert_true(is_resource($peer));
        $recv=static function() use($pipes): array {
            $line=fgets($pipes[1],65538);
            if (!is_string($line)||strlen($line)>65536||!str_ends_with($line,"\n")) {
                throw new RuntimeException('armed_peer_packet');
            }
            return json_decode($line,true,16,JSON_THROW_ON_ERROR);
        };
        $send=static function(array $value) use($pipes): void {
            $data=json_encode($value,JSON_THROW_ON_ERROR)."\n";
            if (strlen($data)>65536||fwrite($pipes[0],$data)!==strlen($data)||!fflush($pipes[0])) {
                throw new RuntimeException('armed_peer_send');
            }
        };
        try {
            $hello=$recv();test_assert_same(['profile_sha256'],array_keys($hello));
            $observer->inputOverrides=['inventory_sha256'=>hash('sha256',$inventoryJson),
                'profile_sha256'=>FrontendActivationLedger::sha($hello['profile_sha256'])];
            $observer->observationTransform=static function(array $observation) use($recv): array {
                $hashes=$recv();
                test_assert_same(['artifact_sha256','manifest_sha256'],array_keys($hashes));
                foreach ($hashes as $name=>$hash) { $observation[$name]=FrontendActivationLedger::sha($hash); }
                return $observation;
            };
            $observer->hook=static function(string $stage) use($database,$job,$ledger,$inventory,$inventoryJson,$revokeArmed,$send,$recv): void {
                if (!in_array($stage,['hold','observe','publish'],true)) { return; }
                $row=$ledger->record(1);
                if ($stage==='hold') {
                    $identity=[(int)$row['id'],(int)$job['id'],(int)$job['attempt_id'],hash('sha256',$row['context_json'])];
                    $send($identity);
                    for ($index=0;$index<4;$index++) {
                        test_assert_same(['e0'=>$identity],$recv());
                        $send($inventory->readPreparedHold(...$identity));
                    }
                    test_assert_same(['held'=>4],$recv());return;
                }
                if ($stage==='observe') {
                    test_assert_same('active-held',$row['phase']);
                    $send(['context_json'=>$row['context_json'],'inventory_json'=>$inventoryJson]);return;
                }
                test_assert_same('armed',$row['phase']);
                $context=FrontendActivationLedger::decode($row['context_json']);
                $host=frontend_activation_request()['host'];$panel='panel.sitecritter.invalid';
                $hash=hash('sha256',$row['receipt_json']);$send(['receipt_sha256'=>$hash]);
                $identity=[$host,$panel,(int)$row['id'],(int)$job['id'],(int)$job['attempt_id'],
                    $context['pins']['generation'],hash('sha256',$row['context_json']),$hash];
                $services=array_values(array_unique(array_column(json_decode($inventoryJson,true,16,JSON_THROW_ON_ERROR),'service_id')));
                sort($services,SORT_NUMERIC);
                $read=static fn()=>$inventory->readArmedHold(...$identity);
                foreach ([[],[0],[0,...$services],[0,...$services]] as $index=>$locks) {
                    test_assert_same(['e1'=>$identity,'leases'=>$locks],$recv());
                    if ($index===3&&$revokeArmed) {
                        test_assert_same('COMMITTED',activation_competitor($database,'suspend')['status']);
                        test_assert_throws($read,RuntimeException::class,'admission_denied');
                        $send(['refused'=>true]);
                    } else { $send($read()); }
                }
                test_assert_same(['outcome'=>$revokeArmed?'revoked':'current','reads'=>4,'floor'=>'held'],$recv());
                throw new RuntimeException('armed_peer_finished_without_serving');
            };
            test_assert_throws(static fn()=>$activation->run($job),RuntimeException::class,'armed_peer_finished_without_serving');
        } finally {
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            $code=proc_close($peer);rewind($diagnostics);
            $error=(string)stream_get_contents($diagnostics,8192);fclose($diagnostics);
            if ($code!==0&&$error!=='') { fwrite(STDERR,$error); }
        }
        test_assert_same(0,$code,'Disposable E1 hold peer exit.');
        test_assert_same('armed',$pdo->query('SELECT phase FROM hosting_frontend_activations')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activation_notices')->fetchColumn());
        echo $revokeArmed
            ? "[PASS] Committed MariaDB revocation under E1 source leases leaves exact root hold and zero notices\n"
            : "[PASS] Exact MariaDB E0 and E1 source reads share the original root hold without serving\n";
    });
}


echo 'Passed: '.(18+(int)$nativeAdmission)."; Failed: 0 (Disposable MariaDB, synthetic serving observations, and actual E0/E1 floor locks)\n";
