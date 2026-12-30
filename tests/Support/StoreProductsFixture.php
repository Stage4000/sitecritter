<?php

declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use Tests\Support\BuilderSocialLinksFixture;

require_once __DIR__ . '/BuilderSocialLinksFixture.php';
require_once __DIR__ . '/StoreProductMediaSchema.php';

/** Route dispatch uses the production registry, controllers and views with a disposable SQLite database. */
function with_store_products_fixture(callable $test): void
{
    $root = dirname(__DIR__, 2);
    $fixture = new BuilderSocialLinksFixture();
    $session = $_SESSION ?? null;
    try {
        $source = $fixture->application();
        $database = $source->db()->pdo();
        foreach (['026_website_store_products.sql', '032_website_store_variants.sql', '034_website_store_settings.sql',
            '036_website_store_checkout_drafts.sql'] as $name) {
            $migration = file_get_contents($root . '/migrations/' . $name);
            if (!is_string($migration)) {
                throw new RuntimeException('Store migration is missing.');
            }
            $migration = str_replace(
                ['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'BIGINT UNSIGNED', 'DECIMAL(10,2)', 'TINYINT(1)',
                    'UNIQUE KEY uq_store_product_website_sku', 'UNIQUE KEY uq_store_variant_website_sku',
                    'UNIQUE KEY uq_store_checkout_operation', '    INDEX idx_store_products_website (website_id, id),',
                    '    INDEX idx_store_variant_product (website_id, product_id, id),',
                    '    INDEX idx_store_checkout_drafts (website_id, customer_id, id),', ' ENGINE=InnoDB'],
                ['INTEGER PRIMARY KEY', 'INTEGER', 'TEXT', 'INTEGER', 'UNIQUE', 'UNIQUE', 'UNIQUE', '', '', '', ''],
                $migration
            );
            $database->exec($migration);
        }
        store_product_media_sqlite_schema($database);
        website_media_sqlite_columns($database);
        $database->exec("PRAGMA foreign_keys = ON;
            ALTER TABLE backups ADD COLUMN backup_type TEXT;
            ALTER TABLE backups ADD COLUMN status TEXT NOT NULL DEFAULT 'queued';
            ALTER TABLE backups ADD COLUMN completed_at TEXT");
        $database->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER;
            ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
            ALTER TABLE products ADD COLUMN description TEXT NOT NULL DEFAULT '';
            ALTER TABLE products ADD COLUMN service_type TEXT NOT NULL DEFAULT 'website_hosting';
            ALTER TABLE products ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
            ALTER TABLE plans ADD COLUMN price_monthly TEXT NOT NULL DEFAULT '12.00';
            ALTER TABLE plans ADD COLUMN billing_model TEXT;
            ALTER TABLE plans ADD COLUMN billing_unit_amount TEXT;
            ALTER TABLE plans ADD COLUMN currency TEXT NOT NULL DEFAULT 'USD';
            ALTER TABLE plans ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
            ALTER TABLE plans ADD COLUMN free_website_signup INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE plans ADD COLUMN raw_hosting_pilot INTEGER NOT NULL DEFAULT 0;
            CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER, PRIMARY KEY (user_id, role_id));
            INSERT INTO roles VALUES (1,'customer'), (2,'admin'), (3,'support');
            INSERT INTO users (id,name,customer_id) VALUES (1,'Sample owner',1), (2,'Other owner',2);
            INSERT INTO user_roles VALUES (1,1), (2,1);
            INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status)
            VALUES (11,1,1,'Second website','website_hosting','active','paid'),
                   (12,2,1,'Other account website','website_hosting','active','paid');
            INSERT INTO websites (id,service_id,name,theme_json,publish_status,builder_enrolled)
            VALUES (21,11,'Second website','{}','draft',1), (22,12,'Other account website','{}','draft',1)");

        $config = $source->config();
        $config['name'] = 'SiteCritter fixture';
        $config['paths']['views'] = $root . '/views';
        $auth = new class extends AuthService {
            public ?int $customerId = 1;
            /** @var list<string> */
            public array $roles = ['customer'];
            public ?int $actorId = null;
            public int $reads = 0;
            public mixed $onRead = null;
            public function __construct() {}
            public function user(): ?array
            {
                return $this->customerId === null ? null : [
                    'id' => $this->actorId ?? $this->customerId, 'customer_id' => $this->customerId, 'name' => 'Sample user', 'roles' => $this->roles,
                ];
            }
            public function refreshUser(): ?array
            {
                ++$this->reads;
                if ($this->onRead !== null) { ($this->onRead)($this->reads); }
                return $this->user();
            }
        };
        $app = new class($config, $auth, $source) extends Application {
            public function __construct(array $config, private readonly AuthService $fixtureAuth, private readonly Application $source)
            {
                parent::__construct($config);
            }
            public function auth(): AuthService { return $this->fixtureAuth; }
            public function db(): App\Database\Database { return $this->source->db(); }
        };
        $production = (static fn (string $projectRoot): Application => require $projectRoot . '/bootstrap/app.php')($root);
        $router = $production->router();
        $send = static function (string $method, string $url, array $fields = [], ?int $customer = 1, array $roles = ['customer'], array $server = []) use ($app, $auth, $router): array {
            $auth->customerId = $customer;
            $auth->roles = $roles;
            $_SESSION = ['_csrf_token' => 'store-fixture-token'];
            $path = (string) parse_url($url, PHP_URL_PATH);
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $response = $router->dispatch(new Request($method, $path, $query, $fields, '', $server), $app);
            return [
                'status' => (new ReflectionProperty(Response::class, 'status'))->getValue($response),
                'body' => (new ReflectionProperty(Response::class, 'body'))->getValue($response),
                'headers' => (new ReflectionProperty(Response::class, 'headers'))->getValue($response),
            ];
        };
        $test($send, $database, $fixture, $app, $auth);
    } finally {
        if ($session === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $session;
        }
        unset($send, $router, $app, $source, $database);
        gc_collect_cycles();
        $fixture->cleanup();
    }
}

/** @return array<string,string> */
function store_product_draft(array $overrides = []): array
{
    return $overrides + [
        'name' => 'Sample <b>mug</b>', 'sku' => 'mug-01', 'description' => "First line\nSecond line",
        'price' => '19.9', 'available' => '1', '_csrf' => 'store-fixture-token', 'revision' => '0',
    ];
}

/** @return array<string,string> */
function store_variant_draft(array $overrides = []): array
{
    return $overrides + [
        'name' => 'Blue <b>glaze</b>', 'sku' => 'mug-blue', 'stock_quantity' => '7', 'available' => '1',
        '_csrf' => 'store-fixture-token', 'revision' => '0',
    ];
}

/** Seed an existing image. Native browser cases exercise actual multipart uploads. */
function seed_store_product_photo(PDO $pdo, object $fixture, int $service = 10): array
{
    $website = [10 => 20, 11 => 21, 12 => 22][$service];
    $directory = $fixture->root . '/uploads/service-' . $service;
    if (!is_dir($directory)) { mkdir($directory, 0700, true); }
    $stored = bin2hex(random_bytes(12)) . '.png';
    $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=', true);
    file_put_contents($directory . '/' . $stored, $bytes);
    $path = '/uploads/service-' . $service . '/' . $stored;
    $insert = $pdo->prepare("INSERT INTO website_assets(website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text,created_at,updated_at)
        VALUES(?,'Existing product image.png',?,'image/png',?,?,'Existing image description.',NOW(),NOW())");
    $insert->execute([$website, $stored, strlen($bytes), $path]);
    return ['id' => (int) $pdo->lastInsertId(), 'disk' => $directory . '/' . $stored, 'public_path' => $path];
}
