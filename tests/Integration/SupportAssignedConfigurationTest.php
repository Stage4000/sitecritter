<?php
declare(strict_types=1);

use App\SupportDesk\{ConfigurationCenter,Schema,Settings,SupportError};

require dirname(__DIR__).'/bootstrap.php';

final class AssignedConfigurationWriterPdo extends PDO
{
    public bool $pause = false;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->pause && str_starts_with($query,'UPDATE support_workspaces SET name=')) {
            $this->pause = false;
            fwrite(STDOUT,"authorized\n");
            if (fgets(STDIN) !== "continue\n") {
                throw new RuntimeException('Fixture continuation missing.');
            }
        }
        return parent::prepare($query,$options);
    }
}

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    throw new RuntimeException('Assigned configuration requires explicit disposable database creation authority.');
}
$user = (string)getenv('MIGRATION_TEST_USER');
$password = (string)getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false];

if (($argv[1] ?? '') === '--worker') {
    $database = (string)getenv('SUPPORT_CONFIGURATION_TEST_DATABASE');
    if (!preg_match('/\Asc_cfg_[a-f0-9]{16}\z/D',$database)) {
        exit(2);
    }
    $db = new AssignedConfigurationWriterPdo($dsn.';dbname='.$database,$user,$password,$options);
    $input = json_decode((string)fgets(STDIN),true,16,JSON_THROW_ON_ERROR);
    $db->pause = $input['pause'] ?? false;
    fwrite(STDOUT,"ready\n");
    if (fgets(STDIN) !== "go\n") {
        exit(2);
    }
    try {
        $result = (new Settings($db))->changeAssigned(
            $input['user'] ?? 1,'synthetic-maria-config-password',$input['operation'],
            $input['action'] ?? 'workspace',$input['workspace'] ?? 1,$input['version'] ?? 1,$input['data']
        );
        echo json_encode(['status'=>200,'result'=>$result],JSON_THROW_ON_ERROR)."\n";
    } catch (Throwable $error) {
        echo json_encode(['status'=>$error instanceof SupportError?$error->status:503,
            'error_class'=>$error::class],JSON_THROW_ON_ERROR)."\n";
    }
    exit;
}

$server = new PDO($dsn,$user,$password,$options);
$database = 'sc_cfg_'.bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE '.$database);
$children = [];
$groups = 0;
function configMariaDenied(callable $action, int $status): void
{
    try { $action(); } catch (SupportError $error) { test_assert_same($status,$error->status); return; }
    throw new RuntimeException('Expected configuration denial.');
}
function configMariaLine($stream): string
{
    $deadline = microtime(true)+8;
    while (microtime(true)<$deadline) {
        $read = [$stream];
        $write = $except = [];
        if (stream_select($read,$write,$except,0,200000)>0) {
            $line = fgets($stream);
            if ($line !== false) return trim($line);
        }
    }
    throw new RuntimeException('Disposable configuration worker timed out.');
}
function configMariaGroup(string $name): void
{
    ++$GLOBALS['groups'];
    echo 'PASS MariaDB '.$name."\n";
}
try {
    $db = new PDO($dsn.';dbname='.$database,$user,$password,$options);
    $db->exec("CREATE TABLE users(id BIGINT PRIMARY KEY,customer_id BIGINT NULL,name VARCHAR(160),
        email VARCHAR(255),password_hash VARCHAR(255),is_active INTEGER) ENGINE=InnoDB;
        CREATE TABLE roles(id BIGINT PRIMARY KEY,name VARCHAR(40)) ENGINE=InnoDB;
        CREATE TABLE user_roles(user_id BIGINT,role_id BIGINT,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB;
        INSERT INTO roles VALUES(1,'admin'),(2,'customer')");
    Schema::install($db);
    $hash = password_hash('synthetic-maria-config-password',PASSWORD_DEFAULT);
    $reset = static function() use ($db,$hash): void {
        $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            if (is_string($table) && preg_match('/\Asupport_[a-z_]+\z/D',$table)) {
                $db->exec('TRUNCATE TABLE '.$table);
            }
        }
        $db->exec('DELETE FROM user_roles;DELETE FROM users');
        $insert = $db->prepare('INSERT INTO users VALUES(?,?,?,?,?,1)');
        foreach ([[1,1,'Client manager'],[2,2,'Foreign manager'],[3,null,'In-house manager'],[4,1,'Other client manager']] as [$id,$owner,$name]) {
            $insert->execute([$id,$owner,$name,'native'.$id.'@example.invalid',$hash]);
            $db->prepare('INSERT INTO user_roles VALUES(?,?)')->execute([$id,$id===3?1:2]);
        }
        $db->exec("INSERT INTO support_workspaces VALUES(1,1,'Client A',1,0),(2,2,'Foreign client',1,0),(3,NULL,'In house',1,0);
            INSERT INTO support_members VALUES(1,1,'manager',1),(2,2,'manager',1),(3,3,'manager',1);
            INSERT INTO support_sites VALUES(1,1,'maria-config-site-0001','Client site','https://client.example',1),
                (2,2,'maria-config-site-0002','Foreign site','https://foreign.example',1)");
    };
    $post = static function(array $model, string $name): array {
        $binding = $model['forms']['workspace'];
        return [
            'account'=>'1','workspace'=>'1','version'=>(string)$binding['version'],
            'action'=>'workspace','form_token'=>$binding['token'],'intent'=>'save',
            'password'=>'synthetic-maria-config-password','name'=>$name,'enabled'=>'1',
            'recovery_days'=>'0','confirmed'=>'1',
            'review_version'=>(string)$model['detail']['workspace']['version'],
        ];
    };
    $launch = static function(array $input) use (&$children,$database): array {
        $environment = array_merge(getenv(),['SUPPORT_CONFIGURATION_TEST_DATABASE'=>$database]);
        $process = proc_open([PHP_BINARY,__FILE__,'--worker'],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$environment);
        if (!is_resource($process)) throw new RuntimeException('Could not start disposable configuration writer.');
        $handle = ['process'=>$process,'pipes'=>$pipes];
        $children[] = $handle;
        fwrite($pipes[0],json_encode($input,JSON_THROW_ON_ERROR)."\n");
        test_assert_same('ready',configMariaLine($pipes[1]));
        return $handle;
    };
    $go = static function(array $handle): void { fwrite($handle['pipes'][0],"go\n"); };
    $continue = static function(array $handle): void { fwrite($handle['pipes'][0],"continue\n"); };
    $result = static function(array $handle): array {
        $reply = json_decode(configMariaLine($handle['pipes'][1]),true,16,JSON_THROW_ON_ERROR);
        test_assert_true(is_array($reply));
        return $reply;
    };
    $notFinished = static function(array $handle): void {
        $read = [$handle['pipes'][1]];
        $write = $except = [];
        test_assert_same(0,stream_select($read,$write,$except,0,250000),'Concurrent writer must wait for current authority locks.');
    };
    $data = static fn(string $name): array => ['name'=>$name,'enabled'=>true,'recovery_days'=>0];

    $reset();
    $settings = new Settings($db);
    test_assert_same(1,$settings->assignedDetail(1)['workspace']['id']);
    test_assert_same(3,$settings->assignedDetail(3)['workspace']['id']);
    configMariaDenied(fn()=>$settings->assignedDetail(3,1),403);
    $db->exec('UPDATE support_workspaces SET enabled=0 WHERE id=1');
    test_assert_same(false,$settings->assignedDetail(1)['workspace']['enabled']);
    $db->exec("INSERT INTO support_workspaces VALUES(4,1,'Ambiguous hidden workspace',0,0);
        INSERT INTO support_members VALUES(4,1,'agent',1)");
    configMariaDenied(fn()=>$settings->assignedDetail(1),409);
    $settings->changeAssigned(3,'synthetic-maria-config-password','config-inhouse-owned-001',
        'workspace',3,1,['name'=>'In-house configured','enabled'=>true,'recovery_days'=>0]);
    test_assert_same('In-house configured',$db->query('SELECT name FROM support_workspaces WHERE id=3')->fetchColumn());
    test_assert_same('Client A',$db->query('SELECT name FROM support_workspaces WHERE id=1')->fetchColumn());
    configMariaGroup('assigned owner, in-house boundary, disabled repair and ambiguous denial');

    $reset();
    $session = [];
    $center = new ConfigurationCenter($db,$session);
    $request = $post($center->load(1),'Native MySQL save');
    test_assert_same(200,$center->submit(1,$request)['status']);
    test_assert_same(200,$center->submit(1,$request)['status']);
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
    test_assert_true(!str_contains(json_encode($session,JSON_THROW_ON_ERROR),'Native MySQL save'));
    test_assert_true(!str_contains(json_encode($session,JSON_THROW_ON_ERROR),'synthetic-maria-config-password'));
    configMariaGroup('native form identity, durable idempotent replay and metadata privacy');

    $reset();
    $session = [];
    $center = new ConfigurationCenter($db,$session);
    $request = $post($center->load(1),'Atomic native audit');
    $db->exec("CREATE TRIGGER cfg_reject_admin BEFORE INSERT ON support_admin_events
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic private audit failure'");
    test_assert_same(503,$center->submit(1,$request)['status']);
    test_assert_same('Client A',$db->query('SELECT name FROM support_workspaces WHERE id=1')->fetchColumn());
    test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
    $db->exec('DROP TRIGGER cfg_reject_admin');
    test_assert_same(200,$center->submit(1,$request)['status']);
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
    configMariaGroup('audit failure rolls back business state and exact explicit retry commits once');

    $reset();
    $session = [];
    $center = new ConfigurationCenter($db,$session);
    $request = $post($center->load(1),'Transactional participants');
    $db->exec('ALTER TABLE support_admin_events ENGINE=MyISAM');
    test_assert_same(503,$center->submit(1,$request)['status']);
    test_assert_same('Client A',$db->query('SELECT name FROM support_workspaces WHERE id=1')->fetchColumn());
    test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
    $db->exec('ALTER TABLE support_admin_events ENGINE=InnoDB');
    test_assert_same(200,$center->submit(1,$request)['status']);
    configMariaGroup('nontransactional participants fail before effects and recover explicitly');

    $reset();
    $first = $launch(['operation'=>'config-version-first-001','pause'=>true,'data'=>$data('First writer')]);
    $second = $launch(['operation'=>'config-version-second-01','data'=>$data('Second writer')]);
    $go($first);
    test_assert_same('authorized',configMariaLine($first['pipes'][1]));
    $go($second);
    $notFinished($second);
    $continue($first);
    test_assert_same(200,$result($first)['status']);
    test_assert_same(409,$result($second)['status']);
    test_assert_same('First writer',$db->query('SELECT name FROM support_workspaces WHERE id=1')->fetchColumn());
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
    configMariaGroup('same-version writers serialize and stale writer has no effect');

    $reset();
    $first = $launch(['operation'=>'config-duplicate-op-001','pause'=>true,'data'=>$data('Shared operation')]);
    $second = $launch(['operation'=>'config-duplicate-op-001','data'=>$data('Shared operation')]);
    $go($first);
    test_assert_same('authorized',configMariaLine($first['pipes'][1]));
    $go($second);
    $notFinished($second);
    $continue($first);
    $a = $result($first);
    $b = $result($second);
    test_assert_same(200,$a['status']);
    test_assert_same(200,$b['status']);
    test_assert_same($a['result'],$b['result']);
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
    configMariaGroup('concurrent identical operation IDs produce one mutation and audit');

    foreach (['membership','owner'] as $boundary) {
        $reset();
        $first = $launch(['operation'=>'config-locked-'.$boundary.'-001','pause'=>true,'data'=>$data('Authorized writer')]);
        $go($first);
        test_assert_same('authorized',configMariaLine($first['pipes'][1]));
        $other = new PDO($dsn.';dbname='.$database,$user,$password,$options);
        $other->exec('SET SESSION innodb_lock_wait_timeout=1');
        $blocked = false;
        try {
            $other->exec($boundary==='membership'
                ?'UPDATE support_members SET active=0 WHERE workspace_id=1 AND user_id=1'
                :'UPDATE support_workspaces SET customer_id=2 WHERE id=1');
        } catch (PDOException $error) {
            $blocked = ($error->errorInfo[1] ?? null) === 1205;
        }
        test_assert_same(true,$blocked,'Current assigned authority must remain locked until commit.');
        $continue($first);
        test_assert_same(200,$result($first)['status']);
        $other->exec($boundary==='membership'
            ?'UPDATE support_members SET active=0 WHERE workspace_id=1 AND user_id=1'
            :'UPDATE support_workspaces SET customer_id=2 WHERE id=1');
        configMariaDenied(fn()=>(new Settings($db))->assignedDetail(1),404);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
        configMariaGroup('in-transaction '.$boundary.' authority remains locked and is rechecked afterward');
    }

    $reset();
    $sessionA = $sessionB = [];
    $a = new ConfigurationCenter($db,$sessionA);
    $b = new ConfigurationCenter($db,$sessionB);
    $postA = $post($a->load(1),'Saved by first form');
    $postB = $post($b->load(1),'Retained stale form');
    test_assert_same(200,$a->submit(1,$postA)['status']);
    $stale = $b->submit(1,$postB);
    test_assert_same(409,$stale['status']);
    test_assert_same('Retained stale form',$stale['model']['values']['name']);
    $review = array_replace($postB,['intent'=>'review','reviewed'=>'1','review_version'=>'2']);
    $reviewed = $b->submit(1,$review);
    test_assert_same(200,$reviewed['status']);
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
    test_assert_same(200,$b->submit(1,$post($reviewed['model'],'Retained stale form'))['status']);
    test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
    configMariaGroup('native stale review rebinds kept edits without an implicit write');
    echo 'PASS '.$groups." assigned configuration MariaDB groups\n";
} finally {
    foreach ($children as $child) {
        if (is_resource($child['process'])) {
            $status = proc_get_status($child['process']);
            if ($status['running']) proc_terminate($child['process']);
            foreach ($child['pipes'] as $pipe) {
                if (is_resource($pipe)) fclose($pipe);
            }
            proc_close($child['process']);
        }
    }
    if (!preg_match('/\Asc_cfg_[a-f0-9]{16}\z/D',$database)) {
        throw new RuntimeException('Unsafe disposable configuration database name.');
    }
    $server->exec('DROP DATABASE '.$database);
}
