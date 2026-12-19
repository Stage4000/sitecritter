<?php

declare(strict_types=1);

require_once __DIR__ . '/FormsDeliveryFixture.php';
require_once __DIR__ . '/WorkspaceNavigationSchema.php';

/** SQLite grammar compatibility only; identity, passwords and sessions are real. */
trait WebsiteMediaFixtureFaults
{
    public ?string $commitFault = null;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $query = str_replace('GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ",")', 'GROUP_CONCAT(r.name, ",")', $query);
        }
        return parent::prepare($query, $options);
    }

    public function commit(): bool
    {
        $result = parent::commit();
        if ($this->commitFault !== null && is_file($this->commitFault)) {
            throw new RuntimeException('Synthetic post-commit acknowledgement fault.');
        }
        return $result;
    }
}

class WebsiteMediaFixturePDO extends PDO
{
    use WebsiteMediaFixtureFaults;
}

if (class_exists(\Pdo\Sqlite::class)) {
    class WebsiteMediaFixtureSqlite extends \Pdo\Sqlite
    {
        use WebsiteMediaFixtureFaults;
    }
}

class WebsiteMediaFixtureDatabase extends App\Database\Database
{
    private WebsiteMediaFixturePDO|WebsiteMediaFixtureSqlite $connection;

    public function __construct(array $config, string $root)
    {
        parent::__construct($config);
        $this->connection = str_starts_with($config['dsn'], 'sqlite:') && class_exists(\Pdo\Sqlite::class)
            ? new WebsiteMediaFixtureSqlite($config['dsn'], $config['user'], $config['pass'], $config['options'])
            : new WebsiteMediaFixturePDO($config['dsn'], $config['user'], $config['pass'], $config['options']);
        if ($this->connection instanceof WebsiteMediaFixtureSqlite) {
            $this->connection->createFunction('NOW', static fn (): string => gmdate('Y-m-d H:i:s'));
        } elseif ($this->connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $this->connection->sqliteCreateFunction('NOW', static fn (): string => gmdate('Y-m-d H:i:s'));
        }
        $this->connection->commitFault = $root . '/commit-fault';
    }

    public function pdo(): PDO { return $this->connection; }
}

class WebsiteMediaFixtureApplication extends App\Application
{
    private WebsiteMediaFixtureDatabase $fixtureDatabase;

    public function __construct(array $config, string $root, ?App\Services\ManagedPathRegistry $managed = null)
    {
        parent::__construct($config,managedPathRegistry:$managed);
        $this->fixtureDatabase = new WebsiteMediaFixtureDatabase($config['db'], $root);
    }

    public function db(): App\Database\Database { return $this->fixtureDatabase; }
}

final class WebsiteMediaFixture
{
    public readonly Tests\Support\BuilderSocialLinksFixture $builder;
    public readonly string $root;
    public readonly App\Application $source;

    private ?PDO $server = null;
    private ?string $database = null;

    public function __construct(bool $mysql = false)
    {
        if ($mysql) {
            $this->builder = new Tests\Support\BuilderSocialLinksFixture();
            $this->root = $this->builder->root;
            try { $this->source = $this->mysqlSource(); }
            catch (Throwable $error) { $this->cleanup(); throw $error; }
            return;
        }
        [$this->builder, $this->source, $pdo] = forms_delivery_fixture(false);
        $this->root = $this->builder->root;
        workspace_navigation_schema($pdo, $this->builder);
        $pdo->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER;
            ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
            ALTER TABLE users ADD COLUMN email TEXT;
            ALTER TABLE users ADD COLUMN password_hash TEXT;
            ALTER TABLE users ADD COLUMN auth_generation INTEGER NOT NULL DEFAULT 0;
            CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER,created_at TEXT,PRIMARY KEY(user_id,role_id));
            INSERT INTO roles VALUES(1,'customer'),(2,'admin');
            INSERT INTO users(id,name,customer_id,email) VALUES(7,'Media owner',1,'media-owner@example.test'),
                (8,'Other media owner',2,'other-media-owner@example.test'),(9,'Media admin',1,'media-admin@example.test'),(10,'Media colleague',1,'media-colleague@example.test');
            INSERT INTO user_roles VALUES(7,1,NOW()),(8,1,NOW()),(9,2,NOW()),(10,1,NOW());
            CREATE TABLE IF NOT EXISTS website_blog_publication_plans (
                article_id INTEGER PRIMARY KEY, article_revision INTEGER, plan_version INTEGER, local_time TEXT,
                timezone TEXT, planned_at_utc TEXT, cancelled INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT);
            UPDATE websites SET publish_status='draft';
            UPDATE website_pages SET is_published=0,published_revision_id=NULL;
            ALTER TABLE orders ADD COLUMN customer_id INTEGER;");
        $pdo->prepare('UPDATE users SET password_hash=?')->execute([password_hash('media-fixture-password', PASSWORD_DEFAULT)]);
        mkdir($this->root . '/state', 0700);
        mkdir($this->root . '/sessions', 0700);
        file_put_contents($this->root . '/media-fixture-marker', 'disposable-media-fixture');
    }

    public function application(string $origin): WebsiteMediaFixtureApplication
    {
        return self::open($this->root, $origin);
    }

    public static function open(string $root, string $origin): WebsiteMediaFixtureApplication
    {
        if (!is_dir($root) || is_link($root) || file_get_contents($root . '/media-fixture-marker') !== 'disposable-media-fixture') {
            throw new RuntimeException('Disposable media fixture missing.');
        }
        $db = ['dsn' => 'sqlite:' . $root . '/fixture.sqlite', 'user' => '', 'pass' => '',
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]];
        if (is_file($root . '/database-fixture.json')) { $db = json_decode(file_get_contents($root . '/database-fixture.json'), true, 16, JSON_THROW_ON_ERROR); }
        $managed = is_file($root.'/checked-project-managed-conflict') ? new class implements App\Services\ManagedPathRegistry {
            public function rootsForService(int $serviceId,int $customerId): array { return $serviceId===13 && $customerId===1 ? ['/reach'] : []; }
        } : null;
        return new WebsiteMediaFixtureApplication([
            'name' => 'SiteCritter media fixture', 'url' => $origin,
            'db' => $db,
            'paths' => ['root' => dirname(__DIR__, 2), 'views' => dirname(__DIR__, 2) . '/views',
                'uploads' => $root . '/uploads', 'imports' => $root . '/imports', 'storage' => $root . '/state'],
            'forms_delivery' => ['enabled' => false],
            'builder_project_draft_save_service' => is_file($root.'/project-draft-save-pin')
                ? (int) file_get_contents($root.'/project-draft-save-pin') : 0,
            'builder_project_export_service' => is_file($root.'/project-export-pin')
                ? (int) file_get_contents($root.'/project-export-pin') : 0,
            'builder' => ['release_bindings' => is_file($root.'/checked-project-fixture') ? [
                13=>['website_id'=>23,'customer_id'=>1,'origin'=>'https://fresh-project.example.invalid'],
            ] : (is_file($root . '/gallery-release-fixture') ? [
                10 => ['website_id' => 20, 'customer_id' => 1, 'origin' => 'https://gallery.example.invalid'],
            ] : [])],
        ], $root, $managed);
    }

    public function seed(int $service, string $name = 'Sample image.png', string $description = 'A sample image.'): array
    {
        $site = [10 => 20, 11 => 21, 12 => 22][$service] ?? throw new RuntimeException('Unknown fixture site.');
        $directory = $this->root . '/uploads/service-' . $service;
        if (!is_dir($directory)) { mkdir($directory, 0700, true); }
        $stored = bin2hex(random_bytes(12)) . '.png';
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=', true);
        file_put_contents($directory . '/' . $stored, $bytes);
        $path = '/uploads/service-' . $service . '/' . $stored;
        $pdo = $this->source->db()->pdo();
        $pdo->prepare("INSERT INTO website_assets(website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text,created_at,updated_at)
            VALUES(?,?,?,'image/png',?,?,?,NOW(),NOW())")->execute([$site,$name,$stored,strlen($bytes),$path,$description]);
        return ['id' => (int) $pdo->lastInsertId(), 'public_path' => $path];
    }

    public function state(): array
    {
        $pdo = $this->source->db()->pdo();
        return ['assets' => $pdo->query('SELECT id,website_id,original_name,public_path,alt_text FROM website_assets ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'events' => (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='asset_uploaded'")->fetchColumn(),
            'audits' => (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='builder.asset_uploaded'")->fetchColumn(),
            'jobs' => (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn(),
            'revisions' => (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn(),
            'articles' => (int) $pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn(),
            'article_revisions' => (int) $pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn(),
            'products' => $pdo->query('SELECT id,website_id,revision,name,sku,description,price_usd,available,image_asset_id,image_alt_text FROM website_store_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'product_audits' => (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='store.product_draft_saved'")->fetchColumn(),
            'files' => array_map('basename', glob($this->root . '/uploads/service-*/*') ?: []),
            'published' => scandir($this->root . '/published')];
    }

    private function mysqlSource(): App\Application
    {
        $dsn = (string) getenv('MIGRATION_TEST_DSN');
        if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !str_starts_with($dsn, 'mysql:')
            || preg_match('/(?:^mysql:|;)\s*dbname\s*=/i', $dsn)
            || !preg_match('/(?:^mysql:|;)host=(?:127[.]0[.]0[.]1|localhost)(?:;|$)/', $dsn)) {
            throw new RuntimeException('Explicit disposable loopback database authority is required.');
        }
        $user = (string) getenv('MIGRATION_TEST_USER'); $password = (string) getenv('MIGRATION_TEST_PASSWORD');
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
        $this->server = new PDO($dsn, $user, $password, $options);
        $this->database = 'sc_media_workspace_' . bin2hex(random_bytes(8));
        $this->server->exec('CREATE DATABASE `' . $this->database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        file_put_contents($this->root . '/database-fixture.json', json_encode(['dsn' => $dsn . ';dbname=' . $this->database,
            'user' => $user, 'pass' => $password, 'options' => $options], JSON_THROW_ON_ERROR));
        chmod($this->root . '/database-fixture.json', 0600);
        file_put_contents($this->root . '/media-fixture-marker', 'disposable-media-fixture');
        mkdir($this->root . '/state', 0700); mkdir($this->root . '/sessions', 0700);
        $app = self::open($this->root, 'https://fixture.invalid');
        $pdo = $app->db()->pdo();
        foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $file) {
            $sql = file_get_contents($file); if (!is_string($sql)) { throw new RuntimeException('Fixture migration missing.'); } $pdo->exec($sql);
        }
        $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
            (1,'Media customer','customer@example.test',NOW(),NOW()),(2,'Other customer','other@example.test',NOW(),NOW());
            INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin');
            INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES
            (7,1,'Media owner','media-owner@example.test','unused',1,NOW(),NOW()),
            (8,2,'Other media owner','other-media-owner@example.test','unused',1,NOW(),NOW()),
            (9,1,'Media admin','media-admin@example.test','unused',1,NOW(),NOW()),
            (10,1,'Media colleague','media-colleague@example.test','unused',1,NOW(),NOW());
            INSERT INTO user_roles(user_id,role_id,created_at) VALUES(7,1,NOW()),(8,1,NOW()),(9,2,NOW()),(10,1,NOW());
            INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Website','website_hosting',NOW(),NOW());
            INSERT INTO plans(id,product_id,name,price_monthly,storage_gb,email_accounts,builder_enabled,created_at,updated_at)
            VALUES(1,1,'Builder',12,5,0,1,NOW(),NOW());
            INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
            (10,1,1,'First website','website_hosting','active','paid',NOW(),NOW()),
            (11,1,1,'Second website','website_hosting','active','paid',NOW(),NOW()),
            (12,2,1,'Foreign website','website_hosting','active','paid',NOW(),NOW());");
        $insert = $pdo->prepare("INSERT INTO websites(id,service_id,name,site_path,theme_json,builder_enrolled,publish_status,created_at,updated_at) VALUES(?,?,?,?, '{}',1,'draft',NOW(),NOW())");
        foreach ([10 => 20,11 => 21,12 => 22] as $service => $site) { $insert->execute([$site,$service,'Media website ' . $service,$this->root . '/published' . ($service === 10 ? '' : '-' . $service)]); }
        $pdo->prepare('UPDATE users SET password_hash=?')->execute([password_hash('media-fixture-password', PASSWORD_DEFAULT)]);
        $app->builder()->createPage(1,10,['title'=>'Home','slug'=>'/','is_homepage'=>1],null);
        $page = $app->builder()->createPage(1,10,['title'=>'Contact','slug'=>'/contact'],null);
        if ($page !== $this->builder->contactPageId) { throw new RuntimeException('Fixture page identity mismatch.'); }
        $pdo->exec("INSERT INTO website_store_products(id,website_id,revision,name,sku,description,price_usd,available,created_at,updated_at)
            VALUES(1,20,1,'Synthetic mug','fixture-mug','Private synthetic item','12.00',1,NOW(),NOW())");
        return $app;
    }

    public function cleanup(): void
    {
        if ($this->server !== null && $this->database !== null) {
            $this->server->exec('DROP DATABASE `' . $this->database . '`'); $this->database = null;
        }
        $this->builder->cleanup();
    }
}
