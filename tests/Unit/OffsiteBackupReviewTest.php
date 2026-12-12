<?php

declare(strict_types=1);

use App\Application;
use App\Services\AuthService;
use App\Services\OffsiteBackupReview;

/** @return array{PDO,OffsiteBackupReview,Closure(?array):void,Application} */
function offsite_review_fixture(string $root = '', array $service = []): array
{
    $auth = new class extends AuthService {
        public ?array $fixture = ['id' => 1, 'roles' => ['admin']];
        public function __construct() {}
        public function refreshUser(): ?array { return $this->fixture; }
        public function user(): ?array { return $this->fixture; }
        public function hasRole(string $role): bool { return in_array($role, $this->fixture['roles'] ?? [], true); }
    };
    $app = new class($auth, $root, $service) extends Application {
        public array $captured = [];
        public function __construct(private readonly AuthService $reviewIdentity, string $root, private readonly array $service)
        {
            parent::__construct(['paths'=>['backups'=>$root],'db' => ['dsn' => 'sqlite::memory:', 'user' => null,
                'pass' => null, 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]);
        }
        public function auth(): AuthService { return $this->reviewIdentity; }
        public function services(): App\Services\ServiceQueryService {
            return new class($this, $this->service) extends App\Services\ServiceQueryService {
                public function __construct(Application $app, private readonly array $service) { parent::__construct($app); }
                public function forAdmin(int $serviceId): ?array {
                    return $serviceId === ($this->service['id'] ?? null) ? $this->service : null;
                }
            };
        }
        public function render(string $template, array $data = [], int $status = 200): App\Http\Response {
            $this->captured = $data;
            return new App\Http\Response($template, $status);
        }
    };
    $pdo = $app->db()->pdo();
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,is_active INTEGER);
        CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);
        CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);
        CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY,user_id INTEGER);
        CREATE TABLE platform_super_admin_grants(user_id INTEGER PRIMARY KEY);
        CREATE TABLE backups(id INTEGER PRIMARY KEY,service_id INTEGER);
        CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER);
        CREATE TABLE website_redirect_drafts(website_id INTEGER,selected_release_id TEXT);
        CREATE TABLE website_builder_releases(website_id INTEGER);
        CREATE TABLE backup_offsite_replications(id INTEGER PRIMARY KEY,service_id INTEGER,backup_id INTEGER,status TEXT,
            created_at TEXT,completed_at TEXT,destination_path TEXT,last_error TEXT,checksum_sha256 TEXT);
        INSERT INTO users VALUES(1,1),(2,1),(3,1),(4,0);
        INSERT INTO roles VALUES(1,'admin');
        INSERT INTO user_roles VALUES(1,1),(2,1),(3,1),(4,1);
        INSERT INTO platform_owner VALUES(1,1);
        INSERT INTO platform_super_admin_grants VALUES(2),(4);
        INSERT INTO backups VALUES(12,5),(13,6);
        ALTER TABLE backups ADD COLUMN status TEXT DEFAULT 'completed';
        INSERT INTO backup_offsite_replications VALUES
            (1,5,12,'needs_review','2026-12-07 02:00:00','2099-01-01 00:00:00','/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM'),
            (2,5,12,'running','invalid',NULL,'/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM'),
            (3,6,13,'needs_review','2026-12-07 02:00:00',NULL,'/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM'),
            (4,5,13,'needs_review','2026-12-07 02:00:00',NULL,'/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM'),
            (5,5,12,'PRIVATE_STATE','2026-12-07 02:00:00',NULL,'/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM')");
    return [$pdo, new OffsiteBackupReview($app), static function (?array $user) use ($auth): void { $auth->fixture = $user; }, $app];
}

function offsite_review_html(?array $offsiteCopyReview, array $offsiteVisibleBackupIds = []): string
{
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/views/admin/partials/offsite-backup-review.php';
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

return [
    'Before recovery an operator can check one bound local backup without disclosing or changing its contents' => static function (): void {
        $root = sys_get_temp_dir() . '/sc-review-local-' . bin2hex(random_bytes(8));
        mkdir($root . '/service-11', 0700, true);
        $path = $root . '/service-11/backup-21.json';
        $bytes = '{"private":"synthetic"}';
        file_put_contents($path, $bytes);
        $row = ['id'=>21,'service_id'=>11,'status'=>'completed','storage_path'=>$path,
            'content_summary_json'=>json_encode(['integrity'=>['sha256'=>hash('sha256',$bytes),'size_bytes'=>strlen($bytes)]], JSON_THROW_ON_ERROR)];
        try {
            $current = App\Services\OffsiteBackupSource::reviewLocal($root,11,21,[$row]);
            test_assert_same(['reference'=>21,'status'=>'matched'],$current);
            test_assert_same($bytes,file_get_contents($path));
            foreach ([array_replace($row,['service_id'=>12]),array_replace($row,['status'=>'running']),array_replace($row,['id'=>22])] as $wrong) {
                test_assert_same(['reference'=>21,'status'=>'not_eligible'],App\Services\OffsiteBackupSource::reviewLocal($root,11,21,[$wrong]));
            }
            foreach ([array_replace($row,['content_summary_json'=>'{}']),array_replace($row,['storage_path'=>$root.'/foreign.json'])] as $wrong) {
                test_assert_same(['reference'=>21,'status'=>'unverified'],App\Services\OffsiteBackupSource::reviewLocal($root,11,21,[$wrong]));
            }
            $tampered = str_replace('private','altered',$bytes);
            file_put_contents($path,$tampered);
            test_assert_same(strlen($bytes),strlen($tampered));
            test_assert_same(['reference'=>21,'status'=>'unverified'],App\Services\OffsiteBackupSource::reviewLocal($root,11,21,[$row]));
            test_assert_same($tampered,file_get_contents($path));
            unlink($path);
            test_assert_same(['reference'=>21,'status'=>'unverified'],App\Services\OffsiteBackupSource::reviewLocal($root,11,21,[$row]));
        } finally {
            if (is_file($path)) { unlink($path); }
            rmdir($root.'/service-11');rmdir($root);
        }
    },
    'Service detail checks an exact local backup only for a current direct super admin' => static function (): void {
        $old = $_SESSION ?? [];
        $_SESSION = [];
        $root = sys_get_temp_dir() . '/sc-admin-local-' . bin2hex(random_bytes(8));
        mkdir($root . '/service-5', 0700, true);
        $file = $root . '/service-5/backup-12.json';
        $payload = '{"private":"synthetic check bytes"}';
        file_put_contents($file,$payload);
        try {
            $summary = json_encode(['integrity'=>['sha256'=>hash('sha256',$payload),'size_bytes'=>strlen($payload)]], JSON_THROW_ON_ERROR);
            [$pdo, , $signedIn, $app] = offsite_review_fixture($root,['id'=>5,'backups'=>[
                ['id'=>12,'service_id'=>5,'status'=>'completed','storage_path'=>$file,'content_summary_json'=>$summary],
            ]]);
            $before = $pdo->query('SELECT total_changes()')->fetchColumn();
            $controller = new App\Controllers\AdminController($app);
            $read = static function (array $query) use ($controller): App\Http\Response {
                return $controller->serviceDetail(new App\Http\Request('GET','/admin/services/5',$query,[],'',[],[],['id'=>'5']));
            };
            $read([]);test_assert_same(null,$app->captured['localBackupVerification']);
            $read(['verify_saved_backup'=>'12']);
            test_assert_same(['reference'=>12,'status'=>'matched'],$app->captured['localBackupVerification']);
            $read(['verify_saved_backup'=>'13']);
            test_assert_same(['reference'=>13,'status'=>'not_eligible'],$app->captured['localBackupVerification']);
            $read(['verify_saved_backup'=>['12']]);test_assert_same(null,$app->captured['localBackupVerification']);
            $signedIn(['id'=>3,'roles'=>['admin']]);
            $read(['verify_saved_backup'=>'12']);test_assert_same(null,$app->captured['localBackupVerification']);
            $signedIn(['id'=>1,'roles'=>['admin']]);
            $_SESSION['admin_customer_preview'] = [];
            $read(['verify_saved_backup'=>'12']);test_assert_same(null,$app->captured['localBackupVerification']);
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same($payload,file_get_contents($file));
        } finally {
            unlink($file);rmdir($root.'/service-5');rmdir($root);$_SESSION=$old;
        }
    },
    'Offsite copy review denies ordinary staff, inactive users and impersonation even before reading copy rows' => static function (): void {
        $previous = $_SESSION ?? [];
        $_SESSION = [];
        try {
            [$pdo, $review, $signedIn] = offsite_review_fixture();
            test_assert_true($review->forService(5)['available']);
            $signedIn(['id' => 2, 'roles' => ['admin']]);
            test_assert_true($review->forService(5)['available']);
            foreach (['customer_support_session', 'admin_customer_preview'] as $key) {
                $_SESSION[$key] = [];
                test_assert_same(null, $review->forService(5));
                unset($_SESSION[$key]);
            }
            foreach ([['id' => 3, 'roles' => ['admin']], ['id' => 4, 'roles' => ['admin']], null] as $person) {
                $signedIn($person);
                test_assert_same(null, $review->forService(5));
            }
            $pdo->exec('DROP TABLE backup_offsite_replications');
            test_assert_same(null, $review->forService(5));
            test_assert_same('', trim(offsite_review_html(null)));
        } finally {
            $_SESSION = $previous;
        }
    },
    'Only owned copy rows appear and old holds stay visible above newer completed copies' => static function (): void {
        $previous = $_SESSION ?? [];
        $_SESSION = [];
        try {
            [$pdo, $review] = offsite_review_fixture();
            $s = $pdo->prepare("INSERT INTO backup_offsite_replications VALUES(?,5,12,'completed','2026-12-07 01:45:00','2026-12-07 02:15:00','/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM')");
            foreach (range(100, 124) as $id) { $s->execute([$id]); }
            $result = $review->forService(5);
            test_assert_same(true, $result['has_more']);
            test_assert_count(20, $result['rows']);
            test_assert_same([1,2,124], array_slice(array_column($result['rows'], 'id'), 0, 3));
            test_assert_same(null, $result['rows'][0]['completed_at']);
            test_assert_same(null, $result['rows'][1]['recorded_at']);
            test_assert_same('2026-12-07 02:15 UTC', $result['rows'][2]['completed_at']);
            test_assert_same([3], array_column($review->forService(6)['rows'], 'id'));
            test_assert_same([], $review->forService(46)['rows']);
            $html = offsite_review_html($result, [12 => true]);
            test_assert_true(str_contains($html, 'href="#saved-backup-12"'));
            test_assert_true(!str_contains(offsite_review_html($review->forService(6), [12 => true]), 'href="#saved-backup-13"'));
            test_assert_true(str_contains($html, 'Needs review'));
            test_assert_true(str_contains($html, 'before attempting another transfer'));
            test_assert_true(str_contains($html, 'do not prove'));
            test_assert_true(!str_contains($html, '<form'));
            foreach (['/private/remote', 'PRIVATE_ERROR', 'PRIVATE_STATE', 'PRIVATE_CHECKSUM', '2099-01-01'] as $private) {
                test_assert_true(!str_contains($html, $private));
            }
        } finally {
            $_SESSION = $previous;
        }
    },
    'Unknown states and unavailable record storage stay explicit and do not claim that no copy exists' => static function (): void {
        $previous = $_SESSION ?? [];
        $_SESSION = [];
        try {
            [$pdo, $review] = offsite_review_fixture();
            $snapshot = $review->forService(5);
            test_assert_same('Status unverified', $snapshot['rows'][2]['label']);
            test_assert_true(!str_contains(offsite_review_html($snapshot), 'PRIVATE_STATE'));
            $pdo->exec('DROP TABLE backup_offsite_replications');
            $missing = $review->forService(5);
            test_assert_same(false, $missing['available']);
            $html = offsite_review_html($missing);
            test_assert_true(str_contains($html, 'records are unavailable'));
            test_assert_true(!str_contains($html, 'No offsite copy is recorded'));
        } finally {
            $_SESSION = $previous;
        }
    },
    'Latest completed backup matches its own saved copy even when attention rows fill the table' => static function (): void {
        $previous = $_SESSION ?? [];
        $_SESSION = [];
        try {
            [$pdo, $review] = offsite_review_fixture();
            $pdo->exec("INSERT INTO backups VALUES(14,5,'completed'),(15,5,'queued')");
            $insert = $pdo->prepare("INSERT INTO backup_offsite_replications VALUES(?,?,?,?,'2026-12-07 02:00:00',?,'/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM')");
            foreach (range(100, 121) as $id) {
                $insert->execute([$id, 5, 12, 'needs_review', null]);
            }
            $insert->execute([50, 5, 12, 'completed', '2026-12-07 02:15:00']);
            $insert->execute([51, 6, 14, 'completed', '2026-12-07 02:18:00']);
            $insert->execute([52, 5, 15, 'completed', '2026-12-07 02:19:00']);
            $summary = $review->forService(5);
            test_assert_same(['backup_id' => 14, 'copy_id' => null, 'label' => 'No offsite copy recorded', 'completed_at' => null], $summary['latest']);
            $html = offsite_review_html($summary, [14 => true]);
            test_assert_true(str_contains($html, 'Latest completed backup:'));
            test_assert_true(str_contains($html, 'href="#saved-backup-14"'));
            test_assert_true(str_contains($html, 'No offsite copy recorded.'));
            $insert->execute([53, 5, 14, 'failed', null]);
            test_assert_same('Copy failed', $review->forService(5)['latest']['label']);
            $insert->execute([54, 5, 14, 'completed', '2026-12-07 02:30:00']);
            $insert->execute([55, 5, 14, 'running', null]);
            $summary = $review->forService(5);
            test_assert_same(['backup_id' => 14, 'copy_id' => 54, 'label' => 'Copy recorded', 'completed_at' => '2026-12-07 02:30 UTC'], $summary['latest']);
            test_assert_true(!in_array(54, array_column($summary['rows'], 'id'), true));
            $html = offsite_review_html($summary);
            test_assert_true(str_contains($html, 'Copy recorded (#54).'));
            test_assert_true(!str_contains($html, 'href="#saved-backup-14"'));
            test_assert_same(null, $review->forService(46)['latest']);
            test_assert_true(str_contains(offsite_review_html($review->forService(46)), 'No completed backup is recorded'));
        } finally {
            $_SESSION = $previous;
        }
    },
    'Offsite review does not show a completed copy when its timestamp cannot support completion' => static function (): void {
        $previous = $_SESSION ?? [];
        $_SESSION = [];
        try {
            [$pdo, $review] = offsite_review_fixture();
            $pdo->exec("INSERT INTO backups VALUES(14,5,'completed')");
            $insert = $pdo->prepare("INSERT INTO backup_offsite_replications VALUES(?,5,14,'completed',?,?,'/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM')");
            $insert->execute([49,'2026-12-07 02:00:00','2026-12-07 02:00:00']);
            foreach ([
                [50,'2026-12-07 02:00:00',null],
                [51,'2026-12-07 02:00:00','2099-01-01 00:00:00'],
                [52,'2026-12-07 02:00:00','2026-12-07 01:59:59'],
                [53,'unknown','2026-12-07 02:00:00'],
                [54,'2026-12-07 02:00:00','2026-02-30 02:00:00'],
            ] as [$id,$created,$completed]) {
                $insert->execute([$id,$created,$completed]);
                $result = $review->forService(5);
                test_assert_same(['backup_id'=>14,'copy_id'=>$id,'label'=>'Copy completion unconfirmed','completed_at'=>null], $result['latest']);
                $row = $result['rows'][array_search($id, array_column($result['rows'], 'id'), true)];
                test_assert_same('Copy completion unconfirmed', $row['label']);
                test_assert_same(true, $row['attention']);
                test_assert_same(null, $row['completed_at']);
            }
            $html = offsite_review_html($review->forService(5), [14=>true]);
            test_assert_true(str_contains($html, 'Copy completion unconfirmed (#54).'));
            test_assert_true(str_contains($html, 'Copy recorded'));
            test_assert_true(!str_contains($html, '2099-01-01'));
            test_assert_true(!str_contains($html, '/private/remote'));
        } finally {
            $_SESSION = $previous;
        }
    },
];
