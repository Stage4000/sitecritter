<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BackupRecoveryScope;
use App\Services\ServiceQueryService;

return [
    'saved backup note never reads snapshot bytes or exposes paths and secrets' => static function (): void {
        $service = ['backups'=>[['id'=>41, 'status'=>'completed','created_at'=>'2026-12-01 05:00:00',
            'storage_path'=>'/private/file-that-does-not-exist', 'last_error'=>'private raw error',
            'content_summary'=>['coverage'=>BackupRecoveryScope::coverage(false),
                'integrity'=>['sha256'=>str_repeat('a',64),'size_bytes'=>100], 'release_id'=>'hidden-id']],
            ['id'=>42,'status'=>'failed','created_at'=>"x\nprivate raw error", 'content_summary'=>['coverage'=>BackupRecoveryScope::coverage(true)]]]];
        $note = BackupRecoveryScope::savedRecordNote($service,41);
        test_assert_true(is_string($note) && str_contains($note, 'Service information only.'));
        test_assert_true(str_contains((string) $note, 'on record; not checked by this download'));
        test_assert_true(str_contains((string) $note, '2026-12-01 05:00:00 UTC'));
        foreach (['/private/', 'private raw error', 'hidden-id', str_repeat('a',64)] as $private) {
            test_assert_true(!str_contains((string) $note, $private));
        }
        $failed = BackupRecoveryScope::savedRecordNote($service,42);
        test_assert_true(str_contains((string) $failed, 'No completed backup is confirmed'));
        test_assert_true(!str_contains((string) $failed, 'Recorded coverage'));
        test_assert_true(!str_contains((string) $failed, 'private raw error'));
        test_assert_same(null, BackupRecoveryScope::savedRecordNote($service,77));
        test_assert_true(str_contains(BackupRecoveryScope::savedCoverageLabel(['coverage'=>['scope'=>'builder_metadata']]), 'not recorded'));
    },
    'saved Builder page counts distinguish exact coverage and intentionally recorded zero' => static function (): void {
        $metadata = ['version'=>1,'has_website'=>true,'page_count'=>0,
            'coverage'=>BackupRecoveryScope::coverage(true),
            'integrity'=>['sha256'=>str_repeat('a',64),'size_bytes'=>12]];
        test_assert_same(['kind'=>'builder','count'=>0],BackupRecoveryScope::savedBuilderPageCount($metadata));
        foreach ([
            ['page_count'=>'2'], ['page_count'=>-1], ['integrity'=>null],
            ['has_website'=>false], ['coverage'=>BackupRecoveryScope::coverage(false)],
        ] as $invalid) {
            test_assert_same(null,BackupRecoveryScope::savedBuilderPageCount(array_replace($metadata,$invalid)));
        }
        $checked = array_replace($metadata,['version'=>2,'page_count'=>4,'release_id'=>str_repeat('b',64),
            'coverage'=>['scope'=>\App\Services\CheckedBuilderReleaseBackup::SCOPE,'checked_release'=>true]]);
        test_assert_same(['kind'=>'checked','count'=>4],BackupRecoveryScope::savedBuilderPageCount($checked));
        test_assert_same(null,BackupRecoveryScope::savedBuilderPageCount(array_replace($checked,['release_id'=>'unbound'])));
        $note=BackupRecoveryScope::savedRecordNote(['backups'=>[['id'=>41,'status'=>'completed','content_summary'=>$checked,
            'storage_path'=>'/private/not-opened']]],41);
        test_assert_true(is_string($note) && str_contains($note,'Recorded published page revisions: 4'));
        test_assert_true(!str_contains((string)$note,str_repeat('b',64)) && !str_contains((string)$note,'/private/'));
    },
    'saved restore time uses validated start and completion only for completed requests' => static function (): void {
        $row = ['status'=>'completed','created_at'=>'2026-12-07 12:00:00','started_at'=>'2026-12-07 12:21:00',
            'completed_at'=>'2026-12-07 13:24:09'];
        test_assert_same('1 hour, 3 minutes, 9 seconds',BackupRecoveryScope::savedExecutionTime($row));
        test_assert_same('Less than 1 second',BackupRecoveryScope::savedExecutionTime(['completed_at'=>$row['started_at']]+$row));
        foreach ([
            ['status'=>'failed'],['status'=>'queued'],['status'=>'running'],['status'=>'cancelled'],['status'=>'unknown'],
            ['started_at'=>null],['completed_at'=>null],['completed_at'=>'2026-12-07 12:20:59'],
            ['started_at'=>'2026-12-07 11:59:59'],['started_at'=>'2026-02-30 12:21:00'],['completed_at'=>'PRIVATE RAW DIAGNOSTIC'],
        ] as $bad) {
            test_assert_same(null, BackupRecoveryScope::savedExecutionTime($bad+$row));
        }
    },
    'failed restore evidence distinguishes never started from unknown website outcome' => static function (): void {
        $row = ['id'=>7,'backup_id'=>41,'status'=>'failed','started_at'=>null,'execution_claim'=>null,
            'last_error'=>\App\Services\RestoreExecutionClaims::NOT_STARTED];
        $service = ['backups'=>[['id'=>41]], 'backup_restores'=>[$row]];
        $note = (string) BackupRecoveryScope::savedRestoreNote($service, 7);
        test_assert_true(str_contains($note, 'This restore did not start.'));
        test_assert_true(!str_contains($note, \App\Services\RestoreExecutionClaims::NOT_STARTED));
        foreach ([
            ['last_error'=>'SQL error /private/restore'] + $row,
            ['execution_claim'=>str_repeat('b',64)] + $row,
            ['started_at'=>'2026-12-07 12:20:00'] + $row,
            array_diff_key($row, ['execution_claim'=>true]),
            array_diff_key($row, ['started_at'=>true]),
        ] as $uncertain) {
            $note = (string) BackupRecoveryScope::savedRestoreNote(['backup_restores'=>[$uncertain]] + $service, 7);
            test_assert_true(str_contains($note, 'does not confirm what changed on your website'));
            test_assert_true(!str_contains($note, 'did not start') && !str_contains($note, '/private/restore'));
        }
        test_assert_same(null, BackupRecoveryScope::savedRestoreNote(['backups'=>[['id'=>99]]] + $service, 7));
    },
    'customer backup summary route enforces account, service and direct session scope' => static function (): void {
        $session = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $app = new class([]) extends Application {
                public function auth(): AuthService {
                    return new class extends AuthService {
                        public function __construct() {}
                        public function user(): ?array { return ['id'=>5,'customer_id'=>1,'roles'=>['customer']]; }
                        public function refreshUser(): ?array { return $this->user(); }
                        public function hasRole(string $role): bool { return $role === 'customer'; }
                    };
                }
                public function services(): ServiceQueryService {
                    return new class extends ServiceQueryService {
                        public function __construct() {}
                        public function forCustomer(int $customerId, int $serviceId): ?array {
                            return $customerId === 1 && $serviceId === 10
                                ? ['id'=>10,'backups'=>[['id'=>41,'status'=>'completed','storage_path'=>'/private/not-opened',
                                        'created_at'=>'2026-12-07 10:00:00','completed_at'=>'2026-12-07 10:25:01']],
                                    'backup_restores'=>[['id'=>7,'backup_id'=>41,'status'=>'failed',
                                        'created_at'=>'2026-12-07 12:00:00','completed_at'=>'2026-12-07 12:12:01',
                                        'last_error'=>'secret path /private/restore','target'=>'private-host.example'],
                                        ['id'=>9,'backup_id'=>41,'status'=>'cancelled','started_at'=>null,
                                            'created_at'=>'2026-12-07 12:15:00','completed_at'=>'2026-12-07 12:20:01',
                                            'notes'=>'Private staff-only reason'],
                                        ['id'=>10,'backup_id'=>41,'status'=>'completed','created_at'=>'2026-12-07 12:00:00',
                                            'started_at'=>'2026-12-07 12:12:00','completed_at'=>'2026-12-07 12:14:05']]] : null;
                        }
                    };
                }
            };
            $app->router()->get('/services/{id}',[CustomerController::class,'serviceDetail']);
            $request = static fn (int $service, mixed $ref, string $type = 'backup'): Response => $app->router()->dispatch(
                new Request('GET','/services/'.$service,['download_' . $type . '_note'=>$ref,'customer_id'=>'2'],[],'',[]),$app);
            $read = static fn (Response $response, string $key): mixed => (new ReflectionProperty(Response::class,$key))->getValue($response);
            $owned = $request(10,'41');
            test_assert_same(200,$read($owned,'status'));
            test_assert_same('private, no-store, max-age=0',$read($owned,'headers')['Cache-Control']);
            test_assert_same('attachment; filename="sitecritter-backup-41.txt"',$read($owned,'headers')['Content-Disposition']);
            test_assert_true(!str_contains($read($owned,'body'),'/private/'));
            test_assert_true(str_contains($read($owned,'body'),'Recorded: 2026-12-07 10:00:00 UTC'));
            test_assert_true(str_contains($read($owned,'body'),'Completed: 2026-12-07 10:25:01 UTC'));
            foreach ([[$request(11,'41'),404],[$request(10,'42'),404],[$request(10,['41']),404]] as [$response,$code]) {
                test_assert_same($code,$read($response,'status'));
            }
            $restore = $request(10,'7','restore');
            test_assert_same(200,$read($restore,'status'));
            test_assert_same('private, no-store, max-age=0',$read($restore,'headers')['Cache-Control']);
            test_assert_same('attachment; filename="sitecritter-restore-7.txt"',$read($restore,'headers')['Content-Disposition']);
            $body = $read($restore,'body');
            foreach (['Restore request #7', 'Backup reference #41','Status: Failed','Outcome recorded: 2026-12-07 12:12:01 UTC',
                'does not perform a restore'] as $expected) {
                test_assert_true(str_contains($body,$expected));
            }
            test_assert_true(!str_contains($body,'/private/') && !str_contains($body,'private-host'));
            $withdrawn = $request(10,'9','restore');
            test_assert_same(200,$read($withdrawn,'status'));
            $note = $read($withdrawn,'body');
            foreach (['Restore request #9','Backup reference #41','Status: Withdrawn',
                'Outcome recorded: 2026-12-07 12:20:01 UTC','withdrawn before the restore started','contact support'] as $expected) {
                test_assert_true(str_contains($note,$expected));
            }
            test_assert_true(!str_contains($note,'Private staff-only reason'));
            test_assert_true(!str_contains($note,'Recorded execution time') && !str_contains($body,'Recorded execution time'));
            $completed = $request(10,'10','restore');
            test_assert_same(200,$read($completed,'status'));
            test_assert_true(str_contains($read($completed,'body'),'Recorded execution time: 2 minutes, 5 seconds (not website downtime).'));
            test_assert_same('This restore request was withdrawn.', \App\Services\BackupRecoveryScope::savedWithdrawalExplanation(['status'=>'cancelled']));
            test_assert_same(404,$read($request(11,'9','restore'),'status'));
            test_assert_same(404,$read($request(11,'7','restore'),'status'));
            test_assert_same(404,$read($request(10,'8','restore'),'status'));
            test_assert_same(404,$read($request(10,['7'],'restore'),'status'));
            $_SESSION['customer_support_session'] = [];
            test_assert_same(403,$read($request(10,'7','restore'),'status'));
            $_SESSION['customer_support_session'] = [];
            test_assert_same(403,$read($request(10,'41'),'status'));
        } finally {
            $_SESSION = $session;
        }
    },
    'backup notes do not promise checked-release or Builder coverage on contradictory records' => static function (): void {
        $checked = ['version'=>2,'has_website'=>true,
            'coverage'=>['scope'=>\App\Services\CheckedBuilderReleaseBackup::SCOPE,'checked_release'=>true],
            'release_id'=>str_repeat('a',64),'integrity'=>['sha256'=>str_repeat('b',64),'size_bytes'=>100]];
        test_assert_same(BackupRecoveryScope::CHECKED_DESCRIPTION, BackupRecoveryScope::savedCoverageLabel($checked));
        foreach ([
            ['release_id'=>'unconfirmed'] + $checked,
            ['integrity'=>null] + $checked,
            ['version'=>1] + $checked,
            ['version'=>null] + $checked,
            ['has_website'=>false,'coverage'=>BackupRecoveryScope::coverage(true)],
            ['has_website'=>true,'coverage'=>BackupRecoveryScope::coverage(false)],
        ] as $summary) {
            $note = (string) BackupRecoveryScope::savedRecordNote(['backups'=>[['id'=>41,'status'=>'completed','content_summary'=>$summary]]], 41);
            test_assert_true(str_contains($note, 'Coverage for this backup is not recorded or cannot be confirmed.'));
            test_assert_true(!str_contains($note, 'Selected Builder release'));
            test_assert_true(!str_contains($note, str_repeat('b',64)));
        }
    },
];
