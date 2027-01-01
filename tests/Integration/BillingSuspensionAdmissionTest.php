<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Services\BillingService;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    throw new RuntimeException('Billing admission requires an explicitly disposable MariaDB server.');
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION];
$server = new PDO($dsn,$user,$password,$options);
$database = 'sc_billing_admission_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE ' . $database);
try {
    $config = ['db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>$user,'pass'=>$password,'options'=>$options]];
    $app = new Application($config);
    $other = new Application($config);
    $pdo = $app->db()->pdo();
    $second = $other->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $file) {
        $sql = file_get_contents($file);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at)
        VALUES(1,'Tenant one','one@example.invalid',NOW(),NOW()),(2,'Tenant two','two@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Fixture email','email_service',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES(1,1,'Fixture plan',9,'USD',NOW(),NOW())");
    $seed = static function (int $id, int $owner = 1) use ($pdo): void {
        $pdo->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
            VALUES($id,$owner,1,'Fixture service','email_service','active','overdue',NOW(),NOW());
            INSERT INTO orders(id,customer_id,order_type,status,total_amount,currency,created_at,updated_at)
            VALUES($id,$owner,'renewal','overdue',9,'USD',NOW(),NOW());
            INSERT INTO order_items(order_id,service_id,description,unit_amount,quantity,total_amount,created_at)
            VALUES($id,$id,'Fixture renewal',9,1,9,NOW());
            INSERT INTO invoices(id,customer_id,order_id,status,total_amount,currency,due_at,created_at,updated_at)
            VALUES($id,$owner,$id,'overdue',9,'USD',DATE_SUB(NOW(),INTERVAL 10 DAY),NOW(),NOW())");
    };
    $admit = static function (Application $app, int $service, int $invoice, int $owner=1): bool {
        return (bool) (new ReflectionMethod(BillingService::class,'admitBillingSuspension'))
            ->invoke($app->billing(),$service,$invoice,$owner,7);
    };
    $jobs = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.suspend'")->fetchColumn();
    $status = static fn (int $svc): mixed => $pdo->query("SELECT status FROM services WHERE id=$svc")->fetchColumn();
    $reviewCases = require __DIR__ . '/fixtures/collection-payment-evidence.php';
    $reviewCases($app, $pdo, $seed);
    $seed(1);
    $seed(2,2);
    $seed(3);
    $pdo->exec("UPDATE invoices SET status='paid',paid_at=NOW() WHERE id=1;
        UPDATE invoices SET due_at=DATE_SUB(NOW(),INTERVAL 2 DAY) WHERE id=3");
    test_assert_same(false,$admit($app,1,1));
    test_assert_same(false,$admit($app,2,2));
    test_assert_same(false,$admit($app,3,3));
    test_assert_same('active',$status(1)); test_assert_same('active',$status(2)); test_assert_same('active',$status(3));
    test_assert_same(0,$jobs());
    echo "[PASS] Paid, foreign and inside-grace candidates leave services and queue unchanged\n";

    $seed(4);
    $seed(5);
    test_assert_same(false,$admit($app,5,4));
    $pdo->exec("UPDATE services SET suspension_reason='Manual hold' WHERE id=5");
    test_assert_same(false,$admit($app,5,5));
    test_assert_same('active',$status(5)); test_assert_same(0,$jobs());
    echo "[PASS] Wrong-service bindings or existing manual holds cannot use collections admission\n";

    $pdo->beginTransaction();
    $pdo->query('SELECT id FROM invoices WHERE id=4 FOR UPDATE')->fetchColumn();
    try {
        $second->exec('SET SESSION innodb_lock_wait_timeout=1');
        test_assert_throws(static fn()=>$admit($other,4,4),PDOException::class);
        test_assert_same(false,$second->inTransaction());
        test_assert_same('active',$status(4)); test_assert_same(0,$jobs());
        $pdo->exec("UPDATE invoices SET status='paid',paid_at=NOW() WHERE id=4");
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }
    test_assert_same(false,$admit($other,4,4));
    test_assert_same('active',$status(4)); test_assert_same(0,$jobs());
    echo "[PASS] An overlapping payment lock blocks admission and its settled result wins on retry\n";

    $seed(6);
    test_assert_same(true,$admit($app,6,6));
    test_assert_same(false,$admit($other,6,6));
    test_assert_same('suspending',$status(6)); test_assert_same(1,$jobs());
    $job = json_decode((string)$pdo->query("SELECT payload_json FROM jobs WHERE type='service.suspend' LIMIT 1")->fetchColumn(),true,16,JSON_THROW_ON_ERROR);
    test_assert_same(['service_id'=>6,'expected_customer_id'=>1,
        'reason'=>'Automatic billing suspension for overdue invoice #6.','overdue_invoice_id'=>6],$job);
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=6 AND event_type='suspending'")->fetchColumn());
    echo "[PASS] A valid invoice queues one exact intent and preserves the second-connection replay fence\n";

    $seed(7);
    $pdo->exec("CREATE TRIGGER reject_suspend_job BEFORE INSERT ON jobs
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic queue storage failure'");
    try {
        test_assert_throws(static fn()=>$admit($app,7,7),PDOException::class);
    } finally { $pdo->exec('DROP TRIGGER reject_suspend_job'); }
    test_assert_same('active',$status(7)); test_assert_same(1,$jobs());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM service_events WHERE service_id=7')->fetchColumn());
    echo "[PASS] Late queue failure rolls back the suspension state and event together\n";
    $seed(8);
    $pdo->exec("UPDATE invoices SET status='paid' WHERE id<>8");
    $app->billing()->handleCollectionsSweep();
    $app->billing()->handleCollectionsSweep();
    test_assert_same('suspending',$status(8)); test_assert_same(2,$jobs());
    echo "[PASS] The actual collections sweep queues its qualifying email fixture only once\n";
    $seed(9);
    $pdo->exec("UPDATE services SET service_type='website_hosting',status='runtime_ready' WHERE id=9");
    test_assert_same(true,$admit($app,9,9));
    test_assert_same(false,$admit($other,9,9));
    test_assert_same('suspending',$status(9)); test_assert_same(3,$jobs());
    $heldJob = json_decode((string)$pdo->query("SELECT payload_json FROM jobs WHERE type='service.suspend' ORDER BY id DESC LIMIT 1")->fetchColumn(),true,16,JSON_THROW_ON_ERROR);
    test_assert_same(['service_id'=>9,'expected_customer_id'=>1,
        'reason'=>'Automatic billing suspension for overdue invoice #9.','overdue_invoice_id'=>9],$heldJob);
    echo "[PASS] A runtime-ready website queues one exact overdue suspension without invoking a runtime worker\n";

    $seed(11);
    $seed(12, 2);
    $pdo->exec("UPDATE invoices SET status='paid' WHERE id=12");
    require __DIR__ . '/renewal-access-cases.php';
    test_customer_renewal_access($config, $jobs());
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    if (isset($second) && $second->inTransaction()) { $second->rollBack(); }
    $server->exec('DROP DATABASE ' . $database);
}
