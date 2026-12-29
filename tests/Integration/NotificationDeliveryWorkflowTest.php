<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SyntheticMail.php';

use App\Application;
use App\Services\NotificationService;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    throw new RuntimeException('Notification fixture requires explicit disposable database creation authority.');
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$server = new PDO($dsn, $user, $password, $options);
$database = 'sc_notification_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $config = ['db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password, 'options' => $options]];
    $app = new Application($config);
    $secondApp = new Application($config);
    $pdo = $app->db()->pdo();
    $second = $secondApp->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers (id,name,billing_email,created_at,updated_at)
        VALUES (1,'Synthetic notification owner','',NOW(),NOW())");
    $calls = 0;
    $callback = null;
    $transport = \Tests\Support\SyntheticMail::notices('mail', 'fixture@example.invalid', 'Synthetic', '',
        static function () use (&$calls, &$callback): bool {
            ++$calls;
            if ($callback !== null) { return $callback(); }
            return true;
        });
    $service = new NotificationService($app, $transport);
    $secondService = new NotificationService($secondApp, $transport);
    $create = static fn (): int => $app->notifications()->notifyCustomer(1, 'fixture', 'Synthetic subject', 'Synthetic message');
    $retry = static function (int $id) use ($app): array {
        $app->queue()->dispatch('notification.deliver', ['notification_id' => $id]);
        $job = $app->queue()->claimNext('synthetic-retry');
        test_assert_true(is_array($job));
        return $job;
    };
    $state = static function (int $id) use ($pdo): string {
        return (string) $pdo->query('SELECT status FROM notifications WHERE id=' . $id)->fetchColumn();
    };
    $missing = static function () use ($pdo, $create, $app, $service, $state): int {
        $pdo->exec("UPDATE customers SET billing_email=''");
        $id = $create();
        $pdo->exec("UPDATE jobs SET max_attempts=1 WHERE status='queued'");
        $job = $app->queue()->claimNext('synthetic-missing-recipient');
        test_assert_true(is_array($job));
        try {
            $service->handleDelivery($job);
            throw new LogicException('Expected missing-recipient refusal.');
        } catch (App\Services\NotificationTransportRefused $error) {
            test_assert_same(true, $app->queue()->fail((int) $job['id'], $error, true, (int) $job['attempt_id']));
        }
        test_assert_same('failed', $state($id));
        $pdo->exec("UPDATE customers SET billing_email='corrected@example.invalid'");
        return $id;
    };

    $id = $missing();
    test_assert_same(0, $calls);
    $job = $retry($id);
    $callback = static function () use ($id, $app, $secondApp, $secondService): bool {
        $app->queue()->dispatch('notification.deliver', ['notification_id' => $id]);
        $overlap = $secondApp->queue()->claimNext('synthetic-overlap');
        test_assert_true(is_array($overlap));
        $secondService->handleDelivery($overlap);
        test_assert_same(true, $secondApp->queue()->complete((int) $overlap['id'], (int) $overlap['attempt_id']));
        return true;
    };
    $service->handleDelivery($job);
    $callback = null;
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    test_assert_same('submitted', $state($id));
    test_assert_same(1, $calls);
    test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries WHERE notification_id=' . $id)->fetchColumn());
    test_assert_same(null, $pdo->query('SELECT delivered_at FROM notifications WHERE id=' . $id)->fetchColumn());
    $service->handleDelivery($job);
    test_assert_same(1, $calls);
    echo "[PASS] Real queued recipient correction and overlapping second-connection retry submit once and preserve history\n";

    foreach (['no-history', 'different-case', 'prior-unknown'] as $case) {
        $id = $missing();
        if ($case === 'no-history') {
            $pdo->exec('DELETE FROM notification_deliveries WHERE notification_id=' . $id);
        } elseif ($case === 'different-case') {
            $pdo->exec('UPDATE notification_deliveries SET error_message=LOWER(error_message) WHERE notification_id=' . $id);
        } else {
            $pdo->exec("INSERT INTO notification_deliveries (notification_id,channel,status,error_message,attempted_at)
                VALUES ($id,'email','unknown','Unconfirmed',NOW())");
        }
        $job = $retry($id);
        $service->handleDelivery($job);
        test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
        test_assert_same('failed', $state($id));
        test_assert_same(1, $calls);
        echo "[PASS] MariaDB refuses corrected-recipient retry with $case evidence\n";
    }

    $id = $create();
    $job = $app->queue()->claimNext('synthetic-ambiguous');
    test_assert_true(is_array($job));
    $callback = static function (): never { throw new RuntimeException('Synthetic private callback diagnostic'); };
    $service->handleDelivery($job);
    $callback = null;
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    test_assert_same('unknown', $state($id));
    $before = $calls;
    $job = $retry($id);
    $service->handleDelivery($job);
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    test_assert_same($before, $calls);
    test_assert_same('The notification transport outcome could not be confirmed.',
        $pdo->query('SELECT error_message FROM notification_deliveries WHERE notification_id=' . $id)->fetchColumn());
    echo "[PASS] Ambiguous transport remains unknown on an explicit fresh job without leaking diagnostics\n";

    $id = $create();
    $job = $app->queue()->claimNext('synthetic-write-failure');
    test_assert_true(is_array($job));
    $pdo->exec("CREATE TRIGGER reject_notification_history BEFORE INSERT ON notification_deliveries
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic persistence fault'");
    test_assert_throws(static fn () => $service->handleDelivery($job), RuntimeException::class, 'storage could not be confirmed');
    test_assert_same('submitting', $state($id));
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM notification_deliveries WHERE notification_id=' . $id)->fetchColumn());
    $pdo->exec('DROP TRIGGER reject_notification_history');
    $before = $calls;
    $secondService->handleDelivery($job);
    test_assert_same($before, $calls);
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    echo "[PASS] Post-transport history fault rolls back result and retains the committed send fence across connections\n";

    $id = $create();
    $job = $app->queue()->claimNext('synthetic-contended');
    test_assert_true(is_array($job));
    $second->beginTransaction();
    $second->query('SELECT id FROM notifications WHERE id=' . $id . ' FOR UPDATE')->fetchColumn();
    try {
        $pdo->exec('SET SESSION innodb_lock_wait_timeout=1');
        test_assert_throws(static fn () => $service->handleDelivery($job), RuntimeException::class, 'storage could not be confirmed');
        test_assert_same($before, $calls);
        test_assert_same('queued', $state($id));
    } finally {
        $second->rollBack();
    }
    $service->handleDelivery($job);
    test_assert_same('submitted', $state($id));
    test_assert_same(true, $app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
    echo "[PASS] A competing notification row lock denies transport before effects and permits a clean retry\n";

    $pdo->exec("INSERT INTO customers (id,name,billing_email,created_at,updated_at)
        VALUES(2,'Synthetic other owner','other@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at)
        VALUES(1,'Synthetic billing','email_service',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at)
        VALUES(1,1,'Synthetic plan',9,'USD',NOW(),NOW());
        INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        VALUES(1,1,1,'Synthetic service','email_service','active','overdue',NOW(),NOW()),
            (2,2,1,'Foreign fixture','email_service','active','overdue',NOW(),NOW());
        INSERT INTO orders(id,customer_id,order_type,status,total_amount,currency,created_at,updated_at)
        VALUES(1,1,'renewal','overdue',9,'USD',NOW(),NOW()),(2,2,'renewal','overdue',9,'USD',NOW(),NOW());
        INSERT INTO order_items(id,order_id,service_id,description,unit_amount,quantity,total_amount,created_at)
        VALUES(1,1,1,'Synthetic charge',9,1,9,NOW()),(2,2,2,'Synthetic other charge',9,1,9,NOW());
        INSERT INTO invoices (id,customer_id,order_id,status,total_amount,currency,due_at,created_at,updated_at)
        VALUES(1,1,1,'overdue',9,'USD',DATE_SUB(NOW(),INTERVAL 1 DAY),NOW(),NOW()),
            (2,2,2,'overdue',9,'USD',DATE_SUB(NOW(),INTERVAL 1 DAY),NOW(),NOW())");
    $notice = static fn (array $scope): int => $app->notifications()->notifyCustomer(
        1, 'billing.invoice_overdue', 'Synthetic overdue', 'A payment notice fixture.', $scope);
    $noticeJob = static function () use ($app): array {
        $job = $app->queue()->claimNext('synthetic-billing-notice');
        test_assert_true(is_array($job)); return $job;
    };
    $assertSuperseded = static function (int $id, array $job) use ($service,$secondService,$state,$app,$pdo,&$calls): void {
        $start = $calls;
        $service->handleDelivery($job);
        $secondService->handleDelivery($job);
        test_assert_same($start,$calls);
        test_assert_same('superseded',$state($id));
        $safe = $pdo->query("SELECT status,provider,provider_reference FROM notification_deliveries WHERE notification_id=$id")->fetchAll(PDO::FETCH_ASSOC);
        test_assert_same([['status'=>'superseded','provider'=>null,'provider_reference'=>null]],$safe);
        test_assert_true(!in_array($id,array_map('intval',array_column($app->notifications()->recentForCustomer(1),'id')),true));
        test_assert_same(true,$app->queue()->complete((int)$job['id'],(int)$job['attempt_id']));
    };

    $id = $notice(['invoice_id'=>1,'service_id'=>1]);
    $job = $noticeJob();
    $second->exec("UPDATE invoices SET status='paid',paid_at=NOW() WHERE id=1");
    $assertSuperseded($id,$job);
    $pdo->exec("UPDATE invoices SET status='overdue',paid_at=NULL WHERE id=1");
    foreach ([['invoice_id'=>2,'service_id'=>2],['invoice_id'=>1,'service_id'=>2],['invoice_id'=>[1],'service_id'=>1],[]] as $scope) {
        $id = $notice($scope);
        $assertSuperseded($id,$noticeJob());
    }
    echo "[PASS] Paid, foreign, wrong-service and unbound notices are explicitly not sent and do not reopen on replay\n";

    $id=$notice(['invoice_id'=>1,'service_id'=>1]); $job=$noticeJob(); $start=$calls;
    $service->handleDelivery($job); $secondService->handleDelivery($job);
    test_assert_same($start+1,$calls);
    test_assert_same('submitted',$state($id));
    test_assert_same(true,$app->queue()->complete((int)$job['id'],(int)$job['attempt_id']));
    echo "[PASS] An exact still-overdue invoice uses the original transport fence once\n";

    $pdo->exec("INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        VALUES(3,1,1,'Synthetic bundled service','email_service','active','overdue',NOW(),NOW());
        INSERT INTO order_items(id,order_id,service_id,description,unit_amount,quantity,total_amount,created_at)
        VALUES(3,1,3,'Synthetic bundle line',3,1,3,NOW())");
    foreach ([
        ['invoice_id'=>1,'service_ids'=>[1,2]],
        ['invoice_id'=>1,'service_ids'=>[1]],
        ['invoice_id'=>1,'service_ids'=>[1,1]],
        ['invoice_id'=>1,'service_ids'=>[3,1]],
        ['invoice_id'=>1,'service_ids'=>[1,3],'service_id'=>1],
    ] as $scope) {
        $id = $notice($scope);
        $assertSuperseded($id,$noticeJob());
    }
    $id = $notice(['invoice_id'=>1,'service_ids'=>[1,3]]);
    $job = $noticeJob(); $start = $calls;
    $second->exec('UPDATE order_items SET service_id=2 WHERE id=3');
    $assertSuperseded($id,$job);
    $pdo->exec('UPDATE order_items SET service_id=3 WHERE id=3');
    $id = $notice(['invoice_id'=>1,'service_ids'=>[1,3]]);
    $job = $noticeJob();
    $service->handleDelivery($job); $secondService->handleDelivery($job);
    test_assert_same($start+1,$calls);
    test_assert_same('submitted',$state($id));
    test_assert_true($app->queue()->complete((int)$job['id'],(int)$job['attempt_id']));
    echo "[PASS] Bundled overdue mail claims the exact owner and complete current services once; changed bindings never send\n";

    $id=$notice(['invoice_id'=>1,'service_id'=>1]); $job=$noticeJob(); $start=$calls;
    $pdo->exec('RENAME TABLE invoices TO hidden_invoices');
    try {
        test_assert_throws(static fn ()=>$service->handleDelivery($job),RuntimeException::class,'storage could not be confirmed');
        test_assert_same($start,$calls);
        test_assert_same('queued',$state($id));
    } finally { $pdo->exec('RENAME TABLE hidden_invoices TO invoices'); }
    $pdo->exec("UPDATE invoices SET status='waived' WHERE id=1");
    $assertSuperseded($id,$job);
    echo "[PASS] Missing billing storage fails before transport and a retry sees the current state\n";

    $pdo->exec("INSERT INTO domains(id,customer_id,service_id,domain_name,status,created_at,updated_at)
        VALUES(71,1,1,'mail-notice-fixture.invalid','dns_ready',NOW(),NOW());
        INSERT INTO mailboxes(id,service_id,domain_id,local_part,email_address,password_hash,quota_mb,status,created_at,updated_at)
        VALUES(91,1,71,'setup','setup@mail-notice-fixture.invalid','synthetic-hash',256,'failed',NOW(),NOW())");
    $mailboxNotice = static fn (array $binding): int => $app->notifications()->notifyCustomer(1,'email.mailbox_failed',
        'Mailbox setup needs attention','Synthetic setup notice.', $binding);
    $binding = ['service_id'=>1,'mailbox_id'=>91,'email_address'=>'setup@mail-notice-fixture.invalid'];
    $id = $mailboxNotice($binding); $job = $noticeJob();
    $second->exec("UPDATE mailboxes SET status='active',provisioned_at=NOW() WHERE id=91");
    $assertSuperseded($id,$job);
    $pdo->exec("UPDATE mailboxes SET status='failed',provisioned_at=NULL,service_hold=1 WHERE id=91");
    $id = $mailboxNotice($binding); $assertSuperseded($id,$noticeJob());
    $pdo->exec("UPDATE mailboxes SET service_hold=0 WHERE id=91");
    $id = $mailboxNotice(array_replace($binding,['mailbox_id'=>99])); $assertSuperseded($id,$noticeJob());
    $second->exec("UPDATE domains SET customer_id=2 WHERE id=71");
    $id = $mailboxNotice($binding); $assertSuperseded($id,$noticeJob());
    $pdo->exec("UPDATE domains SET customer_id=1 WHERE id=71");
    // The exact inbox is still failed, but a current hold on either service
    // stops both admission of a failure email and its later transport claim.
    $pdo->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        SELECT 72,customer_id,plan_id,'Fixture parent','website_hosting','active',billing_status,NOW(),NOW() FROM services WHERE id=1;
        UPDATE services SET parent_service_id=72 WHERE id=1;
        UPDATE domains SET service_id=72 WHERE id=71");
    $queueFailure = new App\Services\MailboxProvisioningFailureNotice($app);
    $failedNotices = static fn (): int => (int)$pdo->query(
        "SELECT COUNT(*) FROM notifications WHERE event_type='email.mailbox_failed'")->fetchColumn();
    foreach ([1,72] as $heldService) {
        $id = $mailboxNotice($binding); $job = $noticeJob();
        $second->exec("UPDATE services SET suspension_reason=' PRIVATE FIXTURE HOLD ' WHERE id=" . $heldService);
        $assertSuperseded($id,$job);
        $before = $failedNotices();
        $queueFailure->queueForFailedJob(json_encode(['mailbox_id'=>91],JSON_THROW_ON_ERROR));
        test_assert_same($before,$failedNotices());
        $second->exec("UPDATE services SET suspension_reason=NULL WHERE id=" . $heldService);
    }
    $id = $mailboxNotice($binding); $job = $noticeJob();
    $second->exec("UPDATE services SET status='suspended' WHERE id=72");
    $assertSuperseded($id,$job);
    $second->exec("UPDATE services SET status='active' WHERE id=72");
    $id = $mailboxNotice($binding); $job = $noticeJob(); $start = $calls;
    $service->handleDelivery($job); $secondService->handleDelivery($job);
    test_assert_same($start+1,$calls);
    test_assert_same('submitted',$state($id));
    test_assert_same(true,$app->queue()->complete((int)$job['id'],(int)$job['attempt_id']));
    echo "[PASS] Recovered, held or mismatched mailbox setup failures send nothing; a still-failed exact target can claim once.\n";

    $id = $create();
    $job = $app->queue()->claimNext('synthetic-nontransactional');
    test_assert_true(is_array($job));
    $before = $calls;
    $pdo->exec('ALTER TABLE notification_deliveries DROP FOREIGN KEY fk_notification_deliveries_notification');
    $pdo->exec('ALTER TABLE notification_deliveries ENGINE=MyISAM');
    test_assert_throws(static fn () => $service->handleDelivery($job), RuntimeException::class, 'storage could not be confirmed');
    test_assert_same($before, $calls);
    test_assert_same('queued', $state($id));
    echo "[PASS] Nontransactional history storage refuses before a send claim or transport call\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    if (isset($second) && $second->inTransaction()) { $second->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
