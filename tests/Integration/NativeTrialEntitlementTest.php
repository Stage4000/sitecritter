<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__,2).'/native/trial-entitlement.php';
require dirname(__DIR__,2).'/native/current-authority.php';
require dirname(__DIR__,2).'/native/current-fpm.php';
require dirname(__DIR__,2).'/native/current-admission.php';
require dirname(__DIR__,2).'/native/conditional-acceptance.php';
require dirname(__DIR__,2).'/native/sql-bridge.php';
require dirname(__DIR__,2).'/native/current-frontend-inventory.php';

require dirname(__DIR__).'/Support/FrontendActivationFixture.php';

use App\Application;
use App\Services\SignupTrialEnrollment;
use App\Services\SignupTrialTerms;
use SiteCritter\Native\TrialEntitlement;

$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB configuration is required.\n");exit(1);
}
$server=new PDO($dsn,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='sitecritter_trial_entitlement_'.bin2hex(random_bytes(8));$server->exec('CREATE DATABASE `'.$database.'`');
try{
    $config=['billing'=>['signup_trials_enabled'=>true],
        'db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>(string)getenv('MIGRATION_TEST_USER'),'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),
            'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]];
    $app=new Application($config);
    $pdo=$app->db()->pdo();
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration){$sql=file_get_contents($migration);test_assert_true(is_string($sql));$pdo->exec($sql);}
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-10-25 01:30:00')");
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'One','one@example.invalid',NOW(),NOW()),(2,'Two','two@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES
            (1,NULL,'Owner','owner@example.invalid','fixture',NOW(),NOW()),(2,1,'One','one@example.invalid','fixture',NOW(),NOW()),(3,2,'Two','two@example.invalid','fixture',NOW(),NOW());
        INSERT INTO user_roles VALUES(1,1,NOW()),(2,2,NOW()),(3,2,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Trial website','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Trial plan',12.70,NOW(),NOW());
        INSERT INTO signup_trial_offers(plan_id,trial_days,revision,enabled,updated_by,created_at,updated_at) VALUES(1,14,1,1,1,NOW(),NOW())");
    $terms=SignupTrialTerms::fromPlan(['id'=>1,'name'=>'Trial plan','product_name'=>'Trial website','service_type'=>'website_hosting',
        'plan_active'=>1,'product_active'=>1,'price_monthly'=>'12.70','currency'=>'USD'],14,1);
    $hash=$terms->snapshot()['terms_sha256'];$_SESSION=['auth_user_id'=>2];
    test_assert_throws(static fn()=>(new SignupTrialEnrollment($app))->start(1,1,2,'1',$hash),
        RuntimeException::class,'no longer available');
    // Seed a prior contract at the same instant. Keep the default application
    // for the queue and every native authority check below.
    $offers=new Application($config,new Tests\Support\BuilderOfferRuntime());
    $offers->db()->pdo()->exec("SET timestamp=UNIX_TIMESTAMP('2026-10-25 01:30:00')");
    $service=(new SignupTrialEnrollment($offers))->start(1,1,2,'1',$hash);
    $project=static function(bool $global=false)use($pdo,$service):array{
        $sql='SELECT s.id,s.customer_id'.TrialEntitlement::projectionSql($global).
            ' FROM services s JOIN customers c ON c.id=s.customer_id'.($global?' CROSS JOIN domains d':'').
            ' WHERE s.id=?'.($global?' ORDER BY d.id':'');
        $query=$pdo->prepare($sql);$query->execute([$service]);return $query->fetchAll();
    };
    $snapshot=static function()use($pdo):array{
        $state=[];foreach(['services','subscriptions','signup_trial_enrollments','service_events','jobs','job_attempts','audit_logs',
            'websites','domains','hosting_admission_acceptance','hosting_admission_fences'] as $table){$state[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();}return $state;
    };
    test_assert_same(false,TrialEntitlement::allows($project()[0]['trial_entitlement_json'],$service,1,1,$hash));
    // Synthetic queued provenance exercises the component; the lifecycle queue is wired separately.
    $job=$app->queue()->dispatch('service.provision',['service_id'=>$service,'expected_customer_id'=>1,'trial_terms_sha256'=>$hash],2);
    $claimed=$app->queue()->claimNext('trial-entitlement-fixture');test_assert_true(is_array($claimed));test_assert_same($job,(int)$claimed['id']);
    $pdo->prepare("UPDATE signup_trial_enrollments SET status='active',provisioning_job_id=?,provisioning_queued_at=UTC_TIMESTAMP() WHERE customer_id=1")->execute([$job]);
    $pdo->prepare("UPDATE services SET status='queued' WHERE id=?")->execute([$service]);
    $read=static fn():bool=>TrialEntitlement::allows($project()[0]['trial_entitlement_json'],$service,1,$job,$hash);
    $before=$snapshot();test_assert_true($read());test_assert_same($before,$snapshot());
    $request=['version'=>1,'operation'=>'prepare','job_id'=>$job,'attempt_id'=>(int)$claimed['attempt_id']];
    $legacy=new \SiteCritter\Native\CurrentPreparationAuthority($pdo);
    $trial=new \SiteCritter\Native\CurrentPreparationAuthority($pdo,true);
    test_assert_throws(static fn()=>$legacy->current($request),RuntimeException::class);
    $prepared=$trial->current($request);test_assert_same($service,$prepared['service_id']);test_assert_same(1,$prepared['customer_id']);
    test_assert_throws(static fn()=>$trial->current($request+['trial_entitlements'=>true]),RuntimeException::class);
    test_assert_same($before,$snapshot());
    echo "Native one-statement projection matches real enrollment consent and bound queued intent without data writes.\n";
    $subscriptionId=(int)$pdo->query('SELECT id FROM subscriptions WHERE service_id='.$service)->fetchColumn();

    foreach(['signup_trial_enrollments'=>['status'=>'canceled','canceled_at'=>'2026-10-25 01:30:00','provisioning_job_id'=>null],
        'subscriptions'=>['status'=>'active','current_amount'=>'99.99','customer_id'=>2,'next_invoice_at'=>'2026-11-08 01:30:01'],
        'services'=>['billing_status'=>'trial_canceled','customer_id'=>2,'parent_hold_service_id'=>$service,'suspension_reason'=>'Manual hold'],
        'customers'=>['status'=>'suspended']] as $table=>$changes){
        $key=$table==='signup_trial_enrollments'?'customer_id':'id';
        $id=$table==='services'?$service:($table==='subscriptions'?$subscriptionId:1);
        foreach($changes as $column=>$value){
            $old=$pdo->query('SELECT '.$column.' FROM '.$table.' WHERE '.$key.'='.$id)->fetchColumn();
            $update=$pdo->prepare('UPDATE '.$table.' SET '.$column.'=? WHERE '.$key.'=?');$update->execute([$value,$id]);
            test_assert_same(false,$read(),'Granted changed '.$table.'.'.$column);
            test_assert_throws(static fn()=>$trial->current($request),RuntimeException::class);
            $update->execute([$old,$id]);test_assert_true($read(),'Failed restored '.$table.'.'.$column);
        }
    }
    $pdo->prepare("UPDATE service_events SET event_type='other' WHERE service_id=?")->execute([$service]);test_assert_same(false,$read());
    $pdo->prepare("UPDATE service_events SET event_type='signup_trial_accepted' WHERE service_id=?")->execute([$service]);test_assert_true($read());
    echo "Fresh projections reject canceled, suspended, foreign, repriced, held and unproven states and recover only after restoration.\n";
    $oldPayload=$claimed['payload_json'];
    $changedPayload=json_encode(['service_id'=>$service,'expected_customer_id'=>1,'trial_terms_sha256'=>str_repeat('b',64)],JSON_THROW_ON_ERROR);
    $pdo->prepare('UPDATE jobs SET payload_json=? WHERE id=?')->execute([$changedPayload,$job]);
    $pdo->prepare('UPDATE job_attempts SET payload_json=? WHERE id=?')->execute([$changedPayload,$claimed['attempt_id']]);
    test_assert_throws(static fn()=>$trial->current($request),RuntimeException::class);
    $pdo->prepare('UPDATE jobs SET payload_json=? WHERE id=?')->execute([$oldPayload,$job]);
    $pdo->prepare('UPDATE job_attempts SET payload_json=? WHERE id=?')->execute([$oldPayload,$claimed['attempt_id']]);
    test_assert_same($prepared,$trial->current($request));

    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-11-08 01:29:59')");test_assert_true($read());
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-11-08 01:30:00')");test_assert_same(false,$read());
    test_assert_throws(static fn()=>$trial->current($request),RuntimeException::class);
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-10-25 01:30:00')");test_assert_true($read());
    $pdo->prepare("INSERT INTO domains(customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(1,?,'one.example.invalid',1,'dns_ready',NOW(),NOW()),(1,?,'alias.example.invalid',0,'dns_ready',NOW(),NOW())")
        ->execute([$service,$service]);
    $rows=$project(true);test_assert_same(2,count($rows));
    test_assert_true(TrialEntitlement::allows($rows[0]['trial_entitlement_json'],$service,1,$job,$hash));
    test_assert_same(null,$rows[1]['trial_entitlement_json']);
    echo "Database UTC boundary denies exactly at expiry; global inventory carries one bounded grant projection instead of one per domain.\n";

    $fpm=new \SiteCritter\Native\CurrentFpmAuthority($pdo,true);
    $legacyFpm=new \SiteCritter\Native\CurrentFpmAuthority($pdo);
    test_assert_throws(static fn()=>$legacyFpm->current($job,(int)$claimed['attempt_id'],'start'),RuntimeException::class);
    $state=$snapshot();$running=$fpm->current($job,(int)$claimed['attempt_id'],'start');
    test_assert_same($service,$running['service_id']);test_assert_same($state,$snapshot());
    $pdo->prepare("UPDATE jobs SET type='service.reactivate' WHERE id=?")->execute([$job]);
    test_assert_same(false,$read());test_assert_throws(static fn()=>$fpm->current($job,(int)$claimed['attempt_id'],'start'),RuntimeException::class);
    $pdo->prepare("UPDATE jobs SET type='service.provision' WHERE id=?")->execute([$job]);test_assert_true($read());
    $path='/var/lib/sitecritter/tenants/service-'.$service.'/public';
    $pdo->prepare('INSERT INTO websites(service_id,name,site_path,created_at,updated_at) VALUES(?,?,?,NOW(),NOW())')->execute([$service,'Native fixture',$path]);
    $pdo->prepare("UPDATE services SET status='active' WHERE id=?")->execute([$service]);
    $pdo->prepare("UPDATE jobs SET status='completed' WHERE id=?")->execute([$job]);
    $pdo->prepare("UPDATE job_attempts SET status='completed' WHERE id=?")->execute([$claimed['attempt_id']]);
    $fingerprint=hash('sha256',json_encode([$service,1,$path,'/var/lib/sitecritter/tenants/service-'.$service.'/data'],JSON_THROW_ON_ERROR));
    $hosts=hash('sha256',json_encode(['alias.example.invalid','one.example.invalid'],JSON_THROW_ON_ERROR));
    $pdo->prepare('INSERT INTO hosting_admission_acceptance VALUES(?,?,?,?,7,?,?,0)')->execute([$service,1,$job,$claimed['attempt_id'],$fingerprint,$hosts]);
    $reaccept=static function()use($pdo):void{
        $pdo->exec('UPDATE hosting_admission_acceptance h JOIN hosting_admission_fences f ON f.service_id=h.service_id SET h.intent_epoch=f.intent_epoch,f.generation_floor=h.generation');
    };
    $reaccept();
    $admission=new \SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.control.invalid',true);
    $legacyAdmission=new \SiteCritter\Native\CurrentAdmissionAuthority($pdo,'panel.control.invalid');
    $admit=['version'=>1,'operation'=>'admit','service_id'=>$service,'customer_id'=>1,'host'=>'one.example.invalid'];
    test_assert_throws(static fn()=>$legacyAdmission->current($admit),RuntimeException::class);
    $state=$snapshot();$binding=$admission->current($admit);test_assert_same($service,$binding['service_id']);test_assert_same($state,$snapshot());
    test_assert_same($service,$fpm->current($job,(int)$claimed['attempt_id'],'refresh')['service_id']);
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-11-08 01:30:00')");
    test_assert_throws(static fn()=>$admission->current($admit),RuntimeException::class);
    test_assert_throws(static fn()=>$fpm->current($job,(int)$claimed['attempt_id'],'refresh'),RuntimeException::class);
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-10-25 01:30:00')");
    $pdo->exec("UPDATE signup_trial_enrollments SET status='canceled' WHERE customer_id=1");
    test_assert_throws(static fn()=>$admission->current($admit),RuntimeException::class);
    test_assert_throws(static fn()=>$fpm->current($job,(int)$claimed['attempt_id'],'refresh'),RuntimeException::class);
    $pdo->exec("UPDATE signup_trial_enrollments SET status='active' WHERE customer_id=1");
    test_assert_same($binding,$admission->current($admit));
    echo "Explicit trial preparation, FPM and request readers share fresh entitlement; legacy readers deny and expiry/cancellation revoke the same binding.\n";

    $root=new class($binding) implements \SiteCritter\Native\RootReadiness {
        public int $calls=0;
        public ?Closure $duringRefresh=null;
        public function __construct(private readonly array $binding) {}
        public function refresh(int $jobId,int $attemptId):array {
            $this->calls++;
            test_assert_same($this->binding['job_id'],$jobId);
            test_assert_same($this->binding['attempt_id'],$attemptId);
            if($this->duringRefresh!==null){($this->duringRefresh)();}
            $copy=$this->binding;unset($copy['host']);return $copy;
        }
    };
    $bridge=new \SiteCritter\Native\NativeSqlBridge($pdo,'db','panel.control.invalid',64,$root,'legacy-trial-v1');
    $admissionBridge=new \SiteCritter\Native\NativeSqlBridge($pdo,'admission','panel.control.invalid',64,$root,'legacy-trial-v1');
    $paidBridge=new \SiteCritter\Native\NativeSqlBridge($pdo,'db','panel.control.invalid',64,$root);
    $refresh=['version'=>1,'operation'=>'refresh','job_id'=>$job,'attempt_id'=>(int)$claimed['attempt_id']];
    test_assert_same($fpm->current($job,(int)$claimed['attempt_id'],'refresh'),$bridge->dispatch($refresh));
    test_assert_throws(static fn()=>$paidBridge->dispatch($refresh+['trial_entitlements_version'=>1]),RuntimeException::class);
    test_assert_throws(static fn()=>$paidBridge->dispatch($refresh),RuntimeException::class);
    test_assert_same($binding,$admissionBridge->dispatch($admit));
    test_assert_throws(static fn()=>$admissionBridge->dispatch(array_replace($refresh,['operation'=>'publish'])),RuntimeException::class);
    test_assert_same([['job_id'=>$job,'attempt_id'=>(int)$claimed['attempt_id']]],$bridge->dispatch(['version'=>1,'operation'=>'candidates']));
    test_assert_same([],$paidBridge->dispatch(['version'=>1,'operation'=>'candidates']));
    $inventory=new \SiteCritter\Native\CurrentFrontendInventory($pdo,true);
    test_assert_same($service,$inventory->read($job,(int)$claimed['attempt_id'],'refresh')['authority']['service_id']);
    test_assert_throws(static fn()=>(new \SiteCritter\Native\CurrentFrontendInventory($pdo))->current($job,(int)$claimed['attempt_id'],'refresh'),RuntimeException::class);
    $publisher=new \SiteCritter\Native\ConditionalAdmissionAcceptance($pdo,$root,true,'/var/lib/sitecritter/tenants',true);
    $published=$publisher->publish($job,(int)$claimed['attempt_id']);
    test_assert_same(1,$root->calls);test_assert_same($binding['intent_epoch'],$published['intent_epoch']);
    test_assert_same($published,$bridge->dispatch(array_replace($refresh,['operation'=>'publish'])));
    test_assert_same(2,$root->calls);
    // A grant change between independently refreshed root and SQL publication
    // must refuse the handoff without changing the durable generation floor.
    $floor=$pdo->query('SELECT generation_floor FROM hosting_admission_fences WHERE service_id='.$service)->fetchColumn();
    $root->duringRefresh=static function()use($pdo):void{$pdo->exec("UPDATE signup_trial_enrollments SET status='canceled' WHERE customer_id=1");};
    test_assert_throws(static fn()=>$publisher->publish($job,(int)$claimed['attempt_id']),RuntimeException::class);
    test_assert_same($floor,$pdo->query('SELECT generation_floor FROM hosting_admission_fences WHERE service_id='.$service)->fetchColumn());
    test_assert_same(false,$pdo->inTransaction());
    test_assert_same([],$bridge->dispatch(['version'=>1,'operation'=>'candidates']));
    test_assert_throws(static fn()=>$inventory->read($job,(int)$claimed['attempt_id'],'refresh'),RuntimeException::class);
    test_assert_throws(static fn()=>$admissionBridge->dispatch($admit),RuntimeException::class);
    $root->duringRefresh=null;$pdo->exec("UPDATE signup_trial_enrollments SET status='active' WHERE customer_id=1");
    test_assert_same($published,$publisher->publish($job,(int)$claimed['attempt_id']));
    test_assert_same($binding,$admissionBridge->dispatch($admit));
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-11-08 01:30:00')");
    test_assert_same([],$bridge->dispatch(['version'=>1,'operation'=>'candidates']));
    test_assert_throws(static fn()=>$publisher->publish($job,(int)$claimed['attempt_id']),RuntimeException::class);
    test_assert_throws(static fn()=>$inventory->read($job,(int)$claimed['attempt_id'],'refresh'),RuntimeException::class);
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-10-25 01:30:00')");
    echo "Trusted trial SQL composition carries the same grant through inventory and conditional handoff; forged protocol fields, legacy composition, cancellation and expiry cannot reuse it.\n";

    // This source-only activation has no deployed queue factory. Seed its
    // documented claim in disposable SQL and keep all root observations fake.
    $pdo->exec((string)file_get_contents(dirname(__DIR__,2).'/native/frontend-activation-schema.sql'));
    $pdo->prepare("UPDATE services SET status='runtime_ready' WHERE id=?")->execute([$service]);
    $pdo->prepare('UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1 WHERE service_id=?')->execute([$service]);
    $epoch=(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences WHERE service_id='.$service)->fetchColumn();
    $activationJob=$app->queue()->dispatch('service.frontend_publish',['service_id'=>$service,'expected_customer_id'=>1,
        'origin_job_id'=>$job,'origin_attempt_id'=>(int)$claimed['attempt_id'],'intent_epoch'=>$epoch]);
    $activationClaim=$app->queue()->claimNext('synthetic-trial-activation');test_assert_true(is_array($activationClaim));
    test_assert_same($activationJob,(int)$activationClaim['id']);
    $observer=new ActivationFixtureObserver($pdo,true);
    $legacyActivation=new \SiteCritter\Native\FrontendActivation($app,$observer);
    test_assert_throws(static fn()=>$legacyActivation->run($activationClaim),RuntimeException::class);
    test_assert_same(['available'],$observer->events);
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM hosting_frontend_activations')->fetchColumn());
    $activation=new \SiteCritter\Native\FrontendActivation($app,$observer,true);
    test_assert_same('accepted',$activation->run($activationClaim)['public_delivery']);
    test_assert_same('accepted',$pdo->query('SELECT phase FROM hosting_frontend_activations')->fetchColumn());
    test_assert_true(in_array('refresh',$observer->events,true));
    test_assert_same($epoch+1,$admission->current($admit)['intent_epoch']);
    echo "Trusted trial frontend activation reaches conditional admission and accepted phase; default paid-only activation refuses it before hold, refresh or publication.\n";

    $queued=$pdo->query('SELECT provisioning_queued_at FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn();
    $pdo->prepare('DELETE FROM jobs WHERE id=?')->execute([$job]);
    test_assert_same(null,$pdo->query('SELECT provisioning_job_id FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn());
    test_assert_same($queued,$pdo->query('SELECT provisioning_queued_at FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn());
    test_assert_same(false,$read());
    echo "Deleted intent leaves queued provenance consumed and cannot authorize a replacement job implicitly.\n";
}finally{if(isset($pdo)&&$pdo->inTransaction()){$pdo->rollBack();}$server->exec('DROP DATABASE `'.$database.'`');}
