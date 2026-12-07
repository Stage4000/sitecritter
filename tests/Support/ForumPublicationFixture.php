<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\ForumPublicationService;
use PDO;
use RuntimeException;

/** Shared transaction fault hooks for SQLite and MariaDB publication tests. */
trait ForumPublicationCommitFault
{
    public ?string $commitFault = null;
    public int $commits = 0;

    public function commit(): bool
    {
        ++$this->commits;
        $fault = $this->commitFault;
        $this->commitFault = null;
        if ($fault === 'before') { return false; }
        $result = parent::commit();
        if ($fault === 'after') { throw new RuntimeException('Synthetic unconfirmed commit outcome.'); }
        return $result;
    }
}

if (class_exists(\Pdo\Sqlite::class)) {
    final class ForumPublicationPdo extends \Pdo\Sqlite
    {
        use ForumPublicationCommitFault;
    }
} else {
    final class ForumPublicationPdo extends PDO
    {
        use ForumPublicationCommitFault;
    }
}

/** MariaDB tests need the commit hooks, not SQLite driver methods. */
final class ForumPublicationMariaDbPdo extends PDO
{
    use ForumPublicationCommitFault;
}

/** Actual Application/services/controllers; only identity SQL is adapted for SQLite. */
final class ForumPublicationFixture
{
    public readonly Application $app;
    public readonly PDO $pdo;
    public ?int $actor = 1;
    public int $identityRefreshes = 0;
    private readonly bool $hadSession;
    private readonly mixed $previousSession;
    private readonly bool $hadRequestUri;
    private readonly mixed $previousRequestUri;

    public function __construct(?PDO $pdo = null, bool $createSchema = true)
    {
        $this->hadSession = array_key_exists('_SESSION', $GLOBALS);
        $this->previousSession = $GLOBALS['_SESSION'] ?? null;
        $this->hadRequestUri = array_key_exists('REQUEST_URI', $_SERVER);
        $this->previousRequestUri = $_SERVER['REQUEST_URI'] ?? null;
        $this->pdo = $pdo ?? new ForumPublicationPdo('sqlite::memory:', '', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys=ON');
            $now = static fn (): string => '2026-12-03 20:00:00';
            if ($this->pdo instanceof \Pdo\Sqlite) {
                $this->pdo->createFunction('NOW', $now);
            } else {
                $this->pdo->sqliteCreateFunction('NOW', $now);
            }
        }
        $this->app = new class($this) extends Application {
            private readonly Database $fixtureDatabase;
            private readonly AuthService $fixtureAuth;

            public function __construct(private readonly ForumPublicationFixture $fixture)
            {
                parent::__construct(['name' => 'SiteCritter', 'url' => 'https://panel.example.invalid',
                    'db' => [], 'paths' => ['views' => dirname(__DIR__, 2) . '/views']]);
                $this->fixtureDatabase = new class($fixture->pdo) extends Database {
                    public function __construct(private readonly PDO $connection) { parent::__construct([]); }
                    public function pdo(): PDO { return $this->connection; }
                };
                $this->fixtureAuth = new class($this, $fixture) extends AuthService {
                    public function __construct(private readonly Application $fixtureApp, private readonly ForumPublicationFixture $fixture)
                    { parent::__construct($fixtureApp); }
                    public function user(): ?array
                    {
                        if ($this->fixture->actor === null) { return null; }
                        $q = $this->fixtureApp->db()->pdo()->prepare('SELECT id,customer_id,name,email FROM users WHERE id=? AND is_active=1');
                        $q->execute([$this->fixture->actor]); $user = $q->fetch(PDO::FETCH_ASSOC);
                        if ($user === false) { return null; }
                        $q = $this->fixtureApp->db()->pdo()->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=? ORDER BY r.name');
                        $q->execute([$this->fixture->actor]);
                        return $user + ['roles' => $q->fetchAll(PDO::FETCH_COLUMN)];
                    }
                    public function refreshUser(): ?array { ++$this->fixture->identityRefreshes; return $this->user(); }
                };
            }
            public function db(): Database { return $this->fixtureDatabase; }
            public function auth(): AuthService { return $this->fixtureAuth; }
        };
        if ($createSchema) { $this->schema(); $this->seed(); }
    }

    public function close(): void
    {
        if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
        if ($this->hadSession) { $GLOBALS['_SESSION'] = $this->previousSession; } else { unset($GLOBALS['_SESSION']); }
        if ($this->hadRequestUri) { $_SERVER['REQUEST_URI'] = $this->previousRequestUri; } else { unset($_SERVER['REQUEST_URI']); }
    }

    public function service(): ForumPublicationService { return new ForumPublicationService($this->app); }

    /** Routes come from the application bootstrap, not a parallel test route registry. */
    public function dispatch(string $method, string $path, array $body = [], array $query = [], array $server = []): array
    {
        static $router = null;
        $router ??= (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router();
        $response = $router->dispatch(new Request($method, $path, $query, $body, '', $server), $this->app);
        $read = static fn (string $name): mixed => (new \ReflectionProperty(Response::class, $name))->getValue($response);
        return [$read('status'), $read('headers'), $read('body')];
    }

    public function rows(string $table): array
    {
        if (!in_array($table, ['forum_publications', 'audit_logs'], true)) { throw new RuntimeException('Unexpected fixture table.'); }
        return $this->pdo->query('SELECT * FROM ' . $table . ' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function review(array $ids = [100], int $revision = 0): array { return $this->service()->review(1, 10, 1, $ids, $revision); }
    public function publish(array $ids = [100], int $revision = 0): array
    {
        $review = $this->review($ids, $revision);
        return $this->service()->publish(1, 10, 1, $ids, $revision, $review['fingerprint'], true);
    }

    private function schema(): void
    {
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT NOT NULL);
            CREATE TABLE users(id INTEGER PRIMARY KEY,customer_id INTEGER,name TEXT NOT NULL,email TEXT NOT NULL,is_active INTEGER NOT NULL);
            CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT NOT NULL);
            CREATE TABLE user_roles(user_id INTEGER NOT NULL REFERENCES users(id),role_id INTEGER NOT NULL REFERENCES roles(id),PRIMARY KEY(user_id,role_id));
            CREATE TABLE plans(id INTEGER PRIMARY KEY,builder_enabled INTEGER NOT NULL);
            CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER NOT NULL,service_type TEXT NOT NULL,plan_id INTEGER NOT NULL,status TEXT NOT NULL,parent_hold_service_id INTEGER);
            CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER NOT NULL UNIQUE,name TEXT NOT NULL,builder_enrolled INTEGER NOT NULL,theme_json TEXT);
            CREATE TABLE forum_categories(id INTEGER PRIMARY KEY,website_id INTEGER NOT NULL REFERENCES websites(id) ON DELETE CASCADE,name TEXT NOT NULL,name_key TEXT NOT NULL,description TEXT NOT NULL,is_archived INTEGER NOT NULL DEFAULT 0,revision INTEGER NOT NULL DEFAULT 1,UNIQUE(website_id,name_key));
            CREATE TABLE forum_threads(id INTEGER PRIMARY KEY,category_id INTEGER NOT NULL REFERENCES forum_categories(id) ON DELETE CASCADE,create_key TEXT NOT NULL UNIQUE,title TEXT NOT NULL,body_text TEXT NOT NULL,is_locked INTEGER NOT NULL DEFAULT 0,revision INTEGER NOT NULL DEFAULT 1,followup_completed_at TEXT,followup_revision INTEGER NOT NULL DEFAULT 0);
            CREATE TABLE forum_thread_reports(id INTEGER PRIMARY KEY,thread_id INTEGER NOT NULL,reason TEXT NOT NULL);
            CREATE TABLE forum_thread_replies(id INTEGER PRIMARY KEY,thread_id INTEGER NOT NULL,body_text TEXT NOT NULL);
            CREATE TABLE forum_reply_decisions(reply_id INTEGER NOT NULL,revision INTEGER NOT NULL,is_hidden INTEGER NOT NULL,reason TEXT NOT NULL,PRIMARY KEY(reply_id,revision));
            CREATE TABLE audit_logs(id INTEGER PRIMARY KEY,actor_user_id INTEGER REFERENCES users(id),action TEXT NOT NULL,entity_type TEXT NOT NULL,entity_id INTEGER,context_json TEXT,created_at TEXT NOT NULL);
            SQL);
        // Publication DDL is initialized from the real migration once its source is available.
        $migration = dirname(__DIR__, 2) . '/migrations/082_forum_public_reading.sql';
        if (!is_file($migration)) { throw new RuntimeException('Forum publication migration source is not available.'); }
        $sql = file_get_contents($migration);
        if (!is_string($sql)) { throw new RuntimeException('Forum publication migration could not be read.'); }
        $sql = preg_replace('/UNIQUE KEY \w+ \(([^)]+)\)/', 'UNIQUE ($1)', $sql);
        $sql = preg_replace('/^\s*(?:KEY|INDEX)\s+[^\n]+,?\s*$/m', '', $sql ?? '');
        $sql = preg_replace('/\s+CHARACTER SET\s+\w+\s+COLLATE\s+\w+/i', '', $sql ?? '');
        $sql = preg_replace('/\) ENGINE=InnoDB[^;]*;/i', ');', $sql ?? '');
        $sql = preg_replace('/,\s*\)/', ')', $sql ?? '');
        $this->pdo->exec($sql ?? '');
        require_once __DIR__.'/ForumThreadHistorySchema.php';
        \forum_thread_history_fixture_schema($this->pdo);
    }

    private function seed(): void
    {
        $this->pdo->exec(<<<'SQL'
            INSERT INTO customers VALUES(1,'Synthetic owner account'),(2,'Other account');
            INSERT INTO users VALUES(1,1,'Fixture owner','owner@example.invalid',1),(2,2,'Other owner','other@example.invalid',1),(3,1,'Inactive owner','inactive@example.invalid',0),(4,1,'Dual role','admin@example.invalid',1),(5,1,'Website member','member@example.invalid',1);
            INSERT INTO roles VALUES(1,'customer'),(2,'admin'),(3,'member');
            INSERT INTO user_roles VALUES(1,1),(2,1),(3,1),(4,1),(4,2),(5,3);
            INSERT INTO plans VALUES(1,1),(2,0);
            INSERT INTO services VALUES(10,1,'website_hosting',1,'active',NULL),(11,1,'website_hosting',1,'active',NULL),(12,2,'website_hosting',1,'active',NULL),(13,1,'website_hosting',2,'active',NULL),(14,1,'website_hosting',1,'active',NULL);
            INSERT INTO websites VALUES(20,10,'Community <studio>',1,'{"accent":"#123456","private_setting":"PRIVATE_SITE_SETTING"}'),(21,11,'Other site',1,'{}'),(22,12,'Other account site',1,'{}'),(23,13,'No Builder entitlement',1,'{}'),(24,14,'Not enrolled',0,'{}');
            INSERT INTO forum_categories VALUES(30,20,'Welcome <group>','group','Category description',0,1),(31,20,'PRIVATE ARCHIVED CATEGORY','archived','PRIVATE ARCHIVED DESCRIPTION',1,1),(32,21,'PRIVATE OTHER SITE CATEGORY','other-site','PRIVATE OTHER SITE DESCRIPTION',0,1),(33,22,'PRIVATE OTHER ACCOUNT CATEGORY','other-account','PRIVATE OTHER ACCOUNT DESCRIPTION',0,1);
            INSERT INTO forum_threads(id,category_id,create_key,title,body_text,is_locked,revision) VALUES(100,30,'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa','Welcome <thread>','Opening <script>window.injected=true</script>',0,1),(101,30,'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb','PRIVATE UNSELECTED TITLE','PRIVATE UNSELECTED BODY',0,1),(102,31,'cccccccccccccccccccccccccccccccc','PRIVATE ARCHIVED TITLE','PRIVATE ARCHIVED BODY',0,1),(103,32,'dddddddddddddddddddddddddddddddd','PRIVATE OTHER SITE TITLE','PRIVATE OTHER SITE BODY',0,1),(104,33,'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee','PRIVATE OTHER ACCOUNT TITLE','PRIVATE OTHER ACCOUNT BODY',0,1);
            INSERT INTO forum_thread_reports VALUES(1,100,'PRIVATE REPORT EVIDENCE');
            INSERT INTO forum_thread_replies VALUES(1,100,'PRIVATE HIDDEN REPLY'),(2,100,'PRIVATE VISIBLE REPLY');
            INSERT INTO forum_reply_decisions VALUES(1,1,1,'PRIVATE MODERATION REASON');
            SQL);
    }
}
