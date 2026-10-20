<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BackupSnapshotFakes.php';
use App\Services\BackupService;
use Tests\Support\BackupSnapshotBuilder;


function backup_restore_replay_fixture(callable $test): void {
    $root=sys_get_temp_dir().'/sitecritter-restore-replay-'.bin2hex(random_bytes(8));
    mkdir($root.'/service-1/public',0700,true);
    file_put_contents($root.'/service-1/public/index.html','Customer output');
    try { $test(new \Tests\Support\BackupSnapshotApplication($root),$root); }
    finally {
        $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($entries as $entry) { if($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
        rmdir($root);
    }
}

function seed_restore_replay_backup($app, string $root): void {
    $snapshot=['service'=>['id'=>1],'website'=>['name'=>'Fixture','site_path'=>$root.'/service-1/public','publish_status'=>'draft','published_at'=>null,'theme'=>[],'pages'=>[]]];
    $bytes=json_encode($snapshot,JSON_THROW_ON_ERROR);
    $path=$root.'/synthetic-snapshot.json';
    file_put_contents($path,$bytes);
    $statement=$app->db()->pdo()->prepare('UPDATE backups SET status=:status,storage_path=:path,content_summary_json=:summary WHERE id=1');
    $statement->execute(['status'=>'completed','path'=>$path,'summary'=>json_encode(['has_website'=>true,'integrity'=>['sha256'=>hash('sha256',$bytes),'size_bytes'=>strlen($bytes)]],JSON_THROW_ON_ERROR)]);
}

return [
    'two queued requests reach terminal states and permit a fresh request' => static function(): void {
        backup_restore_replay_fixture(static function($app, $root): void {
            $pdo=$app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            seed_restore_replay_backup($app,$root);
            $service=new BackupService($app);
            $service->queueRestore(1,1,null);
            // Model the existing count-then-insert submission race.
            $pdo->exec("INSERT INTO backup_restores (id,service_id,backup_id,status) VALUES (2,1,1,'queued')");
            $service->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]);
            $service->handleRestore(['payload'=>['backup_restore_id'=>2,'backup_id'=>1]]);
            test_assert_same(['completed','completed'],$pdo->query('SELECT status FROM backup_restores ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
            $service->queueRestore(1,1,null);
            test_assert_same('queued',$pdo->query('SELECT status FROM backup_restores WHERE id=3')->fetchColumn());
        });
    },
    'latest failed request remains retryable' => static function(): void {
        backup_restore_replay_fixture(static function($app, $root): void {
            $pdo=$app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            seed_restore_replay_backup($app,$root);
            $service=new BackupService($app);
            $service->queueRestore(1,1,null);
            $pdo->exec("UPDATE backup_restores SET status='failed',last_error='Synthetic transient failure'");
            $pdo->exec("UPDATE websites SET name='Edited before retry'");
            // A newer request for another service must not suppress this retry.
            $pdo->exec("INSERT INTO backup_restores (id,service_id,backup_id,status) VALUES (2,2,2,'queued')");
            $service->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]);
            test_assert_same('Fixture',$pdo->query('SELECT name FROM websites')->fetchColumn());
            test_assert_same('completed',$pdo->query('SELECT status FROM backup_restores WHERE id=1')->fetchColumn());
            test_assert_same('queued',$pdo->query('SELECT status FROM backup_restores WHERE id=2')->fetchColumn());
            test_assert_same([1],$app->output->synced);
        });
    },
    'completed request still enforces service ownership' => static function(): void {
        backup_restore_replay_fixture(static function($app, $root): void {
            $pdo=$app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            seed_restore_replay_backup($app,$root);
            $service=new BackupService($app);
            $service->queueRestore(1,1,null);
            $pdo->exec("UPDATE backup_restores SET status='completed',service_id=2 WHERE id=1");
            $before=$pdo->query('SELECT * FROM backup_restores')->fetchAll();
            test_assert_throws(static fn()=>$service->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]),RuntimeException::class,'different services');
            test_assert_same($before,$pdo->query('SELECT * FROM backup_restores')->fetchAll());
            test_assert_same([],$app->output->synced);
        });
    },
    'completed delivery cannot overwrite later edits' => static function(): void {
        backup_restore_replay_fixture(static function($app, $root): void {
            $pdo=$app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            $service=new BackupService($app);
            seed_restore_replay_backup($app,$root);
            $service->queueRestore(1,1,null);
            $job=['payload'=>['backup_restore_id'=>1,'backup_id'=>1]];
            $service->handleRestore($job);
            $pdo->exec("UPDATE websites SET name='Edited after successful restore'");
            $before=$pdo->query('SELECT * FROM backup_restores')->fetchAll();
            $events=$pdo->query('SELECT * FROM service_events')->fetchAll();
            $service->handleRestore($job);
            test_assert_same('Edited after successful restore',$pdo->query('SELECT name FROM websites')->fetchColumn());
            test_assert_same($before,$pdo->query('SELECT * FROM backup_restores')->fetchAll());
            test_assert_same($events,$pdo->query('SELECT * FROM service_events')->fetchAll());
            test_assert_same([1],$app->output->synced);
        });
    },
    'older failed delivery cannot overtake a newer request' => static function(): void {
        backup_restore_replay_fixture(static function($app, $root): void {
            $pdo=$app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            $service=new BackupService($app);
            seed_restore_replay_backup($app,$root);
            $service->queueRestore(1,1,null);
            $app->output=new class extends BackupSnapshotBuilder {
                public function syncPublishedOutputForService(int $serviceId): void { throw new RuntimeException('Synthetic output failure'); }
            };
            test_assert_throws(static fn()=>$service->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]),RuntimeException::class,'Synthetic output failure');
            test_assert_same('failed',$pdo->query('SELECT status FROM backup_restores WHERE id=1')->fetchColumn());
            $app->output=new BackupSnapshotBuilder();
            $service->queueRestore(1,1,null);
            $pdo->exec("UPDATE websites SET name='Current destination'");
            foreach (['queued','running','completed','failed'] as $status) {
                $update=$pdo->prepare('UPDATE backup_restores SET status=:status WHERE id=2');
                $update->execute(['status'=>$status]);
                $before=$pdo->query('SELECT * FROM backup_restores')->fetchAll();
                $events=$pdo->query('SELECT * FROM service_events')->fetchAll();
                $service->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]);
                test_assert_same('Current destination',$pdo->query('SELECT name FROM websites')->fetchColumn());
                test_assert_same($before,$pdo->query('SELECT * FROM backup_restores')->fetchAll());
                test_assert_same($events,$pdo->query('SELECT * FROM service_events')->fetchAll());
                test_assert_same([],$app->output->synced);
            }
        });
    },
];
