<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/FrontendMaintenanceFixture.php';
require_once dirname(__DIR__).'/Support/FrontendIntegrationFixture.php';

function frontend_maintenance_executor(?Closure $effect=null): SiteCritter\Native\FrontendMaintenanceExecutor
{
    return new class($effect) implements SiteCritter\Native\FrontendMaintenanceExecutor {
        public function __construct(private readonly ?Closure $effect) {}
        public function assertAvailable(): void {}
        public function publish(App\Hosting\ClaimedJobAttempt $claim): array
        {
            if ($this->effect!==null) { return ($this->effect)($claim); }
            return ['generation'=>1,'manifest_sha256'=>str_repeat('a',64),'activation_allowed'=>false,'serving_proof'=>null];
        }
    };
}

return [
    'Frontend maintenance default cannot enqueue or claim effects' => static function(): void {
        [$app,$pdo]=frontend_maintenance_fixture();$service=new SiteCritter\Native\FrontendMaintenance($app);
        test_assert_throws(static fn()=>$service->enqueue(1,new App\Hosting\ClaimedJobAttempt(10,20)),RuntimeException::class,'frontend_maintenance_unavailable');
        test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());test_assert_same(1,(int)$pdo->query('SELECT intent_epoch FROM hosting_admission_fences')->fetchColumn());
    },
    'Frontend maintenance is a real new queue claim retaining held completed origin' => static function(): void {
        [$app,$pdo]=frontend_maintenance_fixture();$service=new SiteCritter\Native\FrontendMaintenance($app,frontend_maintenance_executor());
        $id=$service->enqueue(1,new App\Hosting\ClaimedJobAttempt(10,20));$job=$app->queue()->claimNext('synthetic-front-worker');test_assert_same($id,(int)$job['id']);
        test_assert_same('service.frontend_publish',$job['type']);test_assert_true((int)$job['attempt_id']>20);
        $authority=(new SiteCritter\Native\CurrentFrontendPublicationAuthority($pdo))->current($id,(int)$job['attempt_id']);test_assert_same(10,$authority['runtime_job_id']);test_assert_same(20,$authority['runtime_attempt_id']);
        $service->handle($job);test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services')->fetchColumn());test_assert_same([],$app->messages->notifications);
        test_assert_true($app->queue()->complete($id,(int)$job['attempt_id']));
        test_assert_throws(static fn()=>$service->handle($job),RuntimeException::class);
    },
    'Real queued maintenance claim crosses actual source dispatcher coordinator and admission while held' => static function(): void {
        [$app,$pdo]=frontend_maintenance_fixture();$service=new SiteCritter\Native\FrontendMaintenance($app,frontend_maintenance_executor(static function($claim) use($pdo): array {
            return frontend_cross_language('maintenance',$pdo,['job_id'=>$claim->jobId,'attempt_id'=>$claim->attemptId]);
        }));
        $id=$service->enqueue(1,new App\Hosting\ClaimedJobAttempt(10,20));$job=$app->queue()->claimNext('synthetic-front-worker');
        $result=$service->handle($job);test_assert_same(false,$result['activation_allowed']);test_assert_same(null,$result['serving_proof']);
        test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services')->fetchColumn());test_assert_same([],$app->messages->notifications);
        test_assert_true($app->queue()->complete($id,(int)$job['attempt_id']));
    },
    'Frontend maintenance requires completed provision and excludes builder/manual origins' => static function(): void {
        foreach (['running','builder','wrong-origin','foreign-service'] as $case) {
            [$app,$pdo]=frontend_maintenance_fixture();$service=new SiteCritter\Native\FrontendMaintenance($app,frontend_maintenance_executor());
            if ($case==='running') { $pdo->exec("UPDATE jobs SET status='running',reserved_by='synthetic-worker'; UPDATE job_attempts SET status='running'"); }
            if ($case==='builder') { $pdo->exec('UPDATE websites SET builder_enrolled=1'); }
            test_assert_throws(static fn()=>$service->enqueue($case==='foreign-service'?2:1,new App\Hosting\ClaimedJobAttempt(10,$case==='wrong-origin'?19:20)),RuntimeException::class);
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        }
    },
    'Pending frontend maintenance cannot be duplicated and claim retries require new exact attempt' => static function(): void {
        [$app,$pdo]=frontend_maintenance_fixture();$service=new SiteCritter\Native\FrontendMaintenance($app,frontend_maintenance_executor());$origin=new App\Hosting\ClaimedJobAttempt(10,20);
        $id=$service->enqueue(1,$origin);test_assert_throws(static fn()=>$service->enqueue(1,$origin),RuntimeException::class);
        $old=$app->queue()->claimNext('synthetic-front-worker');test_assert_true($app->queue()->fail($id,'Known synthetic before-effect refusal',true,(int)$old['attempt_id']));$pdo->exec("UPDATE jobs SET available_at='2000-01-01'");
        $next=$app->queue()->claimNext('synthetic-retry');test_assert_true($next['attempt_id']!==$old['attempt_id']);test_assert_throws(static fn()=>$service->handle($old),RuntimeException::class);$service->handle($next);
        test_assert_same(false,$app->queue()->complete($id,(int)$old['attempt_id']));
    },
    'Enrollment epoch suspension deletion and newer maintenance revoke a running frontend claim before effects' => static function(): void {
        foreach (['builder','epoch','suspend','suspend-state','delete','customer-delete','rebind','newer','foreign-payload','missing-attempt','foreign-attempt','interrupted','completed'] as $case) {
            [$app,$pdo]=frontend_maintenance_fixture();$calls=0;$service=new SiteCritter\Native\FrontendMaintenance($app,frontend_maintenance_executor(static function() use(&$calls): array { $calls++;throw new RuntimeException('unexpected_effect'); }));
            $id=$service->enqueue(1,new App\Hosting\ClaimedJobAttempt(10,20));$job=$app->queue()->claimNext('synthetic-front-worker');
            if ($case==='builder') { $pdo->exec('UPDATE websites SET builder_enrolled=1'); }
            if ($case==='epoch') { $pdo->exec('UPDATE hosting_admission_fences SET intent_epoch=intent_epoch+1'); }
            if ($case==='suspend') { $app->queue()->dispatch('service.suspend',['service_id'=>1,'expected_customer_id'=>2]); }
            if ($case==='delete') { $pdo->exec('DELETE FROM services'); }
            if ($case==='suspend-state') { $pdo->exec("UPDATE services SET status='suspending'"); }
            if ($case==='customer-delete') { $pdo->exec('DELETE FROM customers'); }
            if ($case==='rebind') { $pdo->exec('UPDATE services SET customer_id=3'); }
            if ($case==='missing-attempt') { unset($job['attempt_id']); }
            if ($case==='foreign-attempt') { $job['attempt_id']=20; }
            if ($case==='interrupted') { $pdo->exec("UPDATE job_attempts SET status='interrupted' WHERE job_id=".$id); }
            if ($case==='completed') { $app->queue()->complete($id,(int)$job['attempt_id']); }
            if ($case==='newer') { $app->queue()->dispatch('service.frontend_publish',$job['payload']); }
            if ($case==='foreign-payload') { $job['payload']['expected_customer_id']=3; }
            test_assert_throws(static fn()=>$service->handle($job),RuntimeException::class);test_assert_same(0,$calls);
        }
    },
    'Suspension after frontend effect prevents application result publication or activation' => static function(): void {
        [$app,$pdo]=frontend_maintenance_fixture();$executor=frontend_maintenance_executor(static function() use($app): array {
            $app->queue()->dispatch('service.suspend',['service_id'=>1,'expected_customer_id'=>2]);return ['generation'=>1,'manifest_sha256'=>str_repeat('a',64),'activation_allowed'=>false,'serving_proof'=>null];
        });$service=new SiteCritter\Native\FrontendMaintenance($app,$executor);$service->enqueue(1,new App\Hosting\ClaimedJobAttempt(10,20));$job=$app->queue()->claimNext('synthetic-front-worker');
        test_assert_throws(static fn()=>$service->handle($job),RuntimeException::class);test_assert_same([],$app->messages->notifications);
        test_assert_same('runtime_ready',$pdo->query('SELECT status FROM services')->fetchColumn());
    },
];
