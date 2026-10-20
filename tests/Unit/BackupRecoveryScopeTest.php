<?php
declare(strict_types=1);

use App\Services\BackupRecoveryScope;
use App\Services\BackupService;
use Tests\Support\BackupSnapshotApplication;
require_once dirname(__DIR__) . '/Support/BackupSnapshotFakes.php';

return [
    'Recovery coverage cannot imply custom files, databases, assets or mailbox recovery' => static function(): void {
        foreach ([false,true] as $website) {
            $scope=BackupRecoveryScope::coverage($website);
            test_assert_same($website,$scope['builder_metadata']);
            foreach (['custom_files','application_databases','uploaded_assets','mail'] as $component) { test_assert_same(false,$scope[$component]); }
        }
    },
    'Unsupported recovery scope is rejected at queue and worker boundaries before writes' => static function(): void {
        // No filesystem access is required for rejecting an unsupported operation.
        $app=new BackupSnapshotApplication('/synthetic-unused');
        $service=new BackupService($app);
        foreach (['full_service','custom_files','database','mail',''] as $scope) {
            test_assert_throws(static fn()=>$service->queueRestore(1,1,null,$scope),RuntimeException::class,'Full hosting recovery is not available');
            test_assert_throws(static fn()=>$service->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1,'recovery_scope'=>$scope]]),RuntimeException::class,'Full hosting recovery is not available');
        }
        test_assert_same(0,(int)$app->db()->pdo()->query('SELECT COUNT(*) FROM backup_restores')->fetchColumn());
        test_assert_same(0,(int)$app->db()->pdo()->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        test_assert_same([],$app->jobs->dispatches);
        test_assert_same([],$app->output->synced);
    },
];
