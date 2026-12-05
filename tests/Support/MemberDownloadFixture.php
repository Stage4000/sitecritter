<?php

declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Services\MemberDownloadSession;

require_once __DIR__ . '/BuilderDraftControllerFixture.php';

final class MemberDownloadFixtureApplication extends BuilderDraftControllerApplication
{
    public int $sessionRotations = 0;

    public function memberDownloadSession(): MemberDownloadSession
    {
        return new class($this) extends MemberDownloadSession {
            public function __construct(private readonly MemberDownloadFixtureApplication $fixture)
            {
            }

            protected function rotate(): void
            {
                $this->fixture->sessionRotations++;
            }
        };
    }
}

function member_download_fixture_app(): MemberDownloadFixtureApplication
{
    $app = new MemberDownloadFixtureApplication([
        'url' => 'https://panel.example.test', 'name' => 'Member download fixture',
        'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
        'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
    ]);
    $db = $app->db()->pdo();
    $clock = static fn (): string => '2026-01-01 00:00:00';
    if ($db instanceof \Pdo\Sqlite) {
        $db->createFunction('NOW', $clock);
    } else {
        $db->sqliteCreateFunction('NOW', $clock);
    }
    $db->exec(<<<'SQL'
        PRAGMA foreign_keys = ON;
        CREATE TABLE plans (id INTEGER PRIMARY KEY, builder_enabled INTEGER);
        CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER, service_type TEXT, status TEXT, plan_id INTEGER, parent_hold_service_id INTEGER);
        CREATE TABLE websites (id INTEGER PRIMARY KEY, service_id INTEGER, name TEXT, builder_enrolled INTEGER);
        CREATE TABLE users (id INTEGER PRIMARY KEY, customer_id INTEGER, is_active INTEGER);
        CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
        CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER, PRIMARY KEY(user_id, role_id));
        CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT, created_at TEXT);
        INSERT INTO plans VALUES (1,1);
        INSERT INTO services VALUES (10,1,'website_hosting','active',1,NULL), (11,2,'website_hosting','active',1,NULL);
        INSERT INTO websites VALUES (20,10,'Juniper Art School',1), (21,11,'Other Art School',1);
        INSERT INTO users VALUES (1,1,1), (2,2,1);
        INSERT INTO roles VALUES (1,'customer'), (2,'admin');
        INSERT INTO user_roles VALUES (1,1), (2,1);
        SQL);
    foreach (['039_paid_access_member_downloads.sql', '040_paid_access_private_pages.sql', '042_paid_access_private_page_attachments.sql'] as $filename) {
        $migration = file_get_contents(dirname(__DIR__, 2) . '/migrations/' . $filename);
        if ($migration === false) {
            throw new RuntimeException('Missing paid access migration ' . $filename);
        }
        $migration = str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'BIGINT UNSIGNED', 'TINYINT UNSIGNED', 'INT UNSIGNED', 'MEDIUMBLOB',
            'CHARACTER SET ascii COLLATE ascii_bin', 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'],
            ['INTEGER PRIMARY KEY AUTOINCREMENT', 'INTEGER', 'INTEGER', 'INTEGER', 'BLOB', '', ''], $migration);
        $db->exec((string) preg_replace('/UNIQUE KEY \w+ /', 'UNIQUE ', $migration));
    }
    $app->signedIn = ['id' => 1, 'customer_id' => 1, 'name' => 'Sample owner', 'roles' => ['customer']];

    return $app;
}

function member_download_dispatch(Application $app): Closure
{
    $root = dirname(__DIR__, 2);
    $router = (static fn (string $file): Application => require $file)($root . '/bootstrap/app.php')->router();

    return static fn (string $method, string $path, array $form = [], array $query = [], array $server = [], array $files = []): array =>
        builder_draft_response($router->dispatch(new Request($method, $path, $query, $form, '', $server, $files), $app));
}

function member_download_fixture_pdf(): string
{
    return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n% Workshop fixture \0\xF1\n%%EOF\n";
}
