<?php
declare(strict_types=1);
use App\Services\BackupService;
use App\Services\BackupSnapshotIntegrity;
use Tests\Support\BackupSnapshotApplication;
require_once dirname(__DIR__).'/Support/BackupSnapshotFakes.php';

/** @param array<int, array{website_id: int, customer_id: int, origin: string}> $releaseBindings */
function backup_service_integrity_fixture(callable $test, array $releaseBindings = []):void
{
    $root=sys_get_temp_dir().'/sitecritter-backup-service-'.bin2hex(random_bytes(8));
    mkdir($root.'/service-1/public',0700,true);
    mkdir($root.'/backups/service-1',0700,true);
    file_put_contents($root.'/service-1/public/index.html','Customer output');
    try { $test(new BackupSnapshotApplication($root, $releaseBindings),$root); }
    finally {
        $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($entries as $entry) { if($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
        rmdir($root);
    }
}
return [
    'Unavailable queued snapshot fails visibly and permits a fresh valid restore'=>static function():void {
        foreach (['missing', 'directory'] as $unavailable) {
            backup_service_integrity_fixture(static function($app,$root) use ($unavailable):void {
                $pdo=$app->db()->pdo();
                $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
                $service=new BackupService($app);
                $service->handle(['payload'=>['backup_id'=>1]]);
                $service->queueRestore(1,1,null);
                $before=$pdo->query('SELECT * FROM websites')->fetchAll();
                file_put_contents($root.'/service-1/public/index.php','Custom PHP');
                file_put_contents($root.'/service-1/public/.htaccess','Custom rules');
                $path=$pdo->query('SELECT storage_path FROM backups WHERE id=1')->fetchColumn();
                unlink($path);
                if ($unavailable === 'directory') { mkdir($path); }

                test_assert_throws(static fn()=>$service->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]),RuntimeException::class,'snapshot file could not be found');
                $failed=$pdo->query('SELECT * FROM backup_restores WHERE id=1')->fetch();
                test_assert_same('failed',$failed['status']);
                test_assert_true(str_contains($failed['last_error'],'snapshot file could not be found'));
                test_assert_true($failed['started_at'] !== null);
                test_assert_same(null,$failed['completed_at']);
                test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=1 AND event_type='backup_restore_failed'")->fetchColumn());
                test_assert_same($before,$pdo->query('SELECT * FROM websites')->fetchAll());
                test_assert_same('Customer output',file_get_contents($root.'/service-1/public/index.html'));
                test_assert_same('Custom PHP',file_get_contents($root.'/service-1/public/index.php'));
                test_assert_same('Custom rules',file_get_contents($root.'/service-1/public/.htaccess'));
                test_assert_same([],$app->output->synced);

                $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (2,1,'queued')");
                $service->handle(['payload'=>['backup_id'=>2]]);
                $service->queueRestore(1,2,null);
                test_assert_same('queued',$pdo->query('SELECT status FROM backup_restores WHERE id=2')->fetchColumn());
                $service->handleRestore(['payload'=>['backup_restore_id'=>2,'backup_id'=>2]]);
                test_assert_same('completed',$pdo->query('SELECT status FROM backup_restores WHERE id=2')->fetchColumn());
                test_assert_same('failed',$pdo->query('SELECT status FROM backup_restores WHERE id=1')->fetchColumn());
                test_assert_same([1],$app->output->synced);
            });
        }
    },
    'Restore ownership mismatch never changes a foreign request or records a failure'=>static function():void {
        backup_service_integrity_fixture(static function($app,$root):void {
            $pdo=$app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            $service=new BackupService($app);
            $service->handle(['payload'=>['backup_id'=>1]]);
            $service->queueRestore(1,1,null);
            $pdo->exec('UPDATE backup_restores SET service_id=2 WHERE id=1');
            $before=$pdo->query('SELECT * FROM backup_restores')->fetchAll();
            $events=$pdo->query('SELECT * FROM service_events')->fetchAll();
            unlink($pdo->query('SELECT storage_path FROM backups')->fetchColumn());
            test_assert_throws(static fn()=>$service->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]),RuntimeException::class,'different services');
            test_assert_same($before,$pdo->query('SELECT * FROM backup_restores')->fetchAll());
            test_assert_same($events,$pdo->query('SELECT * FROM service_events')->fetchAll());
            test_assert_same([],$app->output->synced);
            test_assert_same('Customer output',file_get_contents($root.'/service-1/public/index.html'));
        });
    },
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
    'Backup snapshot refuses an invalid stored website identity before publishing any copy' => static function (): void {
        backup_service_integrity_fixture(static function (BackupSnapshotApplication $app, string $root): void {
            $services = $app->services();
            if (!$services instanceof Tests\Support\FakeServiceQueryService) {
                throw new RuntimeException('Backup service fixture is unavailable.');
            }
            $services->servicesById[1]['website']['id'] = 'invalid snapshot identity';
            $pdo = $app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            test_assert_throws(static fn () => (new BackupService($app))->handle(['payload'=>['backup_id'=>1]]),
                RuntimeException::class, 'Website identity could not be verified');
            $saved = $pdo->query('SELECT status,storage_path FROM backups WHERE id=1')->fetch();
            test_assert_same(['status'=>'failed','storage_path'=>null],$saved);
            test_assert_true(!is_file($root.'/backups/service-1/backup-1.json'));
        });
    },
    'Backup worker events and failed notices disclose no server paths or database messages' => static function (): void {
        backup_service_integrity_fixture(static function (BackupSnapshotApplication $unused, string $root): void {
            $app = new class($root) extends BackupSnapshotApplication {
                public Tests\Support\FakeNotificationService $notices;
                public Tests\Support\FakeAuditService $records;
                public function __construct(string $root)
                {
                    parent::__construct($root);
                    $this->notices = new Tests\Support\FakeNotificationService();
                    $this->records = new Tests\Support\FakeAuditService();
                }
                public function notifications(): App\Services\NotificationService { return $this->notices; }
                public function audit(): App\Services\AuditService { return $this->records; }
            };
            $pdo = $app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued'),(2,1,'queued'),(3,1,'queued')");
            $worker = new BackupService($app);
            $worker->handle(['payload'=>['backup_id'=>1,'service_id'=>1]]);
            $backup = $pdo->query('SELECT * FROM backups WHERE id=1')->fetch();
            test_assert_same($root . '/backups/service-1/backup-1.json',$backup['storage_path']);
            test_assert_same('Backup #1 completed.',$pdo->query("SELECT message FROM service_events WHERE event_type='backup_completed'")->fetchColumn());
            test_assert_same('backup.completed',$app->records->logs[0]['action']);
            test_assert_true(!array_key_exists('storage_path',$app->records->logs[0]['context']));
            $pdo->exec("CREATE TRIGGER reject_backup_event BEFORE INSERT ON service_events
                WHEN NEW.event_type='backup_completed' BEGIN SELECT RAISE(ABORT, 'SYNTHETIC_PRIVATE_BACKUP_SQL'); END");
            test_assert_throws(static fn () => $worker->handle(['payload'=>['backup_id'=>2,'service_id'=>1]]),PDOException::class,
                'SYNTHETIC_PRIVATE_BACKUP_SQL');
            $failed = $pdo->query('SELECT status,storage_path,last_error FROM backups WHERE id=2')->fetch();
            $public = App\Services\BackupActivityCopy::FAILED;
            test_assert_same(['status'=>'failed','storage_path'=>null,'last_error'=>$public],$failed);
            test_assert_same('backup.failed',$app->notices->notifications[1]['type']);
            test_assert_same($public,$app->notices->notifications[1]['message']);
            test_assert_same(1,(int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='backup_completed'")->fetchColumn());
            // Making the configured parent unavailable still yields a visible, safe failed receipt.
            rename($root.'/backups',$root.'/backups-held');
            file_put_contents($root.'/backups','synthetic unavailable parent');
            test_assert_throws(static fn () => $worker->handle(['payload'=>['backup_id'=>3,'service_id'=>1]]),RuntimeException::class,
                'Failed to create backup directory');
            test_assert_same($public,$pdo->query('SELECT last_error FROM backups WHERE id=3')->fetchColumn());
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
    'Checked release sites refuse legacy restores before queuing and at worker execution' => static function (): void {
        backup_service_integrity_fixture(static function (BackupSnapshotApplication $app, string $root): void {
            $pdo = $app->db()->pdo();
            $service = new BackupService($app);
            $path = $root . '/backups/service-1/backup-1.json';
            $metadata = BackupSnapshotIntegrity::write($path, '{"version":1,"website":{"name":"Old copy"}}');
            $snapshot = $pdo->prepare("INSERT INTO backups (id, service_id, status, storage_path, content_summary_json) VALUES (1, 1, 'completed', :path, :summary)");
            $snapshot->execute(['path' => $path, 'summary' => json_encode(['has_website' => true, 'integrity' => $metadata], JSON_THROW_ON_ERROR)]);
            $pdo->exec("UPDATE websites SET name = 'Current checked release'");
            $before = $pdo->query('SELECT * FROM service_events')->fetchAll();

            test_assert_throws(static fn () => $service->queueRestore(1, 1, null), RuntimeException::class, 'uses checked releases');
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM backup_restores')->fetchColumn());
            test_assert_same($before, $pdo->query('SELECT * FROM service_events')->fetchAll());
            test_assert_same([], $app->jobs->dispatches);

            $pdo->exec("INSERT INTO backup_restores (id, service_id, backup_id, status) VALUES (1, 1, 1, 'queued')");
            test_assert_throws(
                static fn () => $service->handleRestore(['payload' => ['backup_restore_id' => 1, 'backup_id' => 1]]),
                RuntimeException::class,
                'uses checked releases'
            );
            test_assert_same('failed', $pdo->query('SELECT status FROM backup_restores WHERE id = 1')->fetchColumn());
            test_assert_same('Current checked release', $pdo->query('SELECT name FROM websites')->fetchColumn());
            test_assert_same('Customer output', file_get_contents($root . '/service-1/public/index.html'));
            test_assert_same([], $app->output->synced);
        }, [1 => ['website_id' => 1, 'customer_id' => 1, 'origin' => 'https://restore.example.invalid']]);
    },
    'A checked release history protects the site when its config binding is absent' => static function (): void {
        backup_service_integrity_fixture(static function (BackupSnapshotApplication $app, string $root): void {
            $pdo = $app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id, service_id, status) VALUES (1, 1, 'queued')");
            $service = new BackupService($app);
            $service->handle(['payload' => ['backup_id' => 1]]);
            $service->queueRestore(1, 1, null);

            $pdo->exec("INSERT INTO website_builder_releases (website_id, id) VALUES (1, 'historic-fixture')");
            $pdo->exec("UPDATE websites SET name = 'Current website'");
            test_assert_throws(static fn () => $service->queueRestore(1, 1, null), RuntimeException::class, 'has checked release history');
            test_assert_throws(static fn () => $service->handleRestore(['payload' => ['backup_restore_id' => 1, 'backup_id' => 1]]), RuntimeException::class, 'has checked release history');
            test_assert_same('failed', $pdo->query('SELECT status FROM backup_restores WHERE id = 1')->fetchColumn());
            test_assert_same('Current website', $pdo->query('SELECT name FROM websites')->fetchColumn());
            test_assert_same('Customer output', file_get_contents($root . '/service-1/public/index.html'));
            test_assert_same([], $app->output->synced);
        });
    },
    'Restore worker rechecks integrity after queueing and leaves website output unchanged'=>static function():void {
        backup_service_integrity_fixture(static function($app,$root):void {
            $path=$root.'/backups/service-1/backup-1.json';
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
    'Restore rejects a snapshot with trailing bytes before changing saved or public content' => static function (): void {
        backup_service_integrity_fixture(static function (BackupSnapshotApplication $app, string $root): void {
            $pdo = $app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            $service = new BackupService($app);
            $service->handle(['payload' => ['backup_id' => 1]]);
            $restore = $service->queueRestore(1, 1, null);
            $path = $pdo->query('SELECT storage_path FROM backups WHERE id=1')->fetchColumn();
            $before = $pdo->query('SELECT * FROM websites')->fetchAll();
            file_put_contents($path, "\n", FILE_APPEND);
            test_assert_throws(
                static fn () => $service->handleRestore(['payload' => ['backup_restore_id' => $restore, 'backup_id' => 1]]),
                RuntimeException::class,
                'integrity check failed'
            );
            test_assert_same('failed', $pdo->query('SELECT status FROM backup_restores')->fetchColumn());
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=1 AND event_type='backup_restore_failed'")->fetchColumn());
            test_assert_same($before, $pdo->query('SELECT * FROM websites')->fetchAll());
            test_assert_same('Customer output', file_get_contents($root . '/service-1/public/index.html'));
            test_assert_same([], $app->output->synced);
        });
    },
    'Restore refuses an identical backup file recorded under another service' => static function (): void {
        backup_service_integrity_fixture(static function (BackupSnapshotApplication $app, string $root): void {
            $pdo = $app->db()->pdo();
            $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
            $service = new BackupService($app);
            $service->handle(['payload' => ['backup_id' => 1]]);
            $restore = $service->queueRestore(1, 1, null);
            $original = (string) $pdo->query('SELECT storage_path FROM backups WHERE id=1')->fetchColumn();
            $foreign = $root . '/backups/service-2/backup-1.json';
            mkdir(dirname($foreign), 0700);
            test_assert_true(copy($original, $foreign));
            $stmt = $pdo->prepare('UPDATE backups SET storage_path = :path WHERE id=1');
            $stmt->execute(['path' => $foreign]);
            $before = $pdo->query('SELECT * FROM websites')->fetchAll();
            test_assert_throws(
                static fn () => $service->handleRestore(['payload' => ['backup_restore_id' => $restore, 'backup_id' => 1]]),
                RuntimeException::class,
                'snapshot file could not be found'
            );
            test_assert_same('failed', $pdo->query('SELECT status FROM backup_restores')->fetchColumn());
            test_assert_same($before, $pdo->query('SELECT * FROM websites')->fetchAll());
            test_assert_same('Customer output', file_get_contents($root . '/service-1/public/index.html'));
            test_assert_same([], $app->output->synced);
        });
    },
    'Already queued legacy restore fails visibly before website mutation'=>static function():void {
        backup_service_integrity_fixture(static function($app,$root):void {
            file_put_contents($root.'/backups/service-1/backup-1.json','{"website":{"name":"Legacy"}}');
            $statement=$app->db()->pdo()->prepare("INSERT INTO backups (id,service_id,status,storage_path,content_summary_json) VALUES (1,1,'completed',:path,'{\"has_website\":true}')");
            $statement->execute(['path'=>$root.'/backups/service-1/backup-1.json']);
            $app->db()->pdo()->exec("INSERT INTO backup_restores (id,service_id,backup_id,status) VALUES (1,1,1,'queued')");
            test_assert_throws(static fn()=>(new BackupService($app))->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]),RuntimeException::class,'Create a new backup');
            test_assert_same('failed',$app->db()->pdo()->query('SELECT status FROM backup_restores')->fetchColumn());
            test_assert_same('Customer output',file_get_contents($root.'/service-1/public/index.html'));
        });
    },
    'Already queued restore with absent summary gives fresh-backup guidance'=>static function():void {
        backup_service_integrity_fixture(static function($app,$root):void {
            file_put_contents($root.'/backups/service-1/backup-1.json','{}');
            $statement=$app->db()->pdo()->prepare("INSERT INTO backups (id,service_id,status,storage_path) VALUES (1,1,'completed',:path)");
            $statement->execute(['path'=>$root.'/backups/service-1/backup-1.json']);
            $app->db()->pdo()->exec("INSERT INTO backup_restores (id,service_id,backup_id,status) VALUES (1,1,1,'queued')");
            test_assert_throws(static fn()=>(new BackupService($app))->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]),RuntimeException::class,'Create a new backup');
            test_assert_same('failed',$app->db()->pdo()->query('SELECT status FROM backup_restores')->fetchColumn());
        });
    },
];
