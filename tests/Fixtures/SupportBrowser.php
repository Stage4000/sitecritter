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
        INSERT INTO users VALUES (1,1,'fixture','Synthetic agent'),(2,1,'fixture','Other tenant agent'),(3,1,'fixture','In-house admin'),(4,1,'fixture','Synthetic teammate');
        CREATE TABLE fixture_actor (user_id INTEGER,support_mode INTEGER NOT NULL DEFAULT 0);
        INSERT INTO fixture_actor VALUES (1,0)");
    $db->prepare('UPDATE users SET password_hash=?')->execute([password_hash('synthetic-device-password',PASSWORD_DEFAULT)]);
    $db->exec("ALTER TABLE users ADD COLUMN customer_id BIGINT NULL;ALTER TABLE users ADD COLUMN email TEXT;UPDATE users SET customer_id=CASE id WHEN 3 THEN NULL WHEN 4 THEN 1 ELSE id END,email='agent'||id||'@example.invalid'");
    $db->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER,PRIMARY KEY(user_id,role_id));INSERT INTO roles VALUES(1,'admin'),(2,'customer');INSERT INTO user_roles VALUES(1,2),(2,2),(3,1),(4,2)");
    App\SupportDesk\Schema::install($db);
    $db->exec("INSERT INTO support_workspaces VALUES (1,1,'Synthetic client',1,0),(2,2,'Other tenant',1,0),(3,NULL,'In-house workspace',1,0);
        INSERT INTO support_members VALUES (1,1,'manager',1),(2,2,'agent',1),(3,3,'manager',1)");
    $db->prepare('INSERT INTO support_sites VALUES (1,1,?, ?, ?,1)')->execute(['browser-site-000001', 'Synthetic support', $origin]);
    $bootstrap = <<<'PHP'
<?php
declare(strict_types=1);
$root=dirname(__DIR__);
// The fixture can simulate an unavailable bootstrap without rewriting cached PHP.
if (is_file($root.'/.startup-unavailable')) { throw new RuntimeException('private synthetic startup failure'); }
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
} elseif ($command === 'revoke') {
    $db->exec('UPDATE support_members SET active=0 WHERE workspace_id=1 AND user_id=1');
} elseif ($command === 'switch') {
    $db->exec('UPDATE fixture_actor SET user_id=2');
} elseif ($command === 'signout') {
    $db->exec('UPDATE fixture_actor SET user_id=0');
} elseif ($command === 'admin') {
    $db->exec('UPDATE fixture_actor SET user_id=3');
} elseif ($command === 'setup-counts') {
    echo json_encode(['workspaces'=>(int)$db->query('SELECT COUNT(*) FROM support_workspaces')->fetchColumn(),'operations'=>(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn(),'recovery_operations'=>(int)$db->query('SELECT COUNT(*) FROM support_recovery_operations')->fetchColumn()]);
} elseif ($command === 'enable-recovery') {
    $db->exec('INSERT INTO support_workspace_settings VALUES(1,1,7)');
} elseif ($command === 'expire-visitors') {
    $db->exec('UPDATE support_conversations SET requester_expires=0');
} elseif ($command === 'long-workspace') {
    $db->exec("UPDATE support_workspaces SET name='SiteCritter development pilot — synthetic data' WHERE id=1");
} elseif ($command === 'signin') {
    $db->exec('UPDATE fixture_actor SET user_id=1');
} elseif ($command === 'shared-workspace') {
    $db->exec("UPDATE users SET customer_id=1 WHERE id=2;INSERT INTO support_members VALUES (1,2,'agent',1)");
} elseif ($command === 'batch-second-workspace') {
    $db->exec("INSERT INTO support_workspaces VALUES(4,1,'Second batch workspace',1,0);INSERT INTO support_members VALUES(4,1,'manager',1)");
    $site=$db->query('SELECT * FROM support_sites WHERE id=1')->fetch(PDO::FETCH_NUM);
    $site[0]=4;$site[1]=4;$site[2]='batch-second-site';$site[3]='Second batch site';
    $db->prepare('INSERT INTO support_sites VALUES(?,?,?,?,?,?)')->execute($site);
} elseif ($command === 'device-expire') {
    $db->prepare('UPDATE support_devices SET idle_until=0 WHERE selector=?')->execute([$argv[3] ?? '']);
} elseif ($command === 'device-counts') {
    echo json_encode(['total'=>(int)$db->query('SELECT COUNT(*) FROM support_devices')->fetchColumn(),
        'revoked'=>(int)$db->query('SELECT COUNT(*) FROM support_devices WHERE revoked=1')->fetchColumn()]);
} elseif ($command === 'preview') {
    $db->exec('UPDATE fixture_actor SET support_mode=2');
} elseif ($command === 'delegated') {
    $db->exec('UPDATE fixture_actor SET support_mode=1');
} elseif ($command === 'device') {
    foreach (['SupportError','Transaction','DeviceSessions'] as $class) {require_once dirname(__DIR__,2).'/src/SupportDesk/'.$class.'.php';}
    $devices = new App\SupportDesk\DeviceSessions($db);
    $token = $devices->issue(1, 1);
    if ($devices->authenticate($token, 1) !== 1) { throw new RuntimeException('Fixture device is not valid.'); }
    echo $token;
} elseif ($command === 'many-tickets') {
    // Publish the whole queue at once. A commit per row makes this fixture
    // depend on disk latency and can leave a partial inbox after an error.
    $db->beginTransaction();
    $s=$db->prepare("INSERT INTO support_conversations(workspace_id,site_id,requester_hash,requester_expires,creation_key,subject,created_at,updated_at) VALUES(1,1,?,? ,?,?,?,?)");
    for($i=0;$i<101;$i++){$s->execute([str_repeat('a',64),time()+86400,'pagination-fixture-'.sprintf('%04d',$i),'Paged ticket '.$i,time(),time()]);}
    $db->exec("INSERT INTO support_messages(workspace_id,conversation_id,author_kind,author_id,client_id,visibility,body,created_at) VALUES(1,1,'visitor',0,'pagination-message-001','public','Historical unread message',1)");
    $db->commit();
} elseif ($command === 'status-tickets') {
    $db->beginTransaction();
    $s=$db->prepare("INSERT INTO support_conversations(workspace_id,site_id,requester_hash,requester_expires,creation_key,subject,status,created_at,updated_at) VALUES(1,1,?,?,?,?,?,?,?)");
    for($i=0;$i<241;$i++){$s->execute([str_repeat('a',64),time()+86400,'status-fixture-'.sprintf('%04d',$i),'Status ticket '.$i,$i%2===0?'pending':'open',time(),time()]);}
    $db->commit();
} elseif ($command === 'duplicate-subjects') {
    $db->exec("UPDATE support_conversations SET subject='Shared support question' WHERE id IN (100,101)");
} elseif ($command === 'long-history') {
    $db->beginTransaction();
    $s=$db->prepare("INSERT INTO support_messages(workspace_id,conversation_id,author_kind,author_id,client_id,visibility,body,created_at) VALUES(1,1,?,?,?,?,?,?)");
    for($i=1;$i<=240;$i++){
        $internal=$i%3===0;
        $s->execute([$internal?'agent':'visitor',$internal?1:0,'history-fixture-'.sprintf('%04d',$i),$internal?'internal':'public',($internal?'PRIVATE PAGED NOTE ':'Paged public message ').$i,time()]);
    }
    $db->exec('UPDATE support_conversations SET version=version+240 WHERE id=1');
    $db->commit();
} elseif ($command === 'search-tickets') {
    $db->beginTransaction();
    $s=$db->prepare("INSERT INTO support_conversations(workspace_id,site_id,requester_hash,requester_expires,creation_key,subject,created_at,updated_at) VALUES(1,1,?,?,?,?,?,?)");
    for($i=0;$i<241;$i++){$s->execute([str_repeat('a',64),time()+86400,'search-fixture-'.sprintf('%04d',$i),($i%2?'Other':'Findable').' ticket '.$i,time(),time()]);}
    $s->execute([str_repeat('a',64),time()+86400,'search-literal-0001','Invoice 100% _done!',time(),time()]);
    $db->commit();
} elseif ($command === 'assignment-tickets') {
    $db->beginTransaction();
    $db->exec("INSERT INTO support_members VALUES(1,4,'agent',1)");
    $s=$db->prepare("INSERT INTO support_conversations(workspace_id,site_id,requester_hash,requester_expires,creation_key,subject,status,assigned_user_id,created_at,updated_at) VALUES(1,1,?,?,?,?,?,?,?,?)");
    for($i=0;$i<363;$i++){
        $s->execute([str_repeat('a',64),time()+86400,'assignment-fixture-'.sprintf('%04d',$i),'Assignment ticket '.$i,$i%2?'pending':'open',$i%3===0?1:($i%3===1?null:4),time(),time()]);
    }
    $db->commit();
} elseif (in_array($command, ['activity-tickets', 'activity-tickets-exact'], true)) {
    $db->beginTransaction();
    $now=time()-60;
    $s=$db->prepare("INSERT INTO support_conversations(workspace_id,site_id,requester_hash,requester_expires,creation_key,subject,created_at,updated_at) VALUES(1,1,?,?,?,?,?,?)");
    for($i=0,$count=$command==='activity-tickets-exact'?100:121;$i<$count;$i++){
        $s->execute([str_repeat('a',64),$now+86400,'activity-fixture-'.sprintf('%04d',$i),'Activity ticket '.$i,$now,$i===0?$now+1:$now]);
    }
    $db->commit();
} elseif ($command === 'reading-tickets') {
    $db->beginTransaction();
    $db->exec("INSERT INTO support_members VALUES(1,4,'agent',1)");
    $ticket=$db->prepare("INSERT INTO support_conversations(workspace_id,site_id,requester_hash,requester_expires,creation_key,subject,status,assigned_user_id,created_at,updated_at) VALUES(1,1,?,?,?,?,?,?,?,?)");
    $message=$db->prepare("INSERT INTO support_messages(workspace_id,conversation_id,author_kind,author_id,client_id,visibility,body,created_at) VALUES(1,?,'visitor',0,?,'public',?,?)");
    $read=$db->prepare("INSERT INTO support_reads(workspace_id,conversation_id,user_id,message_id) VALUES(1,?,?,?)");
    for($i=0;$i<483;$i++){
        $ticket->execute([str_repeat('a',64),time()+86400,'reading-fixture-'.sprintf('%04d',$i),'Reading ticket '.$i,$i%2?'open':'pending',$i%2?null:1,time(),time()]);
        $id=(int)$db->lastInsertId();$message->execute([$id,'reading-message-'.sprintf('%04d',$i),'Reading message '.$i,time()]);$mid=(int)$db->lastInsertId();
        $read->execute([$id,$i%4===2?4:1,$mid]);
    }
    $db->commit();
} elseif ($command === 'alert-audience-tickets') {
    $db->exec("INSERT INTO support_members VALUES (1,4,'agent',1)");
    $s=$db->prepare("INSERT INTO support_conversations(workspace_id,site_id,requester_hash,requester_expires,creation_key,subject,status,assigned_user_id,created_at,updated_at) VALUES(1,1,?,?,?,?,?,?,?,?)");
    foreach (['Mine'=>1,'Other'=>4,'Unassigned'=>null] as $label=>$owner) {
        $s->execute([str_repeat('a',64),time()+86400,'alert-fixture-'.$label,$label.' alert ticket','open',$owner,time(),time()]);
    }
} elseif ($command === 'alert-audience-reply') {
    $target=$argv[3]??'';
    $nonce=$argv[4]??'';
    $subject=['mine'=>'Mine alert ticket','other'=>'Other alert ticket','unassigned'=>'Unassigned alert ticket'][$target]??null;
    if ($subject===null || !in_array($nonce,['first','second','third'],true)) { exit(2); }
    $s=$db->prepare("INSERT INTO support_messages(workspace_id,conversation_id,author_kind,author_id,client_id,visibility,body,created_at)
        SELECT 1,id,'visitor',0,?,'public','Private visitor synthetic reply',? FROM support_conversations WHERE subject=?");
    $s->execute(['alert-reply-'.$target.'-'.$nonce,time(),$subject]);
} elseif ($command === 'alert-audience-reassign') {
    $target=$argv[3]??'mine';
    $subject=['mine'=>'Mine alert ticket','unassigned'=>'Unassigned alert ticket'][$target]??null;
    if ($subject===null) { exit(2); }
    $db->prepare("UPDATE support_conversations SET assigned_user_id=4,version=version+1 WHERE subject=?")->execute([$subject]);
} elseif ($command === 'page-reply') {
    $db->exec("INSERT INTO support_messages(workspace_id,conversation_id,author_kind,author_id,client_id,visibility,body,created_at) VALUES(1,1,'visitor',0,'pagination-message-002','public','New message on the older page',2)");
} elseif ($command === 'invalid-widget-origin') {
    // Ordinary malformed configuration in the isolated fixture database only.
    $db->prepare('UPDATE support_sites SET origin=? WHERE public_key=?')
        ->execute(['https://client.example.test:65536','browser-site-000001']);
} elseif ($command === 'counts') {
    echo json_encode(['messages' => (int) $db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn(),
        'events' => (int) $db->query('SELECT COUNT(*) FROM support_events')->fetchColumn()], JSON_THROW_ON_ERROR);
} else { exit(2); }
