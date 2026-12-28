<?php

declare(strict_types=1);

// Disposable test-only actual HTTP router and CLI controls. Never a public entrypoint.
require_once dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Http\Request;
use App\Services\AuthService;

final class PaidMemberBrowserApplication extends Application
{
    public function auth(): AuthService
    {
        return new class($this) extends AuthService {
            public function __construct(private readonly PaidMemberBrowserApplication $fixture) {}
            public function user(): ?array
            {
                $id = $_SESSION['_paid_fixture_owner'] ?? null;
                if (!is_int($id)) { return null; }
                $query = $this->fixture->db()->pdo()->prepare('SELECT id,customer_id,is_active FROM users WHERE id=? AND is_active=1');
                $query->execute([$id]);
                $user = $query->fetch(PDO::FETCH_ASSOC);
                if (!$user) { return null; }
                $roles = $this->fixture->db()->pdo()->prepare('SELECT r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?');
                $roles->execute([$id]);
                return $user + ['name' => 'Synthetic owner', 'roles' => $roles->fetchAll(PDO::FETCH_COLUMN)];
            }
        };
    }
}

function paid_member_browser_app(string $directory, string $origin = 'https://localhost'): PaidMemberBrowserApplication
{
    if (!is_file($directory . '/.paid-member-workspace')) { throw new RuntimeException('Not a disposable member fixture.'); }
    $app = new PaidMemberBrowserApplication(['name' => 'Synthetic member workspace', 'url' => $origin,
        'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
        'db' => ['dsn' => 'sqlite:' . $directory . '/fixture.sqlite', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]);
    $db = $app->db()->pdo();
    $db->exec('PRAGMA foreign_keys=ON');
    $clock = static fn (): string => gmdate('Y-m-d H:i:s');
    if ($db instanceof \Pdo\Sqlite) {
        $db->createFunction('NOW', $clock);
    } else {
        $db->sqliteCreateFunction('NOW', $clock);
    }
    return $app;
}

function paid_member_browser_seed(string $directory): void
{
    if (!is_file($directory . '/.paid-member-workspace') || is_file($directory . '/fixture.sqlite')) { throw new RuntimeException('Invalid fixture target.'); }
    require_once dirname(__DIR__) . '/Support/MemberDownloadFixture.php';
    $app = member_download_fixture_app();
    $db = $app->db()->pdo();
    $migration = file_get_contents(dirname(__DIR__, 2) . '/migrations/086_paid_access_member_operations.sql');
    if (!is_string($migration)) { throw new RuntimeException('Missing member operations schema.'); }
    $migration = str_replace('ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', '', $migration);
    $migration = str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'BIGINT UNSIGNED', 'TINYINT UNSIGNED', 'INT UNSIGNED', 'MEDIUMTEXT',
        'CHARACTER SET ascii COLLATE ascii_bin', 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'],
        ['INTEGER PRIMARY KEY AUTOINCREMENT', 'INTEGER', 'INTEGER', 'INTEGER', 'TEXT', '', ''], $migration);
    $migration = preg_replace('/UNIQUE KEY \w+ /', 'UNIQUE ', $migration);
    $migration = preg_replace('/,\s*(?:KEY|INDEX) \w+\s*\([^)]*\)/', '', (string) $migration);
    $db->exec((string) $migration);
    $db->exec("INSERT INTO paid_access_member_portals VALUES(20,10,1,'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa');
        INSERT INTO paid_access_private_pages VALUES(100,20,'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',2,1,1);
        INSERT INTO paid_access_private_page_revisions VALUES(20,100,1,'Published drawing lesson','PRIVATE CURRENT LESSON'),(20,100,2,'UNPUBLISHED PRIVATE DRAFT','PRIVATE DRAFT MUST STAY PRIVATE');
        INSERT INTO paid_access_private_publications VALUES(20,100,1,1,1700000000)");
    $pdf = member_download_fixture_pdf();
    $asset = $db->prepare('INSERT INTO paid_access_private_assets VALUES(?,20,?,?)');
    foreach ([100 => 'Lesson worksheet', 101 => 'Standalone practice guide'] as $id => $name) { $asset->bindValue(1,$id,PDO::PARAM_INT);$asset->bindValue(2,$name);$asset->bindValue(3,$pdf,PDO::PARAM_LOB);$asset->execute(); }
    $db->exec('INSERT INTO paid_access_private_page_attachments VALUES(20,100,1,100)');
    $db->exec('VACUUM INTO ' . $db->quote($directory . '/fixture.sqlite'));
}

/** @return array{status:int,headers:array,body:string} */
function paid_member_browser_dispatch(Application $app, string $method, string $path, array $body = [], array $query = []): array
{
    static $router = null;
    $router ??= (static fn (): Application => require dirname(__DIR__, 2) . '/bootstrap/app.php')()->router();
    $_SERVER['REQUEST_URI'] = $path;
    $response = $router->dispatch(new Request($method, $path, $query, $body, '', []), $app);
    $get = static fn (string $name): mixed => (new ReflectionProperty($response, $name))->getValue($response);
    return ['status' => $get('status'), 'headers' => $get('headers'), 'body' => $get('body')];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) { return; }

$directory = PHP_SAPI === 'cli' ? ($argv[1] ?? '') : (getenv('PAID_MEMBER_FIXTURE') ?: '');
if (!is_dir($directory) || !is_file($directory . '/.paid-member-workspace')) { http_response_code(404); exit; }

if (PHP_SAPI === 'cli') {
    $action = $argv[2] ?? '';
    if ($action === 'seed') { paid_member_browser_seed($directory); exit; }
    $app = paid_member_browser_app($directory);
    $db = $app->db()->pdo();
    if ($action === 'stats') {
        echo json_encode(['members' => $db->query('SELECT id,name,revoked_at,code_expires FROM paid_access_members')->fetchAll(PDO::FETCH_ASSOC),
            'pages' => $db->query('SELECT * FROM paid_access_page_grants')->fetchAll(PDO::FETCH_ASSOC), 'pdfs' => $db->query('SELECT * FROM paid_access_asset_grants')->fetchAll(PDO::FETCH_ASSOC),
            'operations' => (int) $db->query('SELECT COUNT(*) FROM paid_access_member_operations')->fetchColumn(), 'audits' => (int) $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()]);
    } elseif ($action === 'expire') {
        $db->exec('UPDATE paid_access_page_grants SET expires_at=1;UPDATE paid_access_asset_grants SET expires_at=1');
    } elseif ($action === 'republish') {
        $db->exec('UPDATE paid_access_private_pages SET generation=generation+1;INSERT INTO paid_access_private_publications SELECT website_id,id,generation,1,1700000001 FROM paid_access_private_pages');
    } elseif ($action === 'duplicate-pdf') {
        require_once dirname(__DIR__) . '/Support/MemberDownloadFixture.php';
        $db->prepare('INSERT INTO paid_access_private_assets VALUES(102,20,?,?)')->execute(['Standalone practice guide',member_download_fixture_pdf()]);
    } elseif ($action === 'page-content') {
        require_once dirname(__DIR__) . '/Support/MemberDownloadFixture.php';
        for ($id=200;$id<227;$id++) { $db->prepare('INSERT INTO paid_access_private_assets VALUES(?,20,?,?)')->execute([$id,'Extra PDF ' . $id,member_download_fixture_pdf()]); }
    } elseif ($action === 'fail-audit') {
        $db->exec("CREATE TRIGGER fixture_fail_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(FAIL,'PRIVATE SYNTHETIC ERROR'); END");
    } elseif ($action === 'restore-audit') { $db->exec('DROP TRIGGER fixture_fail_audit');
    } elseif ($action === 'hold') { $db->exec("UPDATE services SET status='suspended' WHERE id=10");
    } elseif ($action === 'render') {
        $_SESSION = ['_paid_fixture_owner' => 1, '_csrf_token' => 'paid-member-browser'];
        echo json_encode(paid_member_browser_dispatch($app, 'GET', $argv[3] ?? '/services/10/paid-access/members'));
    } else { exit(2); }
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$assets = ['/assets/app.css', '/assets/panel-product.css', '/assets/paid-member-workspace.css', '/assets/member-access.css', '/assets/member-downloads.css'];
if (in_array($path, $assets, true)) { header('Content-Type: text/css'); readfile(dirname(__DIR__, 2) . '/public' . $path); exit; }
if (in_array($path, ['/assets/member-code-visibility.js', '/assets/paid-member-copy.js'], true)) { header('Content-Type: text/javascript'); readfile(dirname(__DIR__, 2) . '/public' . $path); exit; }
$guide = [
    '/assets/scenes/sitecritter-guide-red-v2-512.webp',
    '/assets/scenes/sitecritter-guide-red-v2-1024.webp',
];
if (in_array($path, $guide, true)) { header('Content-Type: image/webp'); readfile(dirname(__DIR__, 2) . '/public' . $path); exit; }
if ($path === '/favicon.ico') { http_response_code(204); exit; }
if ($path === '/__fixture/bootstrap.css') { $css=getenv('FORMS_BOOTSTRAP_CSS'); if (!$css || !is_file($css)) { http_response_code(404); exit; } header('Content-Type: text/css');readfile($css);exit; }
ini_set('session.save_path', $directory);
session_set_cookie_params(['secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
if ($path === '/__fixture/owner' && $_SERVER['REQUEST_METHOD'] === 'POST') { $_SESSION['_paid_fixture_owner'] = 1; $_SESSION['_csrf_token'] = 'paid-member-browser'; http_response_code(204); exit; }
$app = paid_member_browser_app($directory, getenv('PAID_MEMBER_ORIGIN') ?: 'https://localhost');
$router = (static fn (): Application => require dirname(__DIR__, 2) . '/bootstrap/app.php')()->router();
$router->dispatch(Request::capture(), $app)->send();
