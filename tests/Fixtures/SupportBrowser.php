<?php
declare(strict_types=1);

// Only a generated, private test tree is accepted. This is not a web entrypoint.
if (PHP_SAPI !== 'cli') { exit(2); }
$directory = $argv[1] ?? '';
$command = $argv[2] ?? '';
if (!is_dir($directory) || !is_file($directory . '/.support-browser-fixture')) { exit(2); }
$db = new PDO('sqlite:' . $directory . '/fixture.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if ($command === 'seed') {
    require dirname(__DIR__, 2) . '/src/SupportDesk/Schema.php';
    $origin = $argv[3] ?? '';
    if (!preg_match('#\Ahttps://localhost:[0-9]+\z#D', $origin)) { exit(2); }
    $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY,is_active INTEGER,password_hash TEXT,name TEXT);
        INSERT INTO users VALUES (1,1,'fixture','Synthetic agent'),(2,1,'fixture','Other tenant agent');
        CREATE TABLE fixture_actor (user_id INTEGER,support_mode INTEGER NOT NULL DEFAULT 0);
        INSERT INTO fixture_actor VALUES (1,0)");
    $db->prepare('UPDATE users SET password_hash=?')->execute([password_hash('synthetic-device-password',PASSWORD_DEFAULT)]);
    App\SupportDesk\Schema::install($db);
    $db->exec("INSERT INTO support_workspaces VALUES (1,1,'Synthetic client',1,0),(2,2,'Other tenant',1,0);
        INSERT INTO support_members VALUES (1,1,'manager',1),(2,2,'agent',1)");
    $db->prepare('INSERT INTO support_sites VALUES (1,1,?, ?, ?,1)')->execute(['browser-site-000001', 'Synthetic support', $origin]);
    $bootstrap = <<<'PHP'
<?php
declare(strict_types=1);
$root=dirname(__DIR__);
spl_autoload_register(static function(string $class) use($root): void {
    if(str_starts_with($class,'App\\SupportDesk\\')) {
        require $root.'/src/SupportDesk/'.substr($class,16).'.php';
    }
});
function csrf_token(): string { return $_SESSION['_csrf_token']??=bin2hex(random_bytes(32)); }
final class SupportBrowserDb {
    public function __construct(private PDO $db) {}
    public function pdo(): PDO { return $this->db; }
}
final class SupportBrowserAuth {
    public function __construct(private PDO $db) {}
    public function refreshUser(): ?array {
        if ((int)$this->db->query('SELECT support_mode FROM fixture_actor')->fetchColumn()===1) {
            $_SESSION['customer_support_session']=['fixture'=>true];
        } else { unset($_SESSION['customer_support_session']); }
        return $this->db->query('SELECT u.id FROM users u JOIN fixture_actor f ON f.user_id=u.id WHERE u.is_active=1')->fetch(PDO::FETCH_ASSOC)?:null;
    }
}
final class SupportBrowserApp {
    public function __construct(private PDO $db) {}
    public function db(): SupportBrowserDb { return new SupportBrowserDb($this->db); }
    public function auth(): SupportBrowserAuth { return new SupportBrowserAuth($this->db); }
}
$db=new PDO('sqlite:'.$root.'/fixture.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
return new SupportBrowserApp($db);
PHP;
    // The bootstrap is a deliberate authentication seam. Only support source,
    // persistence, HTTP adaptation and actual browser behavior are under test.
    file_put_contents($directory . '/bootstrap/app.php', $bootstrap);
} elseif ($command === 'revoke') {
    $db->exec('UPDATE support_members SET active=0 WHERE workspace_id=1 AND user_id=1');
} elseif ($command === 'switch') {
    $db->exec('UPDATE fixture_actor SET user_id=2');
} elseif ($command === 'signout') {
    $db->exec('UPDATE fixture_actor SET user_id=0');
} elseif ($command === 'long-workspace') {
    $db->exec("UPDATE support_workspaces SET name='SiteCritter development pilot — synthetic data' WHERE id=1");
} elseif ($command === 'signin') {
    $db->exec('UPDATE fixture_actor SET user_id=1');
} elseif ($command === 'shared-workspace') {
    $db->exec("INSERT INTO support_members VALUES (1,2,'agent',1)");
} elseif ($command === 'device-counts') {
    echo json_encode(['total'=>(int)$db->query('SELECT COUNT(*) FROM support_devices')->fetchColumn(),
        'revoked'=>(int)$db->query('SELECT COUNT(*) FROM support_devices WHERE revoked=1')->fetchColumn()]);
} elseif ($command === 'delegated') {
    $db->exec('UPDATE fixture_actor SET support_mode=1');
} elseif ($command === 'device') {
    foreach (['SupportError','Transaction','DeviceSessions'] as $class) {require_once dirname(__DIR__,2).'/src/SupportDesk/'.$class.'.php';}
    $devices = new App\SupportDesk\DeviceSessions($db);
    $token = $devices->issue(1, 1);
    if ($devices->authenticate($token, 1) !== 1) { throw new RuntimeException('Fixture device is not valid.'); }
    echo $token;
} elseif ($command === 'counts') {
    echo json_encode(['messages' => (int) $db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn(),
        'events' => (int) $db->query('SELECT COUNT(*) FROM support_events')->fetchColumn()], JSON_THROW_ON_ERROR);
} else { exit(2); }
