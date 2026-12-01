<?php
declare(strict_types=1);

use App\SupportDesk\{Actor, Desk, DeviceSessions, Schema, SupportError};

require dirname(__DIR__) . '/bootstrap.php';

final class SupportWriterFixture extends PDO
{
    public bool $pause = false;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->pause && (str_starts_with($query, 'UPDATE support_conversations') || str_starts_with($query, 'INSERT INTO support_devices') || str_starts_with($query, 'UPDATE support_devices'))) {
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
            'device-enroll' => $devices->enroll(1,1,'synthetic-device-password'),
            'device-auth' => $devices->authenticate($input['token'],1),
            'device-logout' => (static function () use ($devices): array {$devices->revokeForPlatformLogout(1);return ['revoked'=>true];})(),
            'start' => $desk->start('synthetic-site-0001', $input['operation'], str_repeat('a', 64), 'Synthetic ticket', 'First message'),
            'send' => $desk->send(1, $input['conversation'], Actor::agent(1), $input['operation'], $input['body']),
            'update' => $desk->update(1, $input['conversation'], Actor::agent(1), $input['version'], $input['status'], 1),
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
