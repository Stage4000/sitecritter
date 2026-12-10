<?php

declare(strict_types=1);

use App\Application;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn)
    || !str_starts_with($dsn, 'mysql:') || str_contains(strtolower($dsn), 'dbname=')) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n");
    exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');

function mailboxRaceApp(string $dsn, string $user, string $password, ?string $mailRoot = null): Application
{
    return new Application([
        'db' => ['dsn'=>$dsn, 'user'=>$user, 'pass'=>$password, 'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
        'paths' => ['mail' => $mailRoot],
        'dns' => ['runtime_mode'=>'simulated'],
        'mail' => ['host'=>'mail.fixture.example','ip'=>'192.0.2.14','dkim_public_key'=>'synthetic-public-placeholder'],
    ]);
}

if (in_array($argv[1] ?? '', ['--mailbox-seat-child', '--mailbox-provision-child', '--mailbox-status-child'], true)) {
    $input = json_decode((string)stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    test_assert_true(is_array($input) && preg_match('/\Asitecritter_mailbox_test_[0-9a-f]{12}\z/D', (string)($input['database'] ?? '')) === 1);
    $mailRoot = sys_get_temp_dir() . '/' . $input['database'];
    $child = mailboxRaceApp($dsn . ';dbname=' . $input['database'], $user, $password, $mailRoot);
    $pdo = $child->db()->pdo();
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=8');
    echo (int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n";
    flush();
    if ($argv[1] === '--mailbox-status-child') {
        // MariaDB 11.8 can enforce snapshot isolation before a locking read.
        if ($pdo->query("SHOW VARIABLES LIKE 'innodb_snapshot_isolation'")->fetchColumn() === 'innodb_snapshot_isolation') {
            $pdo->exec('SET SESSION innodb_snapshot_isolation=ON');
        }
        try {
            $child->email()->updateMailboxStatus(1, 12, (int)$input['mailbox'], 'active', 101);
            echo "ACTIVE\n";
        } catch (RuntimeException $error) {
            test_assert_same('This mailbox cannot be activated while its email service is on hold.', $error->getMessage());
            test_assert_same(false, $pdo->inTransaction());
            echo "HELD\n";
        }
        exit(0);
    }
    if ($argv[1] === '--mailbox-provision-child') {
        test_assert_true(is_dir($mailRoot) && !is_link($mailRoot));
        $child->email()->handleMailboxProvision(['payload' => ['mailbox_id' => $input['mailbox']]]);
        echo "DONE\n";
        exit(0);
    }
    try {
        $id = $child->email()->createMailbox((int)$input['customer'], (int)$input['service'], [
            'local_part'=>$input['local'], 'domain_id'=>$input['domain'], 'password'=>bin2hex(random_bytes(24)),
            'quota_mb'=>$input['customer'] === 1 ? 256 : 999_999,
        ], (int)$input['actor']);
        echo "CREATED {$id}\n";
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'This service has reached its purchased mailbox limit.') { throw $e; }
        test_assert_same(false, $pdo->inTransaction());
        echo "LIMIT\n";
    }
    exit(0);
}

/** @param array{customer:int,service:int,domain:int,actor:int,local:string}|array{mailbox:int} $scope
 * @return array{resource,resource,resource,int}
 */
function startMailboxSeatChild(string $database, array $scope, bool $provision = false, bool $statusChange = false): array
{
    $child = proc_open([PHP_BINARY, __FILE__, $statusChange ? '--mailbox-status-child' : ($provision ? '--mailbox-provision-child' : '--mailbox-seat-child')], [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    test_assert_true(is_resource($child), 'Could not start competing mailbox request.');
    fwrite($pipes[0], json_encode(['database'=>$database]+$scope, JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    stream_set_timeout($pipes[1], 12);
    stream_set_timeout($pipes[2], 12);
    $id = trim((string)fgets($pipes[1]));
    if (!ctype_digit($id) || (int)$id < 1) {
        proc_terminate($child);
        fclose($pipes[1]); fclose($pipes[2]); proc_close($child);
        throw new RuntimeException('Competing request did not identify its disposable connection.');
    }
    return [$child,$pipes[1],$pipes[2],(int)$id];
}

/** @param array{resource,resource,resource,int} $child */
function finishMailboxSeatChild(array $child): string
{
    [$process,$out,$err] = $child;
    $result = trim((string)stream_get_contents($out));
    $timedOut=stream_get_meta_data($out)['timed_out'];
    if ($timedOut) { proc_terminate($process); }
    $failure = trim((string)stream_get_contents($err));
    fclose($out); fclose($err);
    test_assert_true(!$timedOut, 'Competing mailbox request did not complete.');
    test_assert_same(0, proc_close($process), $failure);
    return $result;
}

$server=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='sitecritter_mailbox_test_'.bin2hex(random_bytes(6));
$server->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$children=[];
$gate=null;
$mailRoot = sys_get_temp_dir() . '/' . $database;
$createdMailRoot = false;
try {
    test_assert_true(mkdir($mailRoot, 0700));
    $createdMailRoot = true;
    $fixture=mailboxRaceApp($dsn.';dbname='.$database,$user,$password,$mailRoot);
    $pdo=$fixture->db()->pdo();
    foreach (['001_initial.sql','002_operational_details.sql','003_hosting_foundation.sql','008_email_services.sql',
        '009_service_operations_and_notifications.sql','011_backup_restore_support.sql','012_subscription_billing.sql',
        '013_service_hierarchy.sql','020_parent_cascade_hold.sql','057_product_billing_terms.sql','100_mailbox_hold_restore_provenance.sql'] as $file) {
        $schema=file_get_contents(dirname(__DIR__,2).'/migrations/'.$file);
        test_assert_true(is_string($schema));
        $pdo->exec($schema);
    }
    $pdo->exec(<<<'SQL'
        INSERT INTO customers(id,name,billing_email,created_at,updated_at)
        VALUES (1,'Alpha fixture','alpha@fixture.example',NOW(),NOW()),(2,'Beta fixture','beta@fixture.example',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at)
        VALUES (101,1,'Alpha actor','actor-alpha@fixture.example','unused',NOW(),NOW()),
               (201,2,'Beta actor','actor-beta@fixture.example','unused',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Shared fixture plan','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,email_accounts,created_at,updated_at)
        VALUES(1,1,'Shared fixture plan',0,5,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,parent_service_id,purchased_mailbox_slots,created_at,updated_at)
        VALUES(11,1,1,'Alpha web','website_hosting','active','active',NULL,NULL,NOW(),NOW()),
              (21,2,1,'Beta web','website_hosting','active','active',NULL,NULL,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,parent_service_id,purchased_mailbox_slots,created_at,updated_at)
        VALUES(12,1,1,'Alpha mail','email_service','active','active',11,1,NOW(),NOW()),(22,2,1,'Beta mail','email_service','active','active',21,1,NOW(),NOW());
        INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
        VALUES(1001,1,11,'alpha.example',1,'active',NOW(),NOW()),(2001,2,21,'beta.example',1,'active',NOW(),NOW());
    SQL);
    $gate=mailboxRaceApp($dsn.';dbname='.$database,$user,$password)->db()->pdo();
    $gate->beginTransaction();
    test_assert_same(12,(int)$gate->query('SELECT id FROM services WHERE id=12 FOR UPDATE')->fetchColumn());
    $scope=['customer'=>1,'service'=>12,'domain'=>1001,'actor'=>101];
    $children['first']=startMailboxSeatChild($database,$scope+['local'=>'competing-first']);
    $children['second']=startMailboxSeatChild($database,$scope+['local'=>'competing-second']);
    $pending=$pdo->prepare('SELECT COUNT(DISTINCT t.trx_mysql_thread_id) FROM information_schema.INNODB_LOCK_WAITS w
        JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id
        WHERE t.trx_mysql_thread_id IN (?,?)');
    $blocked=0;
    for ($i=0;$i<27;$i++) {
        $pending->execute([$children['first'][3],$children['second'][3]]);
        $blocked=(int)$pending->fetchColumn();
        $pending->closeCursor();
        if ($blocked===2) { break; }
        // Allow the shared InnoDB lock-information snapshot to refresh.
        usleep(150000);
    }
    test_assert_same(2,$blocked,'Both actual requests must wait for the same service before releasing it.');
    $children['other']=startMailboxSeatChild($database,['customer'=>2,'service'=>22,'domain'=>2001,'actor'=>201,'local'=>'independent']);
    $child=$children['other'];unset($children['other']);
    test_assert_true(str_starts_with(finishMailboxSeatChild($child),'CREATED '),'A different tenant on the same shared plan should not wait.');
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM mailboxes WHERE service_id=12')->fetchColumn());
    $gate->commit();

    $outcomes=[];
    foreach (array_keys($children) as $key) {
        $child=$children[$key]; unset($children[$key]); $outcomes[]=finishMailboxSeatChild($child);
    }
    sort($outcomes);
    test_assert_same(2,count($outcomes));
    test_assert_true(str_starts_with($outcomes[0],'CREATED '));
    test_assert_same('LIMIT',$outcomes[1]);
    $rows=$pdo->query('SELECT id,service_id,status,quota_mb FROM mailboxes ORDER BY service_id')->fetchAll(PDO::FETCH_NUM);
    test_assert_same([12,22],array_map('intval',array_column($rows,1)));
    test_assert_same(['queued','queued'],array_column($rows,2));
    test_assert_same([1024,1024],array_map('intval',array_column($rows,3)));
    $jobs=$pdo->query("SELECT payload_json FROM jobs WHERE type='email.mailbox_provision' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    $ids=array_map(static fn(string $payload): int=>(int)json_decode($payload,true,flags:JSON_THROW_ON_ERROR)['mailbox_id'],$jobs);
    sort($ids);
    $saved=array_map('intval',array_column($rows,0));sort($saved);
    test_assert_same($saved,$ids);
    test_assert_same(2,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='email.mailbox_created'")->fetchColumn());
    echo "[PASS] Competing requests share one purchased mailbox seat; submitted quota cannot change either purchased inbox limit\n";
    $pdo->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,parent_service_id,purchased_mailbox_slots,created_at,updated_at)
        VALUES(23,2,1,'Legacy mail','email_service','active','active',21,NULL,NOW(),NOW())");
    $legacyId = $fixture->email()->createMailbox(2,23,[
        'local_part'=>'legacy', 'domain_id'=>2001, 'password'=>bin2hex(random_bytes(24)), 'quota_mb'=>512,
    ],201);
    $legacy = $pdo->prepare('SELECT quota_mb FROM mailboxes WHERE id=? AND service_id=23');
    $legacy->execute([$legacyId]);
    test_assert_same(512,(int)$legacy->fetchColumn());
    test_assert_same(1024,(int)$pdo->query('SELECT quota_mb FROM mailboxes WHERE service_id=22')->fetchColumn());
    echo "[PASS] Legacy inbox creation retains its custom quota; existing purchased inbox remains unchanged\n";

    $mailboxId = (int)$rows[0][0];
    $payload = ['payload' => ['mailbox_id' => $mailboxId]];
    $getMailbox = static function (int $id) use ($pdo): array {
        $q = $pdo->prepare('SELECT * FROM mailboxes WHERE id=?');
        $q->execute([$id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        test_assert_true(is_array($row));
        return $row;
    };
    $completed = static fn (): array => [
        (int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='mailbox_provisioned'")->fetchColumn(),
        (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE event_type='email.mailbox_provisioned'")->fetchColumn(),
        (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='email.mailbox_provisioned'")->fetchColumn(),
    ];

    $gate->beginTransaction();
    test_assert_same(12, (int)$gate->query('SELECT id FROM services WHERE id=12 FOR UPDATE')->fetchColumn());
    $children['first'] = startMailboxSeatChild($database, ['mailbox' => $mailboxId], true);
    $children['second'] = startMailboxSeatChild($database, ['mailbox' => $mailboxId], true);
    $blocked = 0;
    for ($i = 0; $i < 27; $i++) {
        $pending->execute([$children['first'][3], $children['second'][3]]);
        $blocked = (int)$pending->fetchColumn();
        $pending->closeCursor();
        if ($blocked === 2) { break; }
        usleep(150000);
    }
    test_assert_same(2, $blocked, 'Both workers must attempt to provision the same queued mailbox concurrently.');
    $gate->commit();
    foreach (array_keys($children) as $key) {
        $child = $children[$key]; unset($children[$key]);
        test_assert_same('DONE', finishMailboxSeatChild($child));
    }
    test_assert_same([1, 1, 1], $completed());
    $row = $getMailbox($mailboxId);
    test_assert_same('active', $row['status']);
    test_assert_true(!empty($row['provisioned_at']));
    test_assert_true(is_dir($row['mailbox_path'] . '/Maildir/new'));
    echo "[PASS] Concurrent mailbox provisioning creates one ready event, notification, and audit\n";

    $fixture->email()->updateMailboxStatus(1, 12, $mailboxId, 'suspended', 101);
    $statusReceipt = static fn (): array => [
        (int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=12 AND event_type IN ('mailbox_suspended','mailbox_active')")->fetchColumn(),
        (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='email.mailbox_status_updated'")->fetchColumn(),
    ];
    $statusRow = $getMailbox($mailboxId);
    $statusMetadata = $statusRow['mailbox_path'].'/mailbox.json';
    $beforeMetadata = file_get_contents($statusMetadata);
    test_assert_same([1,1], $statusReceipt());
    $fixture->email()->updateMailboxStatus(1, 12, $mailboxId, 'suspended', 101);
    test_assert_same([1,1], $statusReceipt());

    $pdo->exec("CREATE TRIGGER reject_mailbox_status_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN IF NEW.action='email.mailbox_status_updated' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic status audit failure'; END IF; END");
    test_assert_throws(fn () => $fixture->email()->updateMailboxStatus(1,12,$mailboxId,'active',101), PDOException::class, 'synthetic status audit failure');
    $pdo->exec('DROP TRIGGER reject_mailbox_status_audit');
    test_assert_same($statusRow, $getMailbox($mailboxId));
    test_assert_same($beforeMetadata, file_get_contents($statusMetadata));
    test_assert_same([1,1], $statusReceipt());

    $gate->beginTransaction();
    $gate->exec("UPDATE services SET status='suspended' WHERE id=11");
    $children['status']=startMailboxSeatChild($database,['mailbox'=>$mailboxId], statusChange:true);
    $blocked=0;
    for ($i=0; $i<27; $i++) {
        $pending->execute([$children['status'][3],$children['status'][3]]);
        $blocked=(int)$pending->fetchColumn();
        $pending->closeCursor();
        if ($blocked===1) { break; }
        usleep(150000);
    }
    test_assert_same(1,$blocked,'An activation must wait for the exact parent authority change.');
    $gate->commit();
    $statusChild=$children['status']; unset($children['status']);
    test_assert_same('HELD',finishMailboxSeatChild($statusChild));
    test_assert_same($statusRow,$getMailbox($mailboxId));
    test_assert_same($beforeMetadata,file_get_contents($statusMetadata));
    test_assert_same([1,1],$statusReceipt());
    $pdo->exec("UPDATE services SET status='active' WHERE id=11; UPDATE domains SET service_id=21 WHERE id=1001");
    test_assert_throws(fn () => $fixture->email()->updateMailboxStatus(1,12,$mailboxId,'active',101), RuntimeException::class, 'Mailbox not found for this service.');
    $pdo->exec("UPDATE domains SET service_id=11 WHERE id=1001");
    test_assert_same([1,1],$statusReceipt());
    echo "[PASS] Mailbox status respects concurrent parent holds, exact domain ownership, and atomic audit\n";
    $fixture->email()->applyServiceHold(12, true);
    $paused = $getMailbox($mailboxId);
    test_assert_same(0, (int)$paused['restore_after_service_hold']);
    $metadataPath = $paused['mailbox_path'] . '/mailbox.json';
    $metadata = file_get_contents($metadataPath);
    $fixture->email()->handleMailboxProvision($payload);
    test_assert_same($paused, $getMailbox($mailboxId));
    test_assert_same($metadata, file_get_contents($metadataPath));
    $fixture->email()->applyServiceHold(12, false);
    test_assert_same('suspended', $getMailbox($mailboxId)['status']);
    $change = $pdo->prepare("UPDATE mailboxes SET status='failed', last_error='Storage review' WHERE id=?");
    $change->execute([$mailboxId]);
    $drifted = $getMailbox($mailboxId);
    $fixture->email()->handleMailboxProvision($payload);
    test_assert_same($drifted, $getMailbox($mailboxId));
    test_assert_same([1, 1, 1], $completed());
    echo "[PASS] Completed provisioning replay preserves customer pause, hold provenance and later storage failure\n";

    $fixture->email()->applyServiceHold(23, true);
    $legacyJob = ['payload' => ['mailbox_id' => $legacyId]];
    $pdo->exec("CREATE TRIGGER reject_provision_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN IF NEW.action='email.mailbox_provisioned' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'; END IF; END");
    test_assert_throws(fn () => $fixture->email()->handleMailboxProvision($legacyJob), PDOException::class, 'synthetic audit failure');
    $failed = $getMailbox($legacyId);
    test_assert_same('failed', $failed['status']);
    test_assert_same(null, $failed['provisioned_at']);
    test_assert_same([1, 1, 1], $completed());
    $pdo->exec('DROP TRIGGER reject_provision_audit');
    $fixture->email()->handleMailboxProvision($legacyJob);
    $held = $getMailbox($legacyId);
    test_assert_same('suspended', $held['status']);
    test_assert_same(1, (int)$held['restore_after_service_hold']);
    $fixture->email()->applyServiceHold(23, false);
    test_assert_same('active', $getMailbox($legacyId)['status']);
    test_assert_same([2, 2, 2], $completed());
    echo "[PASS] First provisioning rolls back on audit failure; retry respects the service hold and can release it\n";

    $otherMailbox = (int)$rows[1][0];
    $savedOther = $getMailbox($otherMailbox);
    $setIdentity = $pdo->prepare('UPDATE mailboxes SET email_address=? WHERE id=?');
    $setIdentity->execute(['unrelated@beta.example', $otherMailbox]);
    $otherJob = ['payload' => ['mailbox_id' => $otherMailbox]];
    test_assert_throws(fn () => $fixture->email()->handleMailboxProvision($otherJob), RuntimeException::class, 'valid saved address');
    $refused = $getMailbox($otherMailbox);
    test_assert_same('failed', $refused['status']);
    test_assert_same(null, $refused['mailbox_path']);
    test_assert_same(null, $refused['provisioned_at']);
    test_assert_same(false, is_dir($mailRoot . '/service-22'));
    test_assert_same([2, 2, 2], $completed());
    $setIdentity->execute([$savedOther['email_address'], $otherMailbox]);
    $fixture->email()->handleMailboxProvision($otherJob);
    test_assert_same('active', $getMailbox($otherMailbox)['status']);
    test_assert_same([3, 3, 3], $completed());
    echo "[PASS] Stored address must match the intended mailbox before local storage is created\n";
} finally {
    if ($gate instanceof PDO && $gate->inTransaction()) { $gate->rollBack(); }
    foreach ($children as [$process,$out,$err]) {
        proc_terminate($process);
        fclose($out); fclose($err); proc_close($process);
    }
    if ($createdMailRoot) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($mailRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            if ($file->isDir() && !$file->isLink()) { rmdir($file->getPathname()); }
            else { unlink($file->getPathname()); }
        }
        rmdir($mailRoot);
    }
    $server->exec("DROP DATABASE `$database`");
}
