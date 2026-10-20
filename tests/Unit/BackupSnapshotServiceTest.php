<?php
declare(strict_types=1);
use App\Services\BackupService;
use App\Services\BackupSnapshotIntegrity;
use Tests\Support\BackupSnapshotApplication;
require_once dirname(__DIR__).'/Support/BackupSnapshotFakes.php';

function backup_service_integrity_fixture(callable $test):void
{
    $root=sys_get_temp_dir().'/sitecritter-backup-service-'.bin2hex(random_bytes(8));
    mkdir($root.'/service-1/public',0700,true);
    file_put_contents($root.'/service-1/public/index.html','Customer output');
    try { $test(new BackupSnapshotApplication($root),$root); }
    finally {
        $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($entries as $entry) { if($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
        rmdir($root);
    }
}
return [
    'Verified backup restores metadata and reaches output sync for the intended service'=>static function():void {
        backup_service_integrity_fixture(static function($app,$root):void {
            $app->db()->pdo()->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            $service=new BackupService($app);
            $service->handle(['payload'=>['backup_id'=>1]]);
            $app->db()->pdo()->exec("UPDATE websites SET name='Changed after backup'");
            $service->queueRestore(1,1,null);
            $service->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]);
            test_assert_same('Fixture',$app->db()->pdo()->query('SELECT name FROM websites')->fetchColumn());
            test_assert_same('completed',$app->db()->pdo()->query('SELECT status FROM backup_restores')->fetchColumn());
            test_assert_same([1],$app->output->synced);
        });
    },
    'Backup handler persists integrity metadata only for completely published snapshots'=>static function():void {
        backup_service_integrity_fixture(static function($app,$root):void {
            $app->db()->pdo()->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            (new BackupService($app))->handle(['payload'=>['backup_id'=>1]]);
            $backup=$app->db()->pdo()->query('SELECT * FROM backups')->fetch();
            $summary=json_decode($backup['content_summary_json'],true,512,JSON_THROW_ON_ERROR);
            test_assert_same('completed',$backup['status']);
            test_assert_true(BackupSnapshotIntegrity::isVerifiable($summary['integrity']));
            $payload=BackupSnapshotIntegrity::read($backup['storage_path'],$summary['integrity']);
            test_assert_same(strlen($payload),(int)$backup['size_bytes']);
            test_assert_same(1,json_decode($payload,true)['service']['id']);
        });
    },
    'Restore queue rejects legacy snapshots before dispatch or restore-record creation'=>static function():void {
        backup_service_integrity_fixture(static function($app,$root):void {
            $app->db()->pdo()->exec("INSERT INTO backups (id,service_id,status,content_summary_json) VALUES (1,1,'completed','{\"has_website\":true}')");
            test_assert_throws(static fn()=>(new BackupService($app))->queueRestore(1,1,null),RuntimeException::class,'Create a new backup');
            test_assert_same(0,(int)$app->db()->pdo()->query('SELECT COUNT(*) FROM backup_restores')->fetchColumn());
            test_assert_same([],$app->jobs->dispatches);
        });
    },
    'Restore worker rechecks integrity after queueing and leaves website output unchanged'=>static function():void {
        backup_service_integrity_fixture(static function($app,$root):void {
            $path=$root.'/snapshot.json';
            $metadata=BackupSnapshotIntegrity::write($path,'{"website":{"name":"Original"}}');
            $statement=$app->db()->pdo()->prepare("INSERT INTO backups (id,service_id,status,storage_path,content_summary_json) VALUES (1,1,'completed',:path,:summary)");
            $statement->execute(['path'=>$path,'summary'=>json_encode(['has_website'=>true,'integrity'=>$metadata])]);
            (new BackupService($app))->queueRestore(1,1,null);
            file_put_contents($path,'{"website":{"name":"Tampered"}}');
            test_assert_throws(static fn()=>(new BackupService($app))->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]),RuntimeException::class,'integrity check failed');
            test_assert_same('failed',$app->db()->pdo()->query('SELECT status FROM backup_restores')->fetchColumn());
            test_assert_same('Customer output',file_get_contents($root.'/service-1/public/index.html'));
            test_assert_true(str_contains($app->db()->pdo()->query('SELECT last_error FROM backup_restores')->fetchColumn(),'integrity check failed'));
        });
    },
    'Already queued legacy restore fails visibly before website mutation'=>static function():void {
        backup_service_integrity_fixture(static function($app,$root):void {
            file_put_contents($root.'/snapshot.json','{"website":{"name":"Legacy"}}');
            $statement=$app->db()->pdo()->prepare("INSERT INTO backups (id,service_id,status,storage_path,content_summary_json) VALUES (1,1,'completed',:path,'{\"has_website\":true}')");
            $statement->execute(['path'=>$root.'/snapshot.json']);
            $app->db()->pdo()->exec("INSERT INTO backup_restores (id,service_id,backup_id,status) VALUES (1,1,1,'queued')");
            test_assert_throws(static fn()=>(new BackupService($app))->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]),RuntimeException::class,'Create a new backup');
            test_assert_same('failed',$app->db()->pdo()->query('SELECT status FROM backup_restores')->fetchColumn());
            test_assert_same('Customer output',file_get_contents($root.'/service-1/public/index.html'));
        });
    },
    'Already queued restore with absent summary gives fresh-backup guidance'=>static function():void {
        backup_service_integrity_fixture(static function($app,$root):void {
            file_put_contents($root.'/snapshot.json','{}');
            $statement=$app->db()->pdo()->prepare("INSERT INTO backups (id,service_id,status,storage_path) VALUES (1,1,'completed',:path)");
            $statement->execute(['path'=>$root.'/snapshot.json']);
            $app->db()->pdo()->exec("INSERT INTO backup_restores (id,service_id,backup_id,status) VALUES (1,1,1,'queued')");
            test_assert_throws(static fn()=>(new BackupService($app))->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]),RuntimeException::class,'Create a new backup');
            test_assert_same('failed',$app->db()->pdo()->query('SELECT status FROM backup_restores')->fetchColumn());
        });
    },
];
