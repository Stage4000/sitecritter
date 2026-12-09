<?php
declare(strict_types=1);
use App\Services\BuilderService;
use App\Services\ServiceOperationsService;
use App\Services\ImportService;
use App\Services\BillingService;
use Tests\Support\HostingOnlyApplication;
require_once dirname(__DIR__) . '/Support/HostingOnlyFakes.php';

function hosting_only_fixture(callable $test, int $builderEnabled = 0): void
{
    $root = sys_get_temp_dir() . '/sitecritter-hosting-' . bin2hex(random_bytes(8));
    mkdir($root, 0700);
    file_put_contents($root . '/index.html', 'Customer homepage');
    file_put_contents($root . '/index.php', '<?php echo "Customer";');
    file_put_contents($root . '/.htaccess', 'DirectoryIndex index.php');
    try { $test(new HostingOnlyApplication($builderEnabled, $root), $root); }
    finally { foreach (glob($root . '/*') as $path) { unlink($path); } unlink($root . '/.htaccess'); rmdir($root); }
}

$tests = [];
$tests['Hosting-only direct import rejects before moving source or queuing work'] = static function (): void {
    hosting_only_fixture(static function ($app,$root): void {
        test_assert_throws(static fn()=>(new ImportService($app))->queueSiteImport(1,1,
            ['error'=>UPLOAD_ERR_OK,'name'=>'fixture.html','tmp_name'=>$root.'/index.html'],null),
            RuntimeException::class,'does not include the website builder');
        test_assert_same('Customer homepage',file_get_contents($root.'/index.html'));
        test_assert_same([],$app->jobs->dispatches);
    });
};
$tests['Queued imports recheck hosting-only entitlement before parsing or website mutation'] = static function (): void {
    hosting_only_fixture(static function ($app,$root): void {
        $statement=$app->db()->pdo()->prepare("INSERT INTO import_jobs (id,service_id,website_id,storage_path,original_filename,status) VALUES (1,1,1,:path,'fixture.html','queued')");
        $statement->execute(['path'=>$root.'/index.html']);
        test_assert_throws(static fn()=>(new ImportService($app))->handle(['payload'=>['import_job_id'=>1]]),RuntimeException::class,'does not include the website builder');
        test_assert_same('failed',$app->db()->pdo()->query('SELECT status FROM import_jobs')->fetchColumn());
        test_assert_same('Customer homepage',file_get_contents($root.'/index.html'));
    });
};
$tests['Mixed billing suspension sweep audits unsupported hosting and continues to builder and email services'] = static function (): void {
    $app=new Tests\Support\MixedBillingApplication(0,'/unused');
    $app->query->servicesById[2]=['id'=>2,'customer_id'=>1,'service_type'=>'website_hosting','builder_enabled'=>1,'status'=>'active','website'=>['builder_enrolled'=>1]];
    $app->query->servicesById[3]=['id'=>3,'customer_id'=>1,'service_type'=>'email_service','builder_enabled'=>0,'status'=>'active'];
    $candidates = [];
    $admit = static function (int $service, int $invoice, int $customer, int $grace) use (&$candidates): bool {
        $candidates[] = [$service, $invoice, $customer, $grace];
        return true;
    };
    (new ReflectionMethod(BillingService::class,'collectBillingSuspensions'))->invoke(new BillingService($app), $admit);
    test_assert_same([[2,2,1,7],[3,3,1,7]],$candidates);
    test_assert_same([], $app->jobs->dispatches);
    test_assert_same('billing.suspension_blocked',$app->audit()->logs[0]['action']);
    test_assert_same(1,$app->audit()->logs[0]['entity_id']);
};
$tests['Hosting-only plans reject direct customer builder access'] = static function (): void {
    hosting_only_fixture(static function ($app): void {
        test_assert_throws(static fn()=>(new BuilderService($app))->websiteForCustomerService(1,1), RuntimeException::class, 'does not include the website builder');
    });
};
$tests['Hosting-only output sync preserves custom HTML, PHP and routing files even when suspended'] = static function (): void {
    hosting_only_fixture(static function ($app,$root): void {
        foreach (['active','suspending','suspended'] as $status) {
            $app->query->servicesById[1]['status']=$status;
            (new BuilderService($app))->syncPublishedOutputForService(1);
            test_assert_same('Customer homepage',file_get_contents($root.'/index.html'));
            test_assert_same('<?php echo "Customer";',file_get_contents($root.'/index.php'));
            test_assert_same('DirectoryIndex index.php',file_get_contents($root.'/.htaccess'));
        }
    });
};
foreach (['suspendPublishedSiteForService','restorePublishedSiteForService'] as $method) {
    $tests['Hosting-only builder lifecycle refuses unsafe output replacement: '.$method] = static function () use($method): void {
        hosting_only_fixture(static function ($app,$root) use($method): void {
            $builder=new BuilderService($app);
            test_assert_throws(static fn()=>$method==='suspendPublishedSiteForService' ? $builder->$method(1,'Fixture') : $builder->$method(1),RuntimeException::class,'hosting runtime adapter');
            test_assert_same('Customer homepage',file_get_contents($root.'/index.html'));
        });
    };
}
foreach (['queueSuspend','queueReactivate','handleSuspend','handleReactivate'] as $method) {
    $tests['Hosting-only lifecycle rejects '.$method.' before queue, status or mailbox side effects'] = static function () use($method): void {
        hosting_only_fixture(static function ($app) use($method): void {
            $app->query->servicesById[1]['status'] = str_contains($method,'Reactivate') ? 'suspended' : 'active';
            $operations=new ServiceOperationsService($app);
            $call = static function () use($operations,$method): void {
                match($method) {
                    'queueSuspend'=>$operations->queueSuspend(1,'Fixture',null),
                    'queueReactivate'=>$operations->queueReactivate(1,null),
                    default=>$operations->$method(['payload'=>['service_id'=>1]]),
                };
            };
            test_assert_throws($call,RuntimeException::class,'hosting runtime adapter');
            test_assert_same([],$app->jobs->dispatches);
            test_assert_same([],$app->lifecycle->calls);
            test_assert_same([],$app->mail->holds);
        });
    };
}
$tests['Explicitly enrolled builder lifecycle output remains available'] = static function (): void {
    hosting_only_fixture(static function ($app,$root): void {
        $app->query->servicesById[1]['website']['builder_enrolled'] = 1;
        $builder=new BuilderService($app);
        $builder->suspendPublishedSiteForService(1,'Fixture hold');
        test_assert_true(str_contains(file_get_contents($root.'/index.html'),'Fixture hold'));
        $builder->restorePublishedSiteForService(1);
        test_assert_true(!str_contains(file_get_contents($root.'/index.html'),'Fixture hold'));
    },1);
};
return $tests;
