<?php
declare(strict_types=1);

use App\SupportDesk\{Actor, Desk, DeviceSessions, Schema, SupportError, Settings, Recovery};

require dirname(__DIR__) . '/bootstrap.php';

final class SupportWriterFixture extends PDO
{
    public bool $pause = false;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->pause && (str_starts_with($query, 'UPDATE support_conversations') || str_starts_with($query, 'INSERT INTO support_devices') || str_starts_with($query, 'UPDATE support_devices') || str_starts_with($query, 'INSERT INTO support_admin_events') || str_starts_with($query, 'UPDATE support_requester_keys SET proof_hash'))) {
            $this->pause = false;
            fwrite(STDOUT, "authorized\n");
            if (fgets(STDIN) !== "continue\n") { throw new RuntimeException('Fixture continuation missing.'); }
        }
        return parent::prepare($query, $options);
    }
}

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    throw new RuntimeException('Support fixture requires explicit disposable database creation authority.');
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false];

if (($argv[1] ?? '') === '--worker') {
    $database = (string) getenv('SUPPORT_TEST_DATABASE');
    if (!preg_match('/\Asc_support_[a-f0-9]{16}\z/D', $database)) { exit(2); }
    $db = new SupportWriterFixture($dsn . ';dbname=' . $database, $user, $password, $options);
    $input = json_decode((string) fgets(STDIN), true, 16, JSON_THROW_ON_ERROR);
    $db->pause = $input['pause'] ?? false;
    fwrite(STDOUT, "ready\n");
    if (fgets(STDIN) !== "go\n") { exit(2); }
    $desk = new Desk($db);
    try {
        $devices = new DeviceSessions($db);
        $result = match ($input['action']) {
            'setup' => (new Settings($db))->change($input['user']??1,'synthetic-device-password',$input['operation'],$input['kind'],$input['workspace'],$input['version'],$input['data']),
            'recover' => (new Recovery($db))->recover('synthetic-site-0001','recovery-db-start01',$input['proof'],$input['operation'],$input['capability'],$input['replacement']),
            'device-enroll' => $devices->enroll(1,1,'synthetic-device-password'),
            'device-auth' => $devices->authenticate($input['token'],1),
            'device-logout' => (static function () use ($devices): array {$devices->revokeForPlatformLogout(1);return ['revoked'=>true];})(),
            'start' => $desk->start('synthetic-site-0001', $input['operation'], str_repeat('a', 64), 'Synthetic ticket', 'First message'),
            'send' => $desk->send(1, $input['conversation'], Actor::agent(1), $input['operation'], $input['body']),
            'update' => $desk->update(1, $input['conversation'], Actor::agent(1), $input['version'], $input['status'], 1),
            'batch-update' => $desk->updateBatch($input['workspace'],Actor::agent($input['user']),$input['tickets'],$input['status'],$input['assigned'],$input['keep_assignment']),
            'read' => (static function () use ($desk, $input): array {
                $desk->markRead(1, $input['conversation'], Actor::agent(1), $input['message']);
                return ['read' => true];
            })(),
        };
        echo json_encode(['status' => 200, 'result' => $result], JSON_THROW_ON_ERROR) . "\n";
    } catch (Throwable $error) {
        echo json_encode(['status' => $error instanceof SupportError ? $error->status : 503,
            'error_class' => $error::class], JSON_THROW_ON_ERROR) . "\n";
    }
    exit;
}

$server = new PDO($dsn, $user, $password, $options);
$database = 'sc_support_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$children = [];
try {
    $db = new PDO($dsn . ';dbname=' . $database, $user, $password, $options);
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration); test_assert_true(is_string($sql)); $db->exec($sql);
    }
    Schema::install($db); Schema::install($db);
    $db->exec("INSERT INTO customers (id,name,billing_email,created_at,updated_at)
        VALUES (1,'Synthetic A','a@example.invalid',NOW(),NOW()),(2,'Synthetic B','b@example.invalid',NOW(),NOW());
        INSERT INTO users (id,customer_id,name,email,password_hash,created_at,updated_at)
        VALUES (1,1,'Agent A','agent-a@example.invalid','fixture',NOW(),NOW()),
               (2,2,'Agent B','agent-b@example.invalid','fixture',NOW(),NOW()),
               (3,NULL,'In house','internal@example.invalid','fixture',NOW(),NOW());
        INSERT INTO support_workspaces VALUES (1,1,'Client A',1,0),(2,2,'Client B',1,0),(3,NULL,'In house',1,0);
        INSERT INTO support_members VALUES (1,1,'manager',1),(2,2,'agent',1),(3,3,'agent',1);
        INSERT INTO support_sites VALUES (1,1,'synthetic-site-0001','Fixture','https://fixture.example',1)");
    $desk = new Desk($db); $agent = Actor::agent(1); $visitor = Actor::visitor(str_repeat('a', 64));
    test_assert_same([1], array_map('intval', array_column($desk->workspaces($agent), 'id')));
    test_assert_same(['Agent A'], array_column($desk->agents(1, $agent), 'name'));
    test_assert_same([3], array_map('intval', array_column($desk->workspaces(Actor::agent(3)), 'id')));
    $start = static fn (string $operation): array => $desk->start('synthetic-site-0001', $operation,
        str_repeat('a', 64), 'Synthetic ticket', 'First message');
    $spawn = static function (array $input) use (&$children, $database): array {
        $env = getenv(); $env['SUPPORT_TEST_DATABASE'] = $database;
        $child = proc_open([PHP_BINARY, __FILE__, '--worker'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        test_assert_true(is_resource($child));
        foreach ($pipes as $pipe) { stream_set_timeout($pipe, 15); }
        fwrite($pipes[0], json_encode($input, JSON_THROW_ON_ERROR) . "\n");
        test_assert_same("ready\n", fgets($pipes[1]));
        $children[] = [$child, $pipes];
        return [$child, $pipes];
    };
    $finish = static function (array $worker): array {
        [$child, $pipes] = $worker;
        $line = fgets($pipes[1]); test_assert_true(is_string($line));
        $result = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        fclose($pipes[0]); fclose($pipes[1]); $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
        test_assert_same(0, proc_close($child), (string) $error);
        return $result;
    };
    $together = static function (array $left, array $right) use ($spawn, $finish): array {
        $a = $spawn($left); $b = $spawn($right);
        fwrite($a[1][0], "go\n"); fwrite($b[1][0], "go\n");
        return [$finish($a), $finish($b)];
    };

    $results = $together(['action' => 'start', 'operation' => 'concurrent-start-01'],
        ['action' => 'start', 'operation' => 'concurrent-start-01']);
    foreach ($results as $result) { test_assert_same(200, $result['status']); }
    $id = (int) $results[0]['result']['id'];
    test_assert_same($id, (int) $results[1]['result']['id']);
    test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM support_conversations')->fetchColumn());
    test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn());
    test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM support_events')->fetchColumn());
    echo "[PASS] Independent simultaneous start processes return one durable ticket, message and event\n";

    $results = $together(['action' => 'send', 'conversation' => $id, 'operation' => 'concurrent-send-001', 'body' => 'Agent message one'],
        ['action' => 'send', 'conversation' => $id, 'operation' => 'concurrent-send-002', 'body' => 'Agent message two']);
    foreach ($results as $result) { test_assert_same(200, $result['status']); }
    $history = $desk->history(1, $id, $agent);
    test_assert_same(3, count($history['messages']));
    test_assert_same(3, (int) $history['ticket']['version']);
    foreach (['concurrent-send-001' => 'Agent message one', 'concurrent-send-002' => 'Agent message two'] as $op => $body) {
        test_assert_same(true, $desk->send(1, $id, $agent, $op, $body)['duplicate']);
    }
    test_assert_same([], $desk->history(1, $id, $agent, $history['cursor'])['messages']);
    echo "[PASS] Concurrent message writers preserve ordered reconnect history and idempotent retry identity\n";

    $results = $together(['action' => 'update', 'conversation' => $id, 'version' => 3, 'status' => 'pending'],
        ['action' => 'update', 'conversation' => $id, 'version' => 3, 'status' => 'resolved']);
    $statuses = array_column($results, 'status'); sort($statuses); test_assert_same([200, 409], $statuses);
    test_assert_same(4, (int) $desk->history(1, $id, $agent)['ticket']['version']);
    echo "[PASS] Simultaneous status writers preserve one update and expose the other version conflict\n";

    $desk->send(1, $id, $agent, 'internal-note-0001', 'Synthetic internal note', true);
    test_assert_same(false, str_contains(json_encode($desk->history(1, $id, $visitor)), 'Synthetic internal note'));
    foreach ([[2, $id, Actor::agent(2), 404], [1, $id, Actor::agent(2), 403], [1, $id, Actor::agent(3), 403]] as [$workspace, $conversation, $actor, $status]) {
        try { $desk->history($workspace, $conversation, $actor); throw new LogicException('Expected tenant denial.'); }
        catch (SupportError $error) { test_assert_same($status, $error->status); }
    }
    $last = $desk->history(1, $id, $agent)['cursor'];
    $results = $together(['action' => 'read', 'conversation' => $id, 'message' => $last],
        ['action' => 'read', 'conversation' => $id, 'message' => 1]);
    foreach ($results as $result) { test_assert_same(200, $result['status']); }
    test_assert_same($last, (int) $db->query('SELECT message_id FROM support_reads')->fetchColumn());
    test_assert_same(0, (int) $desk->inbox(1, $agent)[0]['unread']);
    echo "[PASS] Tenant and in-house isolation, internal-note privacy and concurrent monotonic read cursors hold\n";

    $worker = $spawn(['action' => 'send', 'conversation' => $id, 'operation' => 'authorization-race-1', 'body' => 'Authorized before revoke', 'pause' => true]);
    fwrite($worker[1][0], "go\n"); test_assert_same("authorized\n", fgets($worker[1][1]));
    $db->exec('SET SESSION innodb_lock_wait_timeout=1');
    test_assert_throws(static fn () => $db->exec('UPDATE support_members SET active=0 WHERE workspace_id=1 AND user_id=1'), PDOException::class, 'Lock wait timeout');
    fwrite($worker[1][0], "continue\n"); test_assert_same(200, $finish($worker)['status']);
    $db->exec('UPDATE support_members SET active=0 WHERE workspace_id=1 AND user_id=1');
    $before = (int) $db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn();
    try { $desk->send(1, $id, $agent, 'after-revocation-01', 'Must not persist'); throw new LogicException('Expected revoked member denial.'); }
    catch (SupportError $error) { test_assert_same(403, $error->status); }
    test_assert_same($before, (int) $db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn());
    $db->exec('UPDATE support_members SET active=1 WHERE workspace_id=1 AND user_id=1');
    echo "[PASS] Revocation serializes with an authorized write and every later write observes revoked membership\n";

    $prior = $desk->history(1, $id, $agent);
    $db->exec("CREATE TRIGGER reject_support_event BEFORE INSERT ON support_events
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic support history fault'");
    test_assert_throws(static fn () => $desk->send(1, $id, $agent, 'atomic-event-fault-1', 'Not committed'), PDOException::class);
    $db->exec('DROP TRIGGER reject_support_event');
    test_assert_same($prior, $desk->history(1, $id, $agent));
    $desk->send(1, $id, $agent, 'atomic-event-fault-1', 'Not committed');
    test_assert_same(true, $desk->send(1, $id, $agent, 'atomic-event-fault-1', 'Not committed')['duplicate']);
    echo "[PASS] Event-storage failure rolls back message and version together; exact operation retry stores once\n";

    $prior = $desk->history(1, $id, $agent);
    $db->exec('ALTER TABLE support_events ENGINE=MyISAM');
    test_assert_throws(static fn () => $desk->send(1, $id, $agent, 'unsafe-engine-00001', 'Must not persist'), RuntimeException::class, 'requires InnoDB');
    test_assert_same($prior, $desk->history(1, $id, $agent));
    echo "[PASS] Nontransactional support participants refuse before message, version or event effects\n";
    $db->prepare('UPDATE users SET password_hash=? WHERE id=1')->execute([password_hash('synthetic-device-password',PASSWORD_DEFAULT)]);
    $devices=new DeviceSessions($db);
    try {$devices->enroll(1,1,'wrong-password');throw new LogicException('Expected password denial.');}
    catch(SupportError $error) {test_assert_same(422,$error->status);}
    test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_devices')->fetchColumn());
    $worker=$spawn(['action'=>'device-enroll','pause'=>true]);
    fwrite($worker[1][0],"go\n");test_assert_same("authorized\n",fgets($worker[1][1]));
    test_assert_throws(static fn()=>$devices->revokeForPlatformLogout(1),PDOException::class,'Lock wait timeout');
    test_assert_throws(static fn()=>$db->exec('UPDATE support_members SET active=0 WHERE user_id=1 AND workspace_id=1'),PDOException::class,'Lock wait timeout');
    fwrite($worker[1][0],"continue\n");$issued=$finish($worker);test_assert_same(200,$issued['status']);
    $devices->revokeForPlatformLogout(1);
    try {$devices->authenticate($issued['result'],1);throw new LogicException('Expected revoked device.');}
    catch(SupportError $error) {test_assert_same(401,$error->status);}
    echo "[PASS] Fresh enrollment holds user and membership locks; acknowledged logout revokes an overlapping enrollment\n";

    $token=$devices->enroll(1,1,'synthetic-device-password');
    $worker=$spawn(['action'=>'device-auth','token'=>$token,'pause'=>true]);
    fwrite($worker[1][0],"go\n");test_assert_same("authorized\n",fgets($worker[1][1]));
    test_assert_throws(static fn()=>$devices->revokeForPlatformLogout(1),PDOException::class,'Lock wait timeout');
    fwrite($worker[1][0],"continue\n");test_assert_same(200,$finish($worker)['status']);
    $devices->revokeForPlatformLogout(1);
    try {$devices->authenticate($token,1);throw new LogicException('Expected revoked device.');}
    catch(SupportError $error) {test_assert_same(401,$error->status);}
    echo "[PASS] Device authentication serializes with revocation and cannot refresh a revoked token afterwards\n";

    $token=$devices->enroll(1,1,'synthetic-device-password');
    $worker=$spawn(['action'=>'device-logout','pause'=>true]);
    fwrite($worker[1][0],"go\n");test_assert_same("authorized\n",fgets($worker[1][1]));
    test_assert_throws(static fn()=>$devices->enroll(1,1,'synthetic-device-password'),PDOException::class,'Lock wait timeout');
    fwrite($worker[1][0],"continue\n");test_assert_same(200,$finish($worker)['status']);
    try {$devices->authenticate($token,1);throw new LogicException('Expected revoked device.');}
    catch(SupportError $error) {test_assert_same(401,$error->status);}
    echo "[PASS] An in-progress logout prevents another enrollment from passing its user revocation lock\n";

    $token=$devices->enroll(1,1,'synthetic-device-password');$selector=explode('.',$token)[0];
    $db->exec("CREATE TRIGGER reject_device_revoke BEFORE UPDATE ON support_devices
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic device fault'");
    test_assert_throws(static fn()=>$devices->revokeOwned(1,$selector,'synthetic-device-password'),PDOException::class);
    $db->exec('DROP TRIGGER reject_device_revoke');test_assert_same(1,$devices->authenticate($token,1));
    $db->exec('ALTER TABLE support_devices ENGINE=MyISAM');
    test_assert_throws(static fn()=>$devices->revokeForPlatformLogout(1),RuntimeException::class,'requires InnoDB');
    $db->exec('ALTER TABLE support_devices ENGINE=InnoDB');test_assert_same(1,$devices->authenticate($token,1));
    echo "[PASS] Failed device storage and nontransactional devices refuse without acknowledging revocation\n";
    $db->exec('ALTER TABLE support_events ENGINE=InnoDB');
    $db->exec("INSERT INTO roles(name) VALUES('admin'),('customer');
        INSERT INTO user_roles(user_id,role_id,created_at) SELECT u.id,r.id,NOW() FROM users u JOIN roles r ON r.name=IF(u.id=3,'admin','customer')");
    $db->exec("INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) SELECT 4,1,'Other manager','manager4@example.invalid',password_hash,NOW(),NOW() FROM users WHERE id=1;
        INSERT INTO user_roles(user_id,role_id,created_at) SELECT 4,id,NOW() FROM roles WHERE name='customer'");
    $settings=new Settings($db);
    $input=['action'=>'setup','operation'=>'parallel-create-0001','kind'=>'create-workspace','workspace'=>0,'version'=>0,'data'=>['name'=>'Synthetic new workspace']];
    $created=$together($input,$input);foreach($created as $r){test_assert_same(200,$r['status']);}
    test_assert_same($created[0]['result'],$created[1]['result']);
    test_assert_same(4,(int)$db->query('SELECT COUNT(*) FROM support_workspaces')->fetchColumn());
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
    $db->exec('UPDATE users SET password_hash=(SELECT p.password_hash FROM (SELECT password_hash FROM users WHERE id=1) p) WHERE id=3');
    $inhouse=$settings->change(3,'synthetic-device-password','native-inhouse-0001','create-workspace',0,0,['name'=>'Synthetic in-house setup']);
    $row=$db->query('SELECT customer_id,enabled FROM support_workspaces WHERE id='.$inhouse['workspace_id'])->fetch(PDO::FETCH_ASSOC);
    test_assert_same(null,$row['customer_id']);test_assert_same(0,(int)$row['enabled']);
    echo "[PASS] Concurrent password-confirmed setup creates one disabled workspace, manager and audit receipt\n";

    $left=['action'=>'setup','operation'=>'parallel-config-001','kind'=>'workspace','workspace'=>1,'version'=>1,'data'=>['name'=>'First writer','enabled'=>true,'recovery_days'=>0]];
    $right=$left;$right['operation']='parallel-config-002';$right['data']['name']='Other writer';
    $changed=$together($left,$right);$statuses=array_column($changed,'status');sort($statuses);test_assert_same([200,409],$statuses);
    $settings->change(1,'synthetic-device-password','grant-second-mgr01','member',1,2,['user'=>4,'role'=>'manager','active'=>true]);
    $left=['action'=>'setup','user'=>1,'operation'=>'parallel-demote-001','kind'=>'member','workspace'=>1,'version'=>3,'data'=>['user'=>1,'role'=>'agent','active'=>false]];
    $right=$left;$right['user']=4;$right['operation']='parallel-demote-004';$right['data']['user']=4;
    $changed=$together($left,$right);$statuses=array_column($changed,'status');sort($statuses);test_assert_same([200,409],$statuses);
    $remaining=(int)$db->query("SELECT user_id FROM support_members WHERE workspace_id=1 AND role='manager' AND active=1")->fetchColumn();
    test_assert_true(in_array($remaining,[1,4],true));
    try{$settings->change($remaining,'synthetic-device-password','last-manager-refuse','member',1,4,['user'=>$remaining,'role'=>'agent','active'=>false]);throw new LogicException('Last manager removed.');}
    catch(SupportError $error){test_assert_same(409,$error->status);}
    $settings->change($remaining,'synthetic-device-password','restore-manager-one','member',1,4,['user'=>1,'role'=>'manager','active'=>true]);
    echo "[PASS] Independent configuration versions and manager changes preserve one valid manager under contention\n";

    $before=$settings->detail(1,1);$v=$before['workspace']['version'];$data=['name'=>'Confirmed recovery workspace','enabled'=>true,'recovery_days'=>7];
    $db->exec("CREATE TRIGGER setup_audit_fault BEFORE INSERT ON support_admin_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic setup audit fault'");
    $apply=static fn()=>$settings->change(1,'synthetic-device-password','atomic-setup-event01','workspace',1,$v,$data);
    test_assert_throws($apply,PDOException::class);test_assert_same($before,$settings->detail(1,1));
    $db->exec('DROP TRIGGER setup_audit_fault');$apply();test_assert_same($v+1,$settings->detail(1,1)['workspace']['version']);
    $db->exec('ALTER TABLE support_admin_events ENGINE=MyISAM');
    test_assert_throws(static fn()=>$settings->change(1,'synthetic-device-password','unsafe-setup-event01','workspace',1,$v+1,$data),RuntimeException::class,'requires InnoDB');
    $db->exec('ALTER TABLE support_admin_events ENGINE=InnoDB');
    echo "[PASS] Setup audit faults roll back mutations and receipts; nontransactional configuration participants refuse\n";

    $proof=str_repeat('b',64);$ticket=$desk->start('synthetic-site-0001','recovery-db-start01',str_repeat('a',64),'Recovery fixture','Public only',hash('sha256',$proof));
    $db->prepare('UPDATE support_conversations SET requester_expires=0 WHERE id=?')->execute([$ticket['id']]);
    $input=['action'=>'recover','operation'=>'concurrent-recover01','proof'=>$proof,'capability'=>str_repeat('c',64),'replacement'=>str_repeat('d',64)];
    $recovered=$together($input,$input);foreach($recovered as$r){test_assert_same(200,$r['status']);}test_assert_same($recovered[0]['result'],$recovered[1]['result']);
    test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_recovery_operations')->fetchColumn());
    test_assert_same(1,(int)$db->query("SELECT COUNT(*) FROM support_events WHERE kind='requester-recovered'")->fetchColumn());
    $recovery=new Recovery($db);
    try{$desk->history(1,$ticket['id'],Actor::visitor(str_repeat('a',64)));throw new LogicException('Old capability remained.');}catch(SupportError $error){test_assert_same(404,$error->status);}
    test_assert_same('Public only',$desk->history(1,$ticket['id'],Actor::visitor(str_repeat('c',64)))['messages'][0]['body']);
    echo "[PASS] Simultaneous recovery retries rotate both credentials once and cannot extend the recorded expiry\n";

    $db->exec("CREATE TRIGGER recovery_audit_fault BEFORE INSERT ON support_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic recovery audit fault'");
    $rotate=static fn()=>$recovery->recover('synthetic-site-0001','recovery-db-start01',str_repeat('d',64),'recovery-audit-op01',str_repeat('e',64),str_repeat('f',64));
    test_assert_throws($rotate,PDOException::class);test_assert_same('Public only',$desk->history(1,$ticket['id'],Actor::visitor(str_repeat('c',64)))['messages'][0]['body']);
    $db->exec('DROP TRIGGER recovery_audit_fault');$rotate();
    $db->exec('ALTER TABLE support_requester_keys ENGINE=MyISAM');
    test_assert_throws(static fn()=>$recovery->recover('synthetic-site-0001','recovery-db-start01',str_repeat('f',64),'unsafe-recovery-op01',str_repeat('a',64),str_repeat('b',64)),RuntimeException::class,'requires InnoDB');
    $db->exec('ALTER TABLE support_requester_keys ENGINE=InnoDB');
    echo "[PASS] Recovery event faults and unsafe key storage never acknowledge partial key rotation\n";

    // Exercise the actor-scoped derived-count filter on real MariaDB as well as SQLite.
    $db->exec("UPDATE support_members SET active=1 WHERE workspace_id=1 AND user_id IN(1,4)");
    $readingIds=[];
    for($i=0;$i<121;$i++){
        $row=$desk->start('synthetic-site-0001','reading-mariadb-'.sprintf('%05d',$i),bin2hex(random_bytes(32)),'Reading MariaDB '.$i,'Synthetic unread message');
        $readingIds[]=(int)$row['id'];
        $db->prepare("UPDATE support_conversations SET assigned_user_id=1,status='pending' WHERE id=?")->execute([$row['id']]);
    }
    foreach(array_slice($readingIds,-21) as$rid){$desk->markRead(1,$rid,Actor::agent(1),(int)$desk->history(1,$rid,Actor::agent(1))['cursor']);}
    $unread=$desk->inbox(1,Actor::agent(1),PHP_INT_MAX,'pending','Reading MariaDB','mine','unread');
    test_assert_same(100,count($unread));test_assert_same(array_reverse(array_slice($readingIds,0,100)),array_map('intval',array_column($unread,'id')));
    test_assert_same([], $desk->inbox(1,Actor::agent(1),(int)$unread[99]['id'],'pending','Reading MariaDB','mine','unread'));
    $exactPage=$desk->inboxPage(1,Actor::agent(1),PHP_INT_MAX,'pending','Reading MariaDB','mine','unread','activity');
    test_assert_same(100,count($exactPage['tickets']));test_assert_same(null,$exactPage['next']);
    $read=$desk->inbox(1,Actor::agent(1),PHP_INT_MAX,'pending','Reading MariaDB','mine','read');
    test_assert_same(array_reverse(array_slice($readingIds,-21)),array_map('intval',array_column($read,'id')));
    test_assert_same(100,count($desk->inbox(1,Actor::agent(4),PHP_INT_MAX,'pending','Reading MariaDB','','unread')));
    test_assert_same([], $desk->inbox(1,Actor::agent(4),PHP_INT_MAX,'pending','Reading MariaDB','','read'));
    $db->exec('UPDATE support_members SET active=0 WHERE workspace_id=1 AND user_id=4');
    try{$desk->inbox(1,Actor::agent(4),PHP_INT_MAX,'','Reading MariaDB','','unread');throw new LogicException('Revoked reader remained authorized.');}
    catch(SupportError $error){test_assert_same(403,$error->status);}
    echo "[PASS] Per-agent read/unread filters combine before MariaDB pagination without inheriting other agents acknowledgements\n";

    $db->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(51,'Batch synthetic tenant','batch@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(51,51,'Batch owner','batch-owner@example.invalid','fixture',NOW(),NOW()),(52,51,'Batch agent','batch-agent@example.invalid','fixture',NOW(),NOW());
        INSERT INTO support_workspaces VALUES(51,51,'Batch native workspace',1,0);
        INSERT INTO support_members VALUES(51,51,'manager',1),(51,52,'agent',1);
        INSERT INTO support_sites VALUES(51,51,'native-batch-site','Batch','https://batch.example.invalid',1)");
    $batchIds=[];for($index=1;$index<=20;$index++)$batchIds[]=(int)$desk->start('native-batch-site','native-batch-'.str_pad((string)$index,8,'0',STR_PAD_LEFT),str_repeat('d',64),'Batch '.$index,'Synthetic batch visitor message')['id'];
    $batchSnapshot=static function()use($db):array {
        $state=[];foreach(['support_conversations','support_messages','support_events','support_assignment_events','support_reads'] as $table)$state[$table]=$db->query('SELECT * FROM '.$table.' WHERE workspace_id=51 ORDER BY 1,2')->fetchAll(PDO::FETCH_ASSOC);return $state;
    };
    $batchTickets=array_map(static fn(int $id):array=>['id'=>$id,'version'=>1],$batchIds);$batchBefore=$batchSnapshot();
    $batch=$desk->updateBatch(51,Actor::agent(51),$batchTickets,'pending',52,false);
    test_assert_same(20,$batch['updated']);test_assert_same(0,$batch['unchanged']);
    test_assert_same($batchBefore['support_messages'],$batchSnapshot()['support_messages']);test_assert_same($batchBefore['support_reads'],$batchSnapshot()['support_reads']);
    test_assert_same(count($batchBefore['support_assignment_events'])+20,count($batchSnapshot()['support_assignment_events']));
    $recentAssignments=$desk->assignmentActivity(51,Actor::agent(52));
    test_assert_count(6,$recentAssignments['items']);test_assert_same(true,$recentAssignments['has_more']);
    test_assert_same([], $desk->assignmentActivity(51,Actor::agent(51))['items']);
    echo "[PASS] MariaDB reviewed 20-ticket batch updates exact status assignment and events without messages or read acknowledgements\n";
    $batchInput=['action'=>'batch-update','workspace'=>51,'user'=>51,'tickets'=>array_map(static fn(int $id):array=>['id'=>$id,'version'=>2],$batchIds),'status'=>'resolved','assigned'=>null,'keep_assignment'=>true];
    $contenders=$together($batchInput,$batchInput);$outcomes=array_column($contenders,'status');sort($outcomes);test_assert_same([200,409],$outcomes);
    foreach($batchSnapshot()['support_conversations'] as $row){test_assert_same('resolved',$row['status']);test_assert_same(3,(int)$row['version']);test_assert_same(52,(int)$row['assigned_user_id']);}
    test_assert_same(count($batchBefore['support_events'])+40,count($batchSnapshot()['support_events']));
    test_assert_same(20,count($batchSnapshot()['support_assignment_events']));
    echo "[PASS] Two native MariaDB batch writers produce one complete winner and one stale refusal without partial tickets\n";
    $batchBefore=$batchSnapshot();$batchInput['tickets']=array_map(static fn(int $id):array=>['id'=>$id,'version'=>3],$batchIds);
    $noop=$desk->updateBatch(51,Actor::agent(51),$batchInput['tickets'],'resolved',null,true);test_assert_same(0,$noop['updated']);test_assert_same(20,$noop['unchanged']);test_assert_same($batchBefore,$batchSnapshot());
    $lastBatchId=$batchIds[19];
    $db->exec("CREATE TRIGGER native_batch_event_failure BEFORE INSERT ON support_events FOR EACH ROW BEGIN IF NEW.workspace_id=51 AND NEW.conversation_id=$lastBatchId THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic batch rollback'; END IF; END");
    try{test_assert_throws(fn()=>$desk->updateBatch(51,Actor::agent(51),$batchInput['tickets'],'open',null,true),PDOException::class);}
    finally{$db->exec('DROP TRIGGER native_batch_event_failure');}
    test_assert_same($batchBefore,$batchSnapshot());test_assert_same(false,$db->inTransaction());
    $db->exec("CREATE TRIGGER native_assignment_event_failure BEFORE INSERT ON support_assignment_events FOR EACH ROW BEGIN IF NEW.workspace_id=51 AND NEW.conversation_id=$lastBatchId THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic assignment rollback'; END IF; END");
    try{test_assert_throws(fn()=>$desk->updateBatch(51,Actor::agent(51),$batchInput['tickets'],'resolved',null,false),PDOException::class);}
    finally{$db->exec('DROP TRIGGER native_assignment_event_failure');}
    test_assert_same($batchBefore,$batchSnapshot());test_assert_same(false,$db->inTransaction());
    $db->exec('UPDATE support_members SET active=0 WHERE workspace_id=51 AND user_id=51');
    try{$desk->updateBatch(51,Actor::agent(51),$batchInput['tickets'],'open',null,true);throw new LogicException('Revoked batch writer remained authorized.');}
    catch(SupportError $error){test_assert_same(403,$error->status);}
    test_assert_same($batchBefore,$batchSnapshot());
    echo "[PASS] MariaDB no-op batches late event failure and revoked membership preserve all selected tickets atomically\n";

    $pendingVisitor=Actor::visitor(str_repeat('d',64));
    $pendingAgent=Actor::agent(52);
    $pendingId=(int)$desk->start('native-batch-site','native-pending-visitor-01',str_repeat('d',64),
        'Pending visitor update','First message')['id'];
    $desk->update(51,$pendingId,$pendingAgent,1,'pending',52);
    $beforeReply=$desk->history(51,$pendingId,$pendingAgent);
    $db->exec("CREATE TRIGGER native_pending_reply_fault BEFORE INSERT ON support_events FOR EACH ROW
        BEGIN IF NEW.workspace_id=51 AND NEW.conversation_id=$pendingId THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic pending reply rollback'; END IF; END");
    $reply=fn () => $desk->send(51,$pendingId,$pendingVisitor,'native-pending-followup-01','A saved follow-up');
    try { test_assert_throws($reply,PDOException::class); }
    finally { $db->exec('DROP TRIGGER native_pending_reply_fault'); }
    test_assert_same($beforeReply,$desk->history(51,$pendingId,$pendingAgent));
    test_assert_same(false,$reply()['duplicate']);
    $visible=$desk->inbox(51,$pendingAgent,PHP_INT_MAX,'open','#'.$pendingId,'mine');
    test_assert_count(1,$visible);
    test_assert_same(52,(int)$visible[0]['assigned_user_id']);
    test_assert_same(3,(int)$visible[0]['version']);
    $desk->update(51,$pendingId,$pendingAgent,3,'pending',52);
    $afterPending=$desk->history(51,$pendingId,$pendingAgent);
    test_assert_same(true,$reply()['duplicate']);
    test_assert_same($afterPending,$desk->history(51,$pendingId,$pendingAgent));
    echo "[PASS] A new pending visitor reply atomically reopens its exact ticket; rollback and delayed replay preserve state\n";
} finally {
    foreach ($children as [$child, $pipes]) {
        if (is_resource($child)) {
            $state = proc_get_status($child);
            if ($state['running']) { proc_terminate($child); }
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            proc_close($child);
        }
    }
    if (isset($db) && $db->inTransaction()) { $db->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
