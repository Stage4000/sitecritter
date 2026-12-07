<?php

declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

require_once __DIR__ . '/ForumReplyFixture.php';
require_once __DIR__ . '/ForumThreadHistorySchema.php';

function forum_fixture(AuthService $auth, ?PDO $connection = null): Application
{
    $app = new class($auth, $connection) extends Application {
        private readonly ?App\Database\Database $fixtureDatabase;
        public function __construct(private readonly AuthService $fixtureAuth, ?PDO $connection)
        {
            parent::__construct([
                'db' => [
                    'dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
                    'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
                ],
                'name' => 'Forum fixture', 'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
            ]);
            $this->fixtureDatabase=$connection===null?null:new class($connection) extends App\Database\Database {
                public function __construct(private readonly PDO $connection) {parent::__construct([]);}
                public function pdo():PDO {return $this->connection;}
            };
        }

        public function auth(): AuthService
        {
            return $this->fixtureAuth;
        }
        public function db():App\Database\Database {return $this->fixtureDatabase??parent::db();}
    };
    $app->db()->pdo()->exec(<<<'SQL'
        PRAGMA foreign_keys = ON;
        CREATE TABLE plans (id INTEGER PRIMARY KEY, builder_enabled INTEGER NOT NULL);
        CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, service_type TEXT NOT NULL, plan_id INTEGER NOT NULL);
        CREATE TABLE websites (id INTEGER PRIMARY KEY, service_id INTEGER NOT NULL UNIQUE, name TEXT NOT NULL, builder_enrolled INTEGER NOT NULL, theme_json TEXT);
        CREATE TABLE users (id INTEGER PRIMARY KEY, customer_id INTEGER, is_active INTEGER NOT NULL);
        CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT NOT NULL);
        CREATE TABLE user_roles (user_id INTEGER NOT NULL, role_id INTEGER NOT NULL, PRIMARY KEY (user_id, role_id));
        CREATE TABLE forum_categories (
            id INTEGER PRIMARY KEY, website_id INTEGER NOT NULL REFERENCES websites(id) ON DELETE CASCADE, name TEXT NOT NULL,
            name_key TEXT NOT NULL, description TEXT NOT NULL, is_archived INTEGER NOT NULL DEFAULT 0,
            revision INTEGER NOT NULL DEFAULT 1, UNIQUE(website_id, name_key)
        );
        CREATE TABLE forum_threads (
            id INTEGER PRIMARY KEY, category_id INTEGER NOT NULL REFERENCES forum_categories(id) ON DELETE CASCADE,
            create_key TEXT NOT NULL UNIQUE, title TEXT NOT NULL, body_text TEXT NOT NULL,
            is_locked INTEGER NOT NULL DEFAULT 0, revision INTEGER NOT NULL DEFAULT 1,
            followup_completed_at TEXT, followup_revision INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE forum_thread_reports (
            id INTEGER PRIMARY KEY, thread_id INTEGER NOT NULL REFERENCES forum_threads(id) ON DELETE CASCADE,
            thread_revision INTEGER NOT NULL, create_key TEXT NOT NULL UNIQUE, reason TEXT NOT NULL,
            actor_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE forum_report_decisions (
            report_id INTEGER NOT NULL REFERENCES forum_thread_reports(id) ON DELETE CASCADE, revision INTEGER NOT NULL,
            is_resolved INTEGER NOT NULL, reason TEXT NOT NULL, actor_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (report_id, revision)
        );
        INSERT INTO users VALUES (1, 1, 1), (2, 2, 1), (3, 1, 0), (4, 1, 1), (5, 1, 1);
        INSERT INTO roles VALUES (1, 'customer'), (2, 'admin'), (3, 'member');
        INSERT INTO user_roles VALUES (1, 1), (2, 1), (3, 1), (4, 1), (4, 2), (5, 3);
        INSERT INTO plans VALUES (1, 1), (2, 0);
        INSERT INTO services VALUES (10, 1, 'website_hosting', 1), (11, 1, 'website_hosting', 1),
            (12, 2, 'website_hosting', 1), (13, 1, 'website_hosting', 2), (14, 1, 'website_hosting', 1);
        INSERT INTO websites (id,service_id,name,builder_enrolled) VALUES (20, 10, 'Design shop', 1), (21, 11, 'Other website', 1),
            (22, 12, 'Other customer', 1), (23, 13, 'No entitlement', 1), (24, 14, 'Not enrolled', 0);
        SQL);

    forum_thread_history_fixture_schema($app->db()->pdo());
    return $app;
}

function forum_fixture_auth(): AuthService
{
    return new class extends AuthService {
        public ?array $identity = ['id' => 1, 'customer_id' => 1, 'roles' => ['customer'], 'name' => 'Fixture owner'];

        public function __construct() {}

        public function user(): ?array
        {
            return $this->identity;
        }
    };
}

function forum_fixture_dispatch(Application $app): Closure
{
    $registeredRoutes = static fn (): \App\Http\Router => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router();
    $router = $registeredRoutes();
    return static function (string $method, string $path, array $form = [], array $query = [], array $server = []) use ($router, $app): array {
        $response = $router->dispatch(new Request($method, $path, $query, $form, '', $server), $app);
        $property = static fn (string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);
        return [$property('status'), $property('headers'), $property('body')];
    };
}
