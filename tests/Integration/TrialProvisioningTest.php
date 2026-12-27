<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';

use App\Application;
use App\Hosting\ClaimedJobAttempt;
use App\Hosting\RuntimeCapabilities;
use App\Hosting\RuntimeReceipt;
use App\Hosting\RuntimeTarget;
use App\Hosting\TrialEntitledHostingRuntime;
use App\Services\SignupTrialEnrollment;
use App\Services\SignupTrialTerms;
use App\Services\TrialProvisioning;

final class TrialQueueRuntimeFixture implements TrialEntitledHostingRuntime
{
    public bool $accepted=true;
    public bool $available=true;
    public int $checks=0;
    public ?Closure $duringPolicy=null;
    public bool $allowEffects=false;
    public ?Closure $duringEffect=null;
    public array $effects=[];
    public function assertTarget(RuntimeTarget $target):void {
        test_assert_true($target->serviceId>0&&$target->customerId>0);
        test_assert_true(str_ends_with($target->publicPath,'/service-'.$target->serviceId.'/public'));
    }
    public function capabilities():RuntimeCapabilities{return new RuntimeCapabilities($this->available,true,true,false);}
    public function assertTrialPolicyAccepted():void{
        $this->checks++;if($this->duringPolicy!==null){($this->duringPolicy)();}
        if(!$this->accepted){throw new RuntimeException('Synthetic trial policy not accepted.');}
    }
    public function reconcile(RuntimeTarget $target,string $state,string $operationId,?ClaimedJobAttempt $attempt=null):RuntimeReceipt{
        if(!$this->allowEffects){throw new LogicException('Queue admission must never perform runtime effects.');}
        $this->effects[]=[$target->serviceId,$state,$operationId,$attempt];
        if($this->duringEffect!==null){($this->duringEffect)();}
        return new RuntimeReceipt($target->fingerprint(),$operationId,$state,true);
    }
}
$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB configuration is required.\n");exit(1);
}
$configuration=static fn(string $database,string $sites):array=>['paths'=>['sites'=>$sites],'billing'=>['signup_trials_enabled'=>true],
    'db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>(string)getenv('MIGRATION_TEST_USER'),'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]];
if(($argv[1]??null)==='--queue'){
    $app=new Application($configuration($argv[2],$argv[4]),new TrialQueueRuntimeFixture());
    $app->db()->pdo()->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00')");
    $customer=(int)$argv[3];$_SESSION=['auth_user_id'=>$customer+100];file_put_contents($argv[6],'ready');
    try{echo json_encode(['job_id'=>(new TrialProvisioning($app))->queue($customer,1,$customer+100,$argv[5])],JSON_THROW_ON_ERROR);}
    catch(Throwable $error){echo json_encode(['error'=>$error->getMessage()],JSON_THROW_ON_ERROR);}exit;
}
$server=new PDO($dsn,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='sitecritter_trial_queue_'.bin2hex(random_bytes(8));$server->exec('CREATE DATABASE `'.$database.'`');
$sites=sys_get_temp_dir().'/sc-trial-queue-'.bin2hex(random_bytes(8));mkdir($sites,0700);
try{
    $runtime=new TrialQueueRuntimeFixture();$app=new Application($configuration($database,$sites),$runtime);$pdo=$app->db()->pdo();
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration){$sql=file_get_contents($migration);test_assert_true(is_string($sql));$pdo->exec($sql);}
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00')");
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO users(id,name,email,password_hash,created_at,updated_at) VALUES(1,'Owner','owner@example.invalid','fixture',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Trial website','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Trial plan',12.70,NOW(),NOW());
        INSERT INTO signup_trial_offers(plan_id,trial_days,revision,enabled,updated_by,created_at,updated_at) VALUES(1,14,1,1,1,NOW(),NOW())");
    $terms=SignupTrialTerms::fromPlan(['id'=>1,'name'=>'Trial plan','product_name'=>'Trial website','service_type'=>'website_hosting',
        'plan_active'=>1,'product_active'=>1,'price_monthly'=>'12.70','currency'=>'USD'],14,1);$hash=$terms->snapshot()['terms_sha256'];
    // Create existing contracts separately. The broker fixture can prepare a
    // recorded trial but must never be sufficient to sell a new website.
    $offers=new Application($configuration($database,$sites),new Tests\Support\BuilderOfferRuntime());
    $offers->db()->pdo()->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00')");
    $services=[];
    for($id=1;$id<=6;$id++){
        $pdo->prepare('INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(?,?,?,NOW(),NOW())')->execute([$id,'Fixture '.$id,'customer'.$id.'@example.invalid']);
        $pdo->prepare('INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(?,?,?,?,?,NOW(),NOW())')->execute([$id+100,$id,'Fixture '.$id,'user'.$id.'@example.invalid','fixture']);
        $pdo->prepare('INSERT INTO user_roles VALUES(?,2,NOW())')->execute([$id+100]);$_SESSION=['auth_user_id'=>$id+100];
        test_assert_throws(static fn()=>(new SignupTrialEnrollment($app))->start($id,1,$id+100,'1',$hash),
            RuntimeException::class,'no longer available');
        $services[$id]=(new SignupTrialEnrollment($offers))->start($id,1,$id+100,'1',$hash);
    }
    $queue=static function(int $id)use($app,$hash):int{$_SESSION=['auth_user_id'=>$id+100];return(new TrialProvisioning($app))->queue($id,1,$id+100,$hash);};
    $snapshot=static function()use($pdo):array{$out=[];foreach(['services','subscriptions','signup_trial_enrollments','service_events','jobs','audit_logs'] as $t){$out[$t]=$pdo->query('SELECT * FROM '.$t)->fetchAll();}return $out;};
    $runtime->accepted=false;$before=$snapshot();test_assert_throws(static fn()=>$queue(1),RuntimeException::class,'not accepted');test_assert_same($before,$snapshot());
    $runtime->available=false;test_assert_throws(static fn()=>$queue(1),RuntimeException::class,'runtime adapter');test_assert_same($before,$snapshot());
    $runtime->available=true;$runtime->accepted=true;$job=$queue(1);$once=$snapshot();$checks=$runtime->checks;
    test_assert_same('queued',$pdo->query('SELECT status FROM services WHERE customer_id=1')->fetchColumn());
    test_assert_same('trialing',$pdo->query('SELECT billing_status FROM services WHERE customer_id=1')->fetchColumn());
    test_assert_same('trialing',$pdo->query('SELECT status FROM subscriptions WHERE customer_id=1')->fetchColumn());
    test_assert_same($job,(int)$pdo->query('SELECT provisioning_job_id FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn());
    $runtime->accepted=false;test_assert_same($job,$queue(1));test_assert_same($checks,$runtime->checks);test_assert_same($once,$snapshot());
    $pdo->exec('UPDATE users SET is_active=0 WHERE id=101');test_assert_throws(static fn()=>$queue(1),RuntimeException::class,'active direct customer');
    $pdo->exec('UPDATE users SET is_active=1 WHERE id=101');test_assert_same($once,$snapshot());
    $_SESSION=['auth_user_id'=>102];test_assert_throws(static fn()=>(new TrialProvisioning($app))->queue(1,1,102,$hash),RuntimeException::class,'active direct customer');
    echo "Only accepted trial policy queues one intent; read-only replay survives policy outage but not revoked or foreign authority.\n";

    $runtime->accepted=true;$runtime->duringPolicy=static function()use($pdo):void{$pdo->exec('UPDATE users SET is_active=0 WHERE id=102');};
    test_assert_throws(static fn()=>$queue(2),RuntimeException::class,'active direct customer');test_assert_same($once,$snapshot());
    $pdo->exec('UPDATE users SET is_active=1 WHERE id=102');$runtime->duringPolicy=null;
    $pdo->exec("CREATE TRIGGER fixture_refuse_trial_queue BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN
        IF NEW.action='billing.signup_trial_provisioning_queued' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Late queue audit refusal'; END IF; END");
    test_assert_throws(static fn()=>$queue(2),PDOException::class,'Late queue audit refusal');$pdo->exec('DROP TRIGGER fixture_refuse_trial_queue');test_assert_same($once,$snapshot());
    $pdo->exec('RENAME TABLE audit_logs TO fixture_saved_audit');test_assert_throws(static fn()=>$queue(2),RuntimeException::class,'transactional');
    $pdo->exec('RENAME TABLE fixture_saved_audit TO audit_logs');test_assert_same($once,$snapshot());
    echo "Authority revoked during preflight, nontransactional storage and late grant/audit failures cannot leave a partial intent.\n";

    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-15 12:00:00')");test_assert_throws(static fn()=>$queue(3),RuntimeException::class,'already ended');
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00')");
    $_SESSION=['auth_user_id'=>104];(new SignupTrialEnrollment($app))->cancel(4,1,104,'1',$hash);$canceled=$snapshot();
    test_assert_throws(static fn()=>$queue(4),RuntimeException::class,'canceled');test_assert_same($canceled,$snapshot());
    $pdo->prepare('UPDATE services SET customer_id=2 WHERE id=?')->execute([$services[5]]);
    test_assert_throws(static fn()=>$queue(5),RuntimeException::class,'ownership changed');
    $pdo->prepare('UPDATE services SET customer_id=5 WHERE id=?')->execute([$services[5]]);
    $pdo->exec('UPDATE subscriptions SET current_amount=99.99 WHERE customer_id=5');test_assert_throws(static fn()=>$queue(5),RuntimeException::class,'accepted contract');
    $pdo->exec('UPDATE subscriptions SET current_amount=12.70 WHERE customer_id=5');
    $pdo->prepare('DELETE FROM jobs WHERE id=?')->execute([$job]);
    $missing=$snapshot();test_assert_throws(static fn()=>$queue(1),RuntimeException::class,'recorded trial job is missing');test_assert_same($missing,$snapshot());
    echo "Expired/canceled contracts, foreign services, mismatched subscriptions and deleted intents cannot obtain a new grant.\n";

    $tmp=$sites.'/race';mkdir($tmp,0700);$children=[];$pdo->beginTransaction();$pdo->query('SELECT id FROM customers WHERE id=6 FOR UPDATE');
    try{
        for($i=0;$i<2;$i++){
            $ready=$tmp.'/'.$i;$pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--queue',$database,'6',$sites,$hash,$ready],
                [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);test_assert_true(is_resource($process));fclose($pipes[0]);$children[]=[$process,$pipes,$ready];
        }
        $deadline=microtime(true)+10;while((!is_file($children[0][2])||!is_file($children[1][2]))&&microtime(true)<$deadline){usleep(10000);}
        test_assert_true(is_file($children[0][2])&&is_file($children[1][2]));$pdo->commit();$ids=[];
        foreach($children as [$process,$pipes,$ready]){
            stream_set_timeout($pipes[1],15);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);test_assert_same(0,proc_close($process),$error);
            $result=json_decode($output,true,512,JSON_THROW_ON_ERROR);test_assert_true(isset($result['job_id']),$output);$ids[]=$result['job_id'];unlink($ready);
        }
        test_assert_same(1,count(array_unique($ids)));test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=".$services[6]." AND event_type='signup_trial_provisioning_queued'")->fetchColumn());
    }finally{
        if($pdo->inTransaction()){$pdo->rollBack();}foreach($children as [$process,$pipes,$ready]){if(is_resource($process)){proc_terminate($process);proc_close($process);}if(is_file($ready)){unlink($ready);}}rmdir($tmp);
    }
    foreach(['orders','invoices','payments','websites'] as $t){test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn());}
    echo "Simultaneous setup requests return one durable intent without host effects, billing records or website adoption.\n";
    $runtime->allowEffects=true;
    $claimed=$app->queue()->claimNext('trial-effect-fixture');test_assert_true(is_array($claimed));
    test_assert_same($services[6],(int)$claimed['payload']['service_id']);
    $attempt=ClaimedJobAttempt::fromJob($claimed);$intent=(int)$claimed['id'];
    $service=$app->services()->forAdmin($services[6]);test_assert_true(is_array($service));
    $target=$app->hostingRuntime()->preflight($service,'provision');
    test_assert_throws(static fn()=>$app->hostingRuntime()->reconcile($target,'provision',null),\App\Hosting\HostingIntentChanged::class);
    test_assert_same([],$runtime->effects);
    $runtime->accepted=false;
    test_assert_throws(static fn()=>$app->hostingRuntime()->reconcile($target,'provision',$intent,$attempt),RuntimeException::class,'not accepted');
    test_assert_same([],$runtime->effects);$runtime->accepted=true;
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-15 12:00:00')");
    test_assert_throws(static fn()=>$app->hostingRuntime()->reconcile($target,'provision',$intent,$attempt),\App\Hosting\HostingIntentChanged::class);
    test_assert_same([],$runtime->effects);$pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00')");
    $app->hostingRuntime()->reconcile($target,'provision',$intent,$attempt);test_assert_same(1,count($runtime->effects));
    test_assert_true($runtime->effects[0][3]===$attempt);
    $confirmed=(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='hosting.runtime_confirmed'")->fetchColumn();test_assert_same(1,$confirmed);
    echo "Only a current claimed trial reaches the effect seam; manual calls, expired grants and revoked runtime policy never invoke it.\n";

    $runtime->duringEffect=static function()use($app,$hash):void{
        $_SESSION=['auth_user_id'=>106];(new SignupTrialEnrollment($app))->cancel(6,1,106,'1',$hash);
    };
    test_assert_throws(static fn()=>$app->hostingRuntime()->reconcile($target,'provision',$intent,$attempt),\App\Hosting\HostingIntentChanged::class);
    test_assert_same(2,count($runtime->effects));
    test_assert_same($confirmed,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='hosting.runtime_confirmed'")->fetchColumn());
    $write=static function()use($pdo,$services):void{$pdo->prepare("UPDATE services SET status='active' WHERE id=?")->execute([$services[6]]);};
    test_assert_throws(static fn()=>$app->hostingRuntime()->publishResult($service,'provision',$intent,$write,$attempt),\App\Hosting\HostingIntentChanged::class);
    test_assert_same('queued',$pdo->query('SELECT status FROM services WHERE customer_id=6')->fetchColumn());
    test_assert_same('trial_canceled',$pdo->query('SELECT billing_status FROM services WHERE customer_id=6')->fetchColumn());
    test_assert_same('canceled',$pdo->query('SELECT status FROM signup_trial_enrollments WHERE customer_id=6')->fetchColumn());
    test_assert_throws(static fn()=>$app->hostingRuntime()->reconcile($target,'provision',$intent,$attempt),\App\Hosting\HostingIntentChanged::class);
    test_assert_same(2,count($runtime->effects));$runtime->duringEffect=null;
    echo "Cancellation during an admitted effect prevents confirmation and active publication; subsequent attempts cannot reach the backend.\n";

    $second=$queue(2);$secondClaim=$app->queue()->claimNext('trial-disabled-fixture');test_assert_true(is_array($secondClaim));test_assert_same($second,(int)$secondClaim['id']);
    $disabledConfig=$configuration($database,$sites);$disabledConfig['billing']['signup_trials_enabled']=false;
    $disabled=new Application($disabledConfig,$runtime);$secondService=$disabled->services()->forAdmin($services[2]);test_assert_true(is_array($secondService));
    $secondTarget=$disabled->hostingRuntime()->preflight($secondService,'provision');$secondAttempt=ClaimedJobAttempt::fromJob($secondClaim);
    test_assert_throws(static fn()=>$disabled->hostingRuntime()->reconcile($secondTarget,'provision',$second,$secondAttempt),\App\Hosting\HostingIntentChanged::class);
    test_assert_throws(static fn()=>$disabled->hostingRuntime()->reconcile($secondTarget,'provision',null),\App\Hosting\HostingIntentChanged::class);
    test_assert_same(2,count($runtime->effects));
    echo "Turning off trial enablement revokes already queued marked attempts and cannot be bypassed through manual reconciliation.\n";

    // Traverse the same handler used by bin/worker.php, with a fake broker only.
    // No application directory, site file, provider or public activation is used.
    $runtime->accepted=true;$runtime->duringEffect=null;
    $workerJob=$queue(3);$workerClaim=$app->queue()->claimNext('trial-worker-fixture');
    test_assert_true(is_array($workerClaim));test_assert_same($workerJob,(int)$workerClaim['id']);
    $legacyRuntime=new class implements \App\Hosting\HostingRuntimeAdapter {
        public int $effects=0;
        public function capabilities():RuntimeCapabilities{return new RuntimeCapabilities(true,true,true,false);}
        public function reconcile(RuntimeTarget $target,string $state,string $operationId,?ClaimedJobAttempt $attempt=null):RuntimeReceipt{
            $this->effects++;
            throw new LogicException('Legacy worker must not receive trial effects.');
        }
    };
    $legacyWorker=new Application($configuration($database,$sites),$legacyRuntime);
    $legacyWorker->db()->pdo()->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00')");
    $beforePreparation=$snapshot();
    $assertUnchangedPreparation=static function()use($snapshot,$beforePreparation,$pdo,$sites,$legacyRuntime,$runtime):void{
        test_assert_same([],array_values(array_diff(scandir($sites),['.','..'])),'Rejected worker must not create tenant directories.');
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM websites')->fetchColumn());
        test_assert_same($beforePreparation,$snapshot());
        test_assert_same(0,$legacyRuntime->effects);
        test_assert_same(2,count($runtime->effects));
    };
    test_assert_throws(static fn()=>$legacyWorker->provisioning()->handle($workerClaim),RuntimeException::class,'Trial-aware runtime policy is unavailable');
    $assertUnchangedPreparation();
    $runtime->accepted=false;
    test_assert_throws(static fn()=>$app->provisioning()->handle($workerClaim),RuntimeException::class,'not accepted');
    $assertUnchangedPreparation();
    $runtime->accepted=true;
    echo "Worker rejects a legacy adapter or revoked trial runtime policy before filesystem or lifecycle preparation.\n";
    $app->provisioning()->handle($workerClaim);
    test_assert_true($app->queue()->complete($workerJob,(int)$workerClaim['attempt_id']));
    test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services WHERE customer_id=3')->fetchColumn());
    test_assert_same('trialing',$pdo->query('SELECT billing_status FROM services WHERE customer_id=3')->fetchColumn());
    test_assert_same('draft',$pdo->query('SELECT publish_status FROM websites WHERE service_id='.$services[3])->fetchColumn());
    test_assert_same(null,$pdo->query('SELECT published_at FROM websites WHERE service_id='.$services[3])->fetchColumn());
    test_assert_same('completed',$pdo->query('SELECT status FROM jobs WHERE id='.$workerJob)->fetchColumn());
    test_assert_same(3,count($runtime->effects));
    test_assert_same('queued',$pdo->query('SELECT status FROM notifications LIMIT 1')->fetchColumn());
    // Leave the real handler's email notice pending; this fixture never runs a delivery worker.
    $pdo->exec("UPDATE jobs SET available_at=DATE_ADD(NOW(),INTERVAL 1 DAY) WHERE type='notification.deliver' AND status='queued'");
    $revokedJob=$queue(5);$revokedClaim=$app->queue()->claimNext('trial-revoked-worker-fixture');
    test_assert_true(is_array($revokedClaim));test_assert_same($revokedJob,(int)$revokedClaim['id']);
    $runtime->duringEffect=static function()use($app,$hash):void {
        $_SESSION=['auth_user_id'=>105];(new SignupTrialEnrollment($app))->cancel(5,1,105,'1',$hash);
    };
    test_assert_throws(static fn()=>$app->provisioning()->handle($revokedClaim),\App\Hosting\HostingIntentChanged::class);
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM websites WHERE service_id='.$services[5])->fetchColumn());
    test_assert_same('trial_canceled',$pdo->query('SELECT billing_status FROM services WHERE customer_id=5')->fetchColumn());
    test_assert_same('canceled',$pdo->query('SELECT status FROM signup_trial_enrollments WHERE customer_id=5')->fetchColumn());
    foreach(['orders','invoices','payments','domains'] as $table){test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());}
    test_assert_same([],array_values(array_diff(scandir($sites),['.','..'])));
    echo "The actual worker handler completes a trial as runtime-ready with a draft website; cancellation during its fake broker effect cannot publish website metadata or a later failure over revocation.\n";
}finally{if(isset($pdo)&&$pdo->inTransaction()){$pdo->rollBack();}$server->exec('DROP DATABASE `'.$database.'`');rmdir($sites);}
