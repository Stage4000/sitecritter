<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SyntheticMail.php';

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
        $result = match ($e->getMessage()) {
            'This service has reached its purchased mailbox limit.' => 'LIMIT',
            'We couldn’t verify your purchased inbox count. No mailbox was added. Contact support to review your subscription.' => 'REVIEW',
            'Mailbox setup is paused while its email or hosting service is unavailable.' => 'HELD',
            default => throw $e,
        };
        test_assert_same(false, $pdo->inTransaction());
        echo $result . "\n";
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
        '013_service_hierarchy.sql','015_notification_deliveries.sql','020_parent_cascade_hold.sql','057_product_billing_terms.sql','100_mailbox_hold_restore_provenance.sql'] as $file) {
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
    $pdo->exec("INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
        VALUES(1002,1,11,'second-alpha.example',1,'active',NOW(),NOW())");
    $mailInput = ['local_part'=>'ambiguous-inbox','password'=>bin2hex(random_bytes(24)),'quota_mb'=>512];
    $forwardInput = ['source_local_part'=>'explicit-forwarder','destination_address'=>'target@alpha.example'];
    test_assert_throws(fn () => $fixture->email()->createMailbox(1,12,$mailInput,101),RuntimeException::class,'More than one domain');
    test_assert_throws(fn () => $fixture->email()->createForwarder(1,12,$forwardInput,101),RuntimeException::class,'More than one domain');
    test_assert_throws(fn () => $fixture->email()->createMailbox(1,12,$mailInput+['domain_id'=>'1002-invalid'],101),
        RuntimeException::class,'Choose a valid website domain');
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM mailboxes')->fetchColumn());
    test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE type='email.mailbox_provision'")->fetchColumn());
    $pdo->exec("INSERT INTO mailboxes(service_id,domain_id,local_part,email_address,password_hash,quota_mb,
        status,mailbox_path,provisioned_at,created_at,updated_at)
        VALUES(12,1001,'target','target@alpha.example','synthetic',512,'active','/disposable-mail-target',NOW(),NOW(),NOW())");
    $selectedForwarder = $fixture->email()->createForwarder(1,12,$forwardInput+['domain_id'=>'1002'],101);
    $readForwarder = $pdo->prepare('SELECT source_address FROM mail_forwarders WHERE id=?');
    $readForwarder->execute([$selectedForwarder]);
    test_assert_same('explicit-forwarder@second-alpha.example',$readForwarder->fetchColumn());
    $pdo->exec("DELETE FROM mailboxes WHERE email_address='target@alpha.example'; UPDATE domains SET is_primary=0 WHERE id=1002");
    echo "[PASS] Ambiguous defaults fail without side effects; an explicitly selected domain still works\n";
    $admissionCounts = static fn (): array => $pdo->query("SELECT
        (SELECT COUNT(*) FROM mailboxes) AS mailboxes,
        (SELECT COUNT(*) FROM dns_records) AS dns_records,
        (SELECT COUNT(*) FROM jobs) AS jobs,
        (SELECT COUNT(*) FROM service_events) AS service_events,
        (SELECT COUNT(*) FROM audit_logs) AS audit_logs,
        (SELECT COUNT(*) FROM notifications) AS notifications")->fetch(PDO::FETCH_NUM);
    $beforeHolds = $admissionCounts();
    // An active subscription for one purchased seat must not inherit five
    // catalog seats or accept the custom quota used by legacy mailboxes.
    $pdo->exec("UPDATE services SET purchased_mailbox_slots=NULL WHERE id=12;
        UPDATE plans SET billing_model='email_per_inbox_month', billing_unit_amount=9.99 WHERE id=1");
    test_assert_throws(fn () => $fixture->email()->createMailbox(1, 12, $mailInput+['domain_id'=>1001], 101),
        RuntimeException::class, 'No mailbox was added');
    test_assert_same($beforeHolds, $admissionCounts());
    $pdo->exec('UPDATE plans SET billing_model=NULL, billing_unit_amount=NULL WHERE id=1');
    $pdo->beginTransaction();
    try {
        test_assert_same(false, App\Services\MailboxSeatReservation::requireAvailable($pdo, 1, 12));
    } finally { $pdo->rollBack(); }
    $pdo->exec('UPDATE services SET purchased_mailbox_slots=1 WHERE id=12');
    $pdo->exec("INSERT INTO subscriptions(customer_id, service_id, status, current_amount, currency,
        billing_model, billing_unit_amount, billing_quantity, created_at, updated_at)
        VALUES(1, 12, 'active', 4.17, 'USD', 'email_per_inbox_month', 4.17, 1, NOW(), NOW())");
    foreach ([
        'UPDATE services SET purchased_mailbox_slots=NULL WHERE id=12',
        'UPDATE services SET purchased_mailbox_slots=3 WHERE id=12',
        'UPDATE subscriptions SET billing_quantity=2, current_amount=8.34 WHERE service_id=12',
        'UPDATE subscriptions SET customer_id=2 WHERE service_id=12',
        'UPDATE subscriptions SET billing_quantity=NULL WHERE service_id=12',
        'UPDATE subscriptions SET current_amount=4.18 WHERE service_id=12',
    ] as $change) {
        $pdo->exec($change);
        test_assert_throws(fn () => $fixture->email()->createMailbox(1, 12,
            array_replace($mailInput, ['local_part'=>'unconfirmed', 'domain_id'=>1001, 'quota_mb'=>4096]), 101),
            RuntimeException::class, 'No mailbox was added');
        test_assert_same(false, $pdo->inTransaction());
        test_assert_same($beforeHolds, $admissionCounts());
        $pdo->exec('UPDATE services SET purchased_mailbox_slots=1 WHERE id=12;
            UPDATE subscriptions SET customer_id=1, billing_quantity=1, current_amount=4.17 WHERE service_id=12');
    }
    echo "[PASS] Conflicting per-inbox terms leave mailbox, DNS, queue, service, audit and notification counts unchanged\n";
    foreach ([11, 12] as $heldService) {
        foreach (["parent_hold_service_id=11", "suspension_reason='Confirmed test hold'"] as $hold) {
            $pdo->exec("UPDATE services SET $hold WHERE id=$heldService");
            try {
                test_assert_throws(fn () => $fixture->email()->createMailbox(1, 12,
                    array_replace($mailInput,['local_part'=>'blocked-on-hold','domain_id'=>1001]),101),
                    RuntimeException::class,'Mailbox setup is paused');
                test_assert_same(false, $pdo->inTransaction());
                test_assert_same($beforeHolds, $admissionCounts());
            } finally {
                $pdo->exec("UPDATE services SET parent_hold_service_id=NULL,suspension_reason=NULL WHERE id=$heldService");
            }
        }
    }
    echo "[PASS] Recorded holds on the exact inbox service or its parent block all creation side effects\n";
    $gate=mailboxRaceApp($dsn.';dbname='.$database,$user,$password)->db()->pdo();
    $gate->beginTransaction();
    $gate->exec("UPDATE services SET suspension_reason='Concurrent test hold' WHERE id=11");
    $children['held-create']=startMailboxSeatChild($database,
        ['customer'=>1,'service'=>12,'domain'=>1001,'actor'=>101,'local'=>'concurrent-hold']);
    $waiter = $pdo->prepare('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w
        JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id
        WHERE t.trx_mysql_thread_id=?');
    $waitForLock = static function(int $connection, string $message) use ($waiter): void {
        for ($i=0;$i<27;$i++) {
            $waiter->execute([$connection]);
            $waiting = (int) $waiter->fetchColumn() > 0;
            $waiter->closeCursor();
            if ($waiting) { return; }
            usleep(150000);
        }
        throw new RuntimeException($message);
    };
    $waitForLock($children['held-create'][3], 'Setup must wait for the current hosting authority.');
    $gate->commit();
    $child=$children['held-create']; unset($children['held-create']);
    test_assert_same('HELD',finishMailboxSeatChild($child));
    test_assert_same($beforeHolds,$admissionCounts());
    $pdo->exec('UPDATE services SET suspension_reason=NULL WHERE id=11');
    echo "[PASS] Concurrent hosting hold is rechecked after waiting and no setup work is saved\n";
    $gate->beginTransaction();
    $gate->exec("UPDATE subscriptions SET billing_quantity=2, current_amount=8.34 WHERE service_id=12");
    $children['terms'] = startMailboxSeatChild($database,
        ['customer'=>1,'service'=>12,'domain'=>1001,'actor'=>101,'local'=>'pending-terms']);
    $waitForLock($children['terms'][3], 'Setup must wait for the current subscription.');
    $gate->commit();
    $child = $children['terms']; unset($children['terms']);
    test_assert_same('REVIEW', finishMailboxSeatChild($child));
    test_assert_same($beforeHolds, $admissionCounts());
    $pdo->exec('UPDATE subscriptions SET billing_quantity=1, current_amount=4.17 WHERE service_id=12');
    echo "[PASS] A concurrent subscription change blocks creation before reserving a mailbox\n";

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

    foreach (["status='suspended'", "suspension_reason='PRIVATE_SYNTHETIC_HOLD'"] as $hold) {
        $gate->beginTransaction();
        $gate->exec("UPDATE services SET $hold WHERE id=11");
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
        $pdo->exec("UPDATE services SET status='active',suspension_reason=NULL WHERE id=11");
    }
    $pdo->exec("UPDATE services SET suspension_reason='PRIVATE_CHILD_HOLD' WHERE id=12");
    test_assert_throws(fn () => $fixture->email()->updateMailboxStatus(1,12,$mailboxId,'active',101), RuntimeException::class, 'on hold');
    test_assert_same($statusRow,$getMailbox($mailboxId));
    test_assert_same($beforeMetadata,file_get_contents($statusMetadata));
    test_assert_same([1,1],$statusReceipt());
    $pdo->exec("UPDATE services SET suspension_reason=NULL WHERE id=12");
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
    $readyAudit = $pdo->query("SELECT context_json FROM audit_logs WHERE action='email.mailbox_provisioned' AND entity_id=".$mailboxId)->fetchColumn();
    test_assert_true(is_string($readyAudit));
    test_assert_true(!str_contains($readyAudit,'mailbox_path') && !str_contains($readyAudit,$mailRoot));
    $failure = $pdo->query("SELECT message FROM service_events WHERE service_id=23 AND event_type='mailbox_failed' ORDER BY id DESC LIMIT 1")->fetchColumn();
    test_assert_same('Mailbox setup did not complete. Contact SiteCritter support if it stays failed.', $failure);
    test_assert_same($failure, $failed['last_error']);
    $queuedFailure = $pdo->query("SELECT subject,message,context_json FROM notifications WHERE event_type='email.mailbox_failed' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    // A queued legacy notice must be redacted; a retry-aware worker can suppress it entirely.
    if ($queuedFailure !== false) {
        $context = json_decode((string) $queuedFailure['context_json'],true,8,JSON_THROW_ON_ERROR);
        test_assert_same($legacyId,$context['mailbox_id']);
        test_assert_true(!str_contains((string) $queuedFailure['context_json'],'synthetic audit failure'));
        test_assert_true(!array_key_exists('error',$context));
    }
    $pdo->exec("INSERT INTO service_events(service_id,event_type,message,created_at)
        VALUES(23,'mailbox_failed','old private path /fixture/private/file and synthetic SQL',NOW()),
              (23,'mailbox_reconciled_failed','old private filesystem detail',NOW())");
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        $staff = $fixture->services()->forAdmin(23);
        $owner = $fixture->services()->forCustomer((int)$staff['customer_id'],23);
        $failureEvents = static fn (array $rows): array => array_filter($rows,
            static fn (array $event): bool => in_array($event['event_type'],['mailbox_failed','mailbox_reconciled_failed'],true));
        $expectedActivity = ['Mailbox storage needs review.',$failure,$failure];
        test_assert_same($expectedActivity,array_column($failureEvents($staff['events']),'message'));
        if (method_exists(App\Services\ServiceActivity::class, 'storedPage')) {
            // The opt-in customer pager no longer hydrates all activity on the detail record.
            $page = App\Services\ServiceActivity::storedPage($pdo,(int)$staff['customer_id'],23,'mail',1);
            $ownerFailures = array_filter($page['rows'],static fn (array $event): bool =>
                in_array($event['type'],['Mailbox failed','Mailbox reconciled failed'],true));
            test_assert_same($expectedActivity,array_column($ownerFailures,'message'));
        } else {
            test_assert_same($expectedActivity,array_column($failureEvents($owner['events']),'message'));
        }
        test_assert_true(str_contains((string)$pdo->query("SELECT message FROM service_events WHERE service_id=23 AND event_type='mailbox_failed' ORDER BY id DESC LIMIT 1")->fetchColumn(),'old private path'));
    } finally {
        $pdo->rollBack();
    }
    echo "[PASS] Current and historical mailbox failures keep private worker details out of service history and email context\n";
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
    $pdo->exec("UPDATE jobs SET available_at=DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE status='queued'");
    $sent = [];
    $transport = \Tests\Support\SyntheticMail::notices('mail', 'sender@fixture.example', 'Fixture', '',
        static function (string $recipient, string $subject) use (&$sent): bool {
            $decodedSubject = iconv_mime_decode($subject, ICONV_MIME_DECODE_STRICT, 'UTF-8');
            test_assert_true(is_string($decodedSubject), 'Captured mail subject must decode as valid MIME.');
            $sent[] = [$recipient, $decodedSubject];
            return true;
        });
    $deliver = new App\Services\NotificationService($fixture, $transport);
    $queue = $fixture->queue();
    $noticeCount = static fn (): int => (int)$pdo->query(
        "SELECT COUNT(*) FROM notifications WHERE event_type='email.mailbox_failed'")->fetchColumn();
    $create = static fn (string $local): int => $fixture->email()->createMailbox(2, 23, [
        'local_part'=>$local, 'domain_id'=>2001, 'password'=>bin2hex(random_bytes(24)), 'quota_mb'=>512,
    ], 201);
    $takeProvision = static function (int $id) use ($queue): array {
        $job = $queue->claimNext('disposable-mail-retry-fixture');
        test_assert_same('email.mailbox_provision', $job['type'] ?? null);
        test_assert_same($id, $job['payload']['mailbox_id'] ?? null);
        return $job;
    };
    $trigger = static fn () => $pdo->exec("CREATE TRIGGER reject_terminal_fixture_provision BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN IF NEW.action='email.mailbox_provisioned' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic attempt failure'; END IF; END");
    $performFailedAttempt = static function (array $job) use ($fixture): Throwable {
        try {
            $fixture->email()->handleMailboxProvision($job);
        } catch (PDOException $error) {
            test_assert_true(str_contains($error->getMessage(), 'synthetic attempt failure'));
            return $error;
        }
        throw new RuntimeException('Expected the fixture to fail during provisioning.');
    };
    $resume = $pdo->prepare('UPDATE jobs SET available_at=NOW() WHERE id=?');
    $attemptState = $pdo->prepare('SELECT status FROM job_attempts WHERE id=?');
    $sendNext = static function () use ($queue, $deliver): void {
        $job = $queue->claimNext('disposable-notification-fixture');
        test_assert_same('notification.deliver', $job['type'] ?? null);
        $deliver->handleDelivery($job);
        test_assert_true($queue->complete((int)$job['id'], $job['attempt_id']));
    };

    $transient = $create('transient-retry');
    $pdo->exec("UPDATE jobs SET available_at=DATE_ADD(NOW(), INTERVAL 1 DAY)
        WHERE status='queued' AND type='notification.deliver'");
    $trigger();
    $job = $takeProvision($transient);
    $reason = $performFailedAttempt($job);
    test_assert_true($queue->fail((int)$job['id'], $reason, true, $job['attempt_id']));
    $attemptState->execute([$job['attempt_id']]);
    test_assert_same('requeued', $attemptState->fetchColumn());
    test_assert_same('failed', $getMailbox($transient)['status']);
    test_assert_same(null, $queue->claimNext('disposable-in-between-fixture'));
    test_assert_same(0, $noticeCount());
    $pdo->exec('DROP TRIGGER reject_terminal_fixture_provision');
    $resume->execute([$job['id']]);
    $job = $takeProvision($transient);
    $fixture->email()->handleMailboxProvision($job);
    test_assert_true($queue->complete((int)$job['id'], $job['attempt_id']));
    $sendNext();
    test_assert_same([['beta@fixture.example', 'Mailbox ready']], $sent);
    test_assert_same(0, $noticeCount());
    echo "[PASS] A failed automatic attempt records staff history and recovery sends only the ready notice\n";

    $terminal = $create('terminal-retry');
    $pdo->exec("UPDATE jobs SET available_at=DATE_ADD(NOW(), INTERVAL 1 DAY)
        WHERE status='queued' AND type='notification.deliver'");
    $trigger();
    $job = $takeProvision($terminal);
    $reason = $performFailedAttempt($job);
    $pdo->prepare('UPDATE jobs SET max_attempts=2 WHERE id=?')->execute([$job['id']]);
    test_assert_true($queue->fail((int)$job['id'], $reason, true, $job['attempt_id']));
    test_assert_same(null, $queue->claimNext('disposable-in-between-fixture'));
    $resume->execute([$job['id']]);
    $job = $takeProvision($terminal);
    $reason = $performFailedAttempt($job);
    $pdo->exec("CREATE TRIGGER reject_terminal_fixture_notice BEFORE INSERT ON notifications FOR EACH ROW
        BEGIN IF NEW.event_type='email.mailbox_failed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic notice failure'; END IF; END");
    test_assert_throws(fn () => $queue->fail((int)$job['id'], $reason, true, $job['attempt_id']), PDOException::class, 'synthetic notice failure');
    $attemptState->execute([$job['attempt_id']]);
    test_assert_same('running', $attemptState->fetchColumn());
    test_assert_same(0, $noticeCount());
    $pdo->exec('DROP TRIGGER reject_terminal_fixture_notice');
    test_assert_true($queue->fail((int)$job['id'], $reason, true, $job['attempt_id']));
    test_assert_same(false, $queue->fail((int)$job['id'], $reason, true, $job['attempt_id']));
    $attemptState->execute([$job['attempt_id']]);
    test_assert_same('failed', $attemptState->fetchColumn());
    test_assert_same(1, $noticeCount());
    $savedNotice = $pdo->query("SELECT customer_id,message,context_json FROM notifications WHERE event_type='email.mailbox_failed'")->fetch(PDO::FETCH_ASSOC);
    test_assert_same(2, (int)$savedNotice['customer_id']);
    test_assert_true(str_contains($savedNotice['message'], 'terminal-retry@beta.example'));
    test_assert_true(!str_contains($savedNotice['message'], 'synthetic attempt failure'));
    test_assert_same(['email_address'=>'terminal-retry@beta.example','mailbox_id'=>$terminal,'service_id'=>23],
        json_decode($savedNotice['context_json'], true, flags: JSON_THROW_ON_ERROR));
    $sendNext();
    test_assert_same([['beta@fixture.example', 'Mailbox ready'], ['beta@fixture.example', 'Mailbox setup failed']], $sent);
    test_assert_same(null, $queue->claimNext('disposable-terminal-empty-fixture'));
    $pdo->exec('DROP TRIGGER reject_terminal_fixture_provision');
    echo "[PASS] Retry exhaustion and a single owner notice commit together; stale job replay leaves no duplicate\n";


    echo "[PASS] Stored address must match the intended mailbox before local storage is created\n";
    $activeOther = $getMailbox($otherMailbox);
    $activeMetadata = $activeOther['mailbox_path'] . '/mailbox.json';
    test_assert_true(unlink($activeMetadata));
    $legacyMailbox = $getMailbox($legacyId);
    $legacyPath = $mailRoot . '/legacy-import-unverified';
    mkdir($legacyPath, 0700);
    $opaque = '{"state":"legacy record remains untouched"}';
    file_put_contents($legacyPath . '/mailbox.json', $opaque);
    $pdo->prepare("UPDATE mailboxes SET mailbox_path=?,last_error='Review saved import location' WHERE id=?")
        ->execute([$legacyPath,$legacyId]);
    $fixture->email()->handleMailboxReconciliationSweep([]);
    $repaired = json_decode(file_get_contents($activeMetadata), true, 8, JSON_THROW_ON_ERROR);
    test_assert_same($activeOther['email_address'], $repaired['email_address']);
    test_assert_same($opaque, file_get_contents($legacyPath . '/mailbox.json'));
    test_assert_same('Review saved import location', $getMailbox($legacyId)['last_error']);
    $pdo->prepare('UPDATE mailboxes SET mailbox_path=? WHERE id=?')->execute([$legacyMailbox['mailbox_path'],$legacyId]);
    test_assert_true(unlink($activeMetadata));
    // A validly formatted domain row moved to another owner while stale records
    // still refer to it. The sweep must not assume the stored linkage authorizes repair.
    $pdo->prepare('UPDATE domains SET customer_id=1 WHERE id=?')->execute([$activeOther['domain_id']]);
    $fixture->email()->handleMailboxReconciliationSweep([]);
    test_assert_same(false, file_exists($activeMetadata));
    test_assert_same($activeOther['status'],$getMailbox($otherMailbox)['status']);
    echo "[PASS] Reconciliation repairs an exact known mailbox only; unverified paths and stale domain ownership are untouched.\n";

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
