<?php
declare(strict_types=1);

// Only a generated, private test tree is accepted. This is not a web entrypoint.
if (PHP_SAPI !== 'cli') { exit(2); }
$directory = $argv[1] ?? '';
$command = $argv[2] ?? '';
if (!is_dir($directory) || !is_file($directory . '/.support-recovery-enrollment-fixture')) { exit(2); }
$db = new PDO('sqlite:' . $directory . '/fixture.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if ($command === 'seed') {
    require dirname(__DIR__, 2) . '/src/SupportDesk/Schema.php';
    $origin = $argv[3] ?? '';
    if (!preg_match('#\Ahttps://localhost:[0-9]+\z#D', $origin)) { exit(2); }
    $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY,is_active INTEGER,password_hash TEXT,name TEXT);
        INSERT INTO users VALUES (1,1,'fixture','Synthetic agent'),(2,1,'fixture','Other tenant agent'),(3,1,'fixture','In-house admin'),(4,1,'fixture','Synthetic teammate');
        CREATE TABLE fixture_actor (user_id INTEGER,support_mode INTEGER NOT NULL DEFAULT 0);
        INSERT INTO fixture_actor VALUES (1,0)");
    $db->prepare('UPDATE users SET password_hash=?')->execute([password_hash('synthetic-device-password',PASSWORD_DEFAULT)]);
    $db->exec("ALTER TABLE users ADD COLUMN customer_id BIGINT NULL;ALTER TABLE users ADD COLUMN email TEXT;UPDATE users SET customer_id=CASE id WHEN 3 THEN NULL WHEN 4 THEN 1 ELSE id END,email='agent'||id||'@example.invalid'");
    $db->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER,PRIMARY KEY(user_id,role_id));INSERT INTO roles VALUES(1,'admin'),(2,'customer');INSERT INTO user_roles VALUES(1,2),(2,2),(3,1),(4,2)");
    App\SupportDesk\Schema::install($db);
    $db->exec("INSERT INTO support_workspaces VALUES (1,1,'Synthetic client',1,0),(2,2,'Other tenant',1,0),(3,NULL,'In-house workspace',1,0);
        INSERT INTO support_members VALUES (1,1,'manager',1),(2,2,'agent',1),(3,3,'manager',1)");
    $db->prepare('INSERT INTO support_sites VALUES (1,1,?, ?, ?,1)')->execute(['enrollment-site-000001', 'Synthetic support', $origin]);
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
        if((int)$this->db->query('SELECT support_mode FROM fixture_actor')->fetchColumn()===2){$_SESSION['admin_customer_preview']=['fixture'=>true];}else{unset($_SESSION['admin_customer_preview']);}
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
    $db->exec('INSERT INTO support_workspace_settings VALUES(1,1,7)');
} elseif ($command === 'stats') {
    echo json_encode(['conversations'=>(int)$db->query('SELECT COUNT(*) FROM support_conversations')->fetchColumn(),
        'messages'=>(int)$db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn(),
        'enrollments'=>(int)$db->query('SELECT COUNT(*) FROM support_recovery_enrollments')->fetchColumn(),
        'recoveries'=>(int)$db->query('SELECT COUNT(*) FROM support_recovery_operations')->fetchColumn(),
        'expiry'=>(int)$db->query('SELECT expires_at FROM support_requester_keys LIMIT 1')->fetchColumn()]);
} elseif ($command === 'expire-visitors') {
    $db->exec('UPDATE support_conversations SET requester_expires=0');
} elseif ($command === 'disable-recovery') {
    $db->exec('UPDATE support_workspace_settings SET recovery_days=0');
} elseif ($command === 'old-created') {
    $db->exec('UPDATE support_conversations SET created_at=created_at-3600');
} else { exit(2); }
