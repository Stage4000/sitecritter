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
                                ? ['id'=>10,'backups'=>[['id'=>41,'status'=>'completed','storage_path'=>'/private/not-opened']]] : null;
                        }
                    };
                }
            };
            $app->router()->get('/services/{id}',[CustomerController::class,'serviceDetail']);
            $request = static fn (int $service, mixed $ref): Response => $app->router()->dispatch(
                new Request('GET','/services/'.$service,['download_backup_note'=>$ref,'customer_id'=>'2'],[],'',[]),$app);
            $read = static fn (Response $response, string $key): mixed => (new ReflectionProperty(Response::class,$key))->getValue($response);
            $owned = $request(10,'41');
            test_assert_same(200,$read($owned,'status'));
            test_assert_same('private, no-store, max-age=0',$read($owned,'headers')['Cache-Control']);
            test_assert_same('attachment; filename="sitecritter-backup-41.txt"',$read($owned,'headers')['Content-Disposition']);
            test_assert_true(!str_contains($read($owned,'body'),'/private/'));
            foreach ([[$request(11,'41'),404],[$request(10,'42'),404],[$request(10,['41']),404]] as [$response,$code]) {
                test_assert_same($code,$read($response,'status'));
            }
            $_SESSION['customer_support_session'] = [];
            test_assert_same(403,$read($request(10,'41'),'status'));
        } finally {
            $_SESSION = $session;
        }
    },
];
