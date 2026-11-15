<?php

declare(strict_types=1);

use App\Application;
use App\Http\Request;
use Tests\Support\BuilderSocialLinksFixture;

require_once __DIR__ . '/BuilderDraftControllerFixture.php';

function with_paid_access_fixture(callable $test): void
{
    $root = dirname(__DIR__, 2);
    $fixture = new BuilderSocialLinksFixture();
    $previousSession = $_SESSION ?? [];
    $_SESSION = ['_csrf_token' => 'paid-access-fixture'];
    try {
        $app = builder_draft_controller_application($fixture);
        $db = $app->db()->pdo();
        $sql = file_get_contents($root . '/migrations/038_paid_access_offer_drafts.sql');
        if ($sql === false) {
            throw new RuntimeException('Offer draft migration missing.');
        }
        $db->exec('PRAGMA foreign_keys = ON');
        $db->exec(str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'BIGINT UNSIGNED', 'INT UNSIGNED', ' ENGINE=InnoDB'],
            ['INTEGER PRIMARY KEY AUTOINCREMENT', 'INTEGER', 'INTEGER', ''], $sql));
        $db->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER;
            ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
            CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER, PRIMARY KEY (user_id, role_id));
            INSERT INTO roles VALUES (1, 'customer'), (2, 'admin');
            INSERT INTO users (id,name,customer_id) VALUES (1,'Sample owner',1), (2,'Other owner',2);
            INSERT INTO user_roles VALUES (1,1), (2,1);
            INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status)
            VALUES (11,1,1,'Another website','website_hosting','active','paid'),
                   (12,2,1,'External website','website_hosting','active','paid');
            INSERT INTO websites (id,service_id,name,theme_json,publish_status,builder_enrolled)
            VALUES (21,11,'Another website','{}','draft',1), (22,12,'External website','{}','draft',1);
            INSERT INTO website_pages (id,website_id,title,slug)
            VALUES (133,21,'Another site page','/lessons'), (134,22,'External page','/external')");
        $router = (static fn (string $file): Application => require $file)($root . '/bootstrap/app.php')->router();
        $send = static function (string $method, string $url, array $body = [], ?int $customer = 1, string $role = 'customer') use ($app, $router): array {
            $app->signedIn = $customer === null ? null : ['id' => $customer, 'customer_id' => $customer, 'name' => 'Sample owner', 'roles' => [$role]];
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $path = (string) parse_url($url, PHP_URL_PATH);
            return builder_draft_response($router->dispatch(new Request($method, $path, $query, $body, '', []), $app));
        };
        $test($send, $db, $fixture);
    } finally {
        $_SESSION = $previousSession;
        unset($send, $router, $db, $app);
        gc_collect_cycles();
        $fixture->cleanup();
    }
}
