<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/HostingRuntimeFixture.php';

function lifecycle_interleaving_fixture(callable $test): void
{
    $root=str_replace('\\','/',sys_get_temp_dir()).'/sitecritter-intent-'.bin2hex(random_bytes(8));
    mkdir($root.'/service-1/public',0700,true);
    file_put_contents($root.'/service-1/public/index.php','Synthetic custom PHP');
    try { $test(new Tests\Support\HostingRuntimeApplication($root),$root); }
    finally {
        $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($entries as $entry) { if($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
        rmdir($root);
    }
}

$tests=[];
$tests['New suspension during provisioning prevents stale active publication']=static function():void {
    lifecycle_interleaving_fixture(static function($app,$root):void {
        $app->backend->duringReconcile=static function() use($app):void {
            $app->backend->duringReconcile=null;
            $app->operations()->queueSuspend(1,'Newer hold',null);
        };
        test_assert_throws(static fn()=>$app->provisioning()->handle(['id'=>10,'payload'=>['service_id'=>1]]),RuntimeException::class,'superseded');
        $pdo=$app->db()->pdo();
        test_assert_same('suspending',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
        test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type IN ('active','failed')")->fetchColumn());
        test_assert_same('Synthetic custom PHP',file_get_contents($root.'/service-1/public/index.php'));
        test_assert_same([],$app->mail->holds);
        // The newer queued request can reconcile the already-applied stale runtime.
        $newest=(int)$pdo->query('SELECT MAX(id) FROM jobs')->fetchColumn();
        $app->operations()->handleSuspend(['id'=>$newest,'payload'=>['service_id'=>1,'reason'=>'Newer hold']]);
        test_assert_same('suspended',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
        test_assert_same('suspended',$pdo->query('SELECT state FROM fixture_runtime WHERE service_id=1')->fetchColumn());
    });
};
$tests['Tenant rebinding during runtime work prevents old-owner success or failure publication']=static function():void {
    lifecycle_interleaving_fixture(static function($app,$root):void {
        $app->backend->duringReconcile=static function() use($app):void {
            $app->backend->duringReconcile=null;
            $app->db()->pdo()->exec('UPDATE services SET customer_id=2 WHERE id=1');
        };
        test_assert_throws(static fn()=>$app->provisioning()->handle(['id'=>10,'payload'=>['service_id'=>1]]),RuntimeException::class,'superseded');
        test_assert_same(2,(int)$app->db()->pdo()->query('SELECT customer_id FROM services WHERE id=1')->fetchColumn());
        test_assert_same(0,(int)$app->db()->pdo()->query("SELECT COUNT(*) FROM service_events WHERE event_type IN ('active','failed')")->fetchColumn());
        test_assert_same([],$app->mail->holds);
    });
};
foreach([false,true] as $runtimeFailure) {
    $tests['New suspension during reactivation preserves intent and mail holds, backend failure='.(int)$runtimeFailure]=static function() use($runtimeFailure):void {
        lifecycle_interleaving_fixture(static function($app,$root) use($runtimeFailure):void {
            $app->provisioning()->handle(['id'=>10,'payload'=>['service_id'=>1]]);
            $job=$app->operations()->queueSuspend(1,'Initial hold',null);
            $app->operations()->handleSuspend(['id'=>$job,'payload'=>['service_id'=>1]]);
            $reactivate=$app->operations()->queueReactivate(1,null);
            $before=$app->mail->holds;
            $app->backend->duringReconcile=static function() use($app):void {
                $app->backend->duringReconcile=null;
                $app->operations()->queueSuspend(1,'Newer hold',null);
            };
            $app->backend->fail=$runtimeFailure;
            test_assert_throws(static fn()=>$app->operations()->handleReactivate(['id'=>$reactivate,'payload'=>['service_id'=>1]]),RuntimeException::class,'superseded');
            test_assert_same('suspending',$app->db()->pdo()->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same('suspended',$app->db()->pdo()->query('SELECT status FROM services WHERE id=3')->fetchColumn());
            test_assert_same($before,$app->mail->holds);
            test_assert_true(in_array('hosting.runtime_superseded',array_column($app->auditLog->logs,'action'),true));
        });
    };
}
return $tests;
