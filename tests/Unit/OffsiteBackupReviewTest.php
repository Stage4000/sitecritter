<?php

declare(strict_types=1);

use App\Application;
use App\Services\AuthService;
use App\Services\OffsiteBackupReview;

/** @return array{PDO,OffsiteBackupReview,Closure(?array):void} */
function offsite_review_fixture(): array
{
    $auth = new class extends AuthService {
        public ?array $fixture = ['id' => 1, 'roles' => ['admin']];
        public function __construct() {}
        public function refreshUser(): ?array { return $this->fixture; }
    };
    $app = new class($auth) extends Application {
        public function __construct(private readonly AuthService $reviewIdentity)
        {
            parent::__construct(['db' => ['dsn' => 'sqlite::memory:', 'user' => null, 'pass' => null, 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]);
        }
        public function auth(): AuthService { return $this->reviewIdentity; }
    };
    $pdo = $app->db()->pdo();
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,is_active INTEGER);
        CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);
        CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);
        CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY,user_id INTEGER);
        CREATE TABLE platform_super_admin_grants(user_id INTEGER PRIMARY KEY);
        CREATE TABLE backups(id INTEGER PRIMARY KEY,service_id INTEGER);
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
    return [$pdo, new OffsiteBackupReview($app), static function (?array $user) use ($auth): void { $auth->fixture = $user; }];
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
];
