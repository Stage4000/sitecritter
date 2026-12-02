<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Controllers\AdminController;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$server = new PDO($dsn, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_catalog_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$previous = $_SESSION ?? [];
$_SESSION = ['_csrf_token' => 'synthetic-catalog-csrf'];

function catalog_request(Application $app, string $path, array $input): array
{
    $response = $app->router()->dispatch(new Request('POST', $path, [], $input, '', ['REMOTE_ADDR' => '192.0.2.99']), $app);
    $field = static fn(string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);
    return ['headers' => $field('headers'), 'status' => $field('status')];
}
function catalog_counts(PDO $pdo): array
{
    $counts = [];
    foreach (['products','plans','orders','order_items','invoices','invoice_items','services','subscriptions','jobs','notifications','audit_logs'] as $table) {
        $counts[$table] = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    }
    return $counts;
}
function catalog_identity(Application $app, ?int $user): void
{
    $app->auth()->logout();
    if ($user !== null) { $_SESSION['auth_user_id'] = $user; }
    consume_flashes();
}

try {
    $app = new Application(['url' => 'https://fixture.invalid', 'db' => ['dsn' => $dsn . ';dbname=' . $database,
        'user' => (string) getenv('MIGRATION_TEST_USER'), 'pass' => (string) getenv('MIGRATION_TEST_PASSWORD'),
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'notifications' => ['email_transport' => 'log']]);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic customer','customer@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES
        (1,NULL,'Synthetic admin','admin@example.invalid','unused-synthetic-hash',1,NOW(),NOW()),
        (2,1,'Synthetic customer','customer@example.invalid','unused-synthetic-hash',1,NOW(),NOW());
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,2,NOW())");

    $base = ['product_name'=>'Synthetic offer', 'plan_name'=>'Synthetic plan', 'description'=>'Fixture only', 'storage_gb'=>5, 'email_accounts'=>10];
    $app->catalog()->createProductWithPlan($base + ['service_type'=>'website_hosting', 'price_monthly'=>'19.00'], 1);
    $hosting = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $app->catalog()->createProductWithPlan($base + ['service_type'=>'email_service', 'price_monthly'=>'10.00'], null);
    $legacy = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $hostingInvoice = $app->billing()->createOrderFromPlan(1, $hosting, 2);
    $parent = (int) $pdo->query('SELECT MAX(id) FROM services')->fetchColumn();
    test_assert_same('19.00', $pdo->query("SELECT total_amount FROM invoices WHERE id=$hostingInvoice")->fetchColumn());
    $siteTerm = $pdo->query("SELECT current_amount, billing_interval FROM subscriptions WHERE service_id=$parent")->fetch(PDO::FETCH_ASSOC);
    test_assert_same(['current_amount'=>'19.00', 'billing_interval'=>'month'], $siteTerm);
    $pdo->exec("UPDATE services SET status='active' WHERE id=$parent");
    $legacyInvoice = $app->billing()->createOrderFromPlan(1, $legacy, 2, $parent);
    $app->catalog()->createProductWithPlan($base + ['service_type'=>'email_service', 'billing_unit_amount'=>'4.17'], 1);
    $email = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $app->catalog()->createProductWithPlan($base + ['service_type'=>'domain_service', 'billing_unit_amount'=>'19.35'], 1);
    $domain = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $byId = array_column($app->catalog()->listPlans(), null, 'id');
    test_assert_same('domain_annual', $byId[$domain]['billing_model']);
    test_assert_same('19.35', $byId[$domain]['billing_unit_amount']);
    test_assert_same('email_per_inbox_month', $byId[$email]['billing_model']);
    test_assert_same('4.17', $byId[$email]['billing_unit_amount']);
    test_assert_same(null, $byId[$legacy]['billing_model']);
    test_assert_same('10.00', $pdo->query("SELECT total_amount FROM invoices WHERE id=$legacyInvoice")->fetchColumn());
    $before = catalog_counts($pdo);
    test_assert_throws(fn() => $app->billing()->createOrderFromPlan(1, $domain, 2), RuntimeException::class);
    test_assert_throws(fn() => $app->billing()->createOrderFromPlan(1, $email, 2, $parent), RuntimeException::class);
    test_assert_throws(fn() => $app->billing()->createOrderWithInboxQuantity(1, $legacy, 2, $parent, '3'), RuntimeException::class);
    foreach (['0','11','1.1','1e1',[],1001] as $bad) {
        test_assert_throws(fn() => $app->billing()->createOrderWithInboxQuantity(1, $email, 2, $parent, $bad), RuntimeException::class);
    }
    test_assert_throws(fn() => $app->billing()->createOrderWithInboxQuantity(2, $email, 2, $parent, '3'), RuntimeException::class);
    test_assert_same($before, catalog_counts($pdo));
    echo "[PASS] Annual rate records separately, domain checkout and invalid/cross-tenant inbox orders do not create invoices\n";

    $invoice = $app->billing()->createOrderWithInboxQuantity(1, $email, 2, $parent, '3');
    $service = (int) $pdo->query('SELECT MAX(id) FROM services')->fetchColumn();
    $sub = $pdo->query("SELECT * FROM subscriptions WHERE service_id=$service")->fetch(PDO::FETCH_ASSOC);
    test_assert_same('12.51', $sub['current_amount']);
    test_assert_same('month', $sub['billing_interval']);
    test_assert_same(3, (int) $sub['billing_quantity']);
    test_assert_same('4.17', $sub['billing_unit_amount']);
    test_assert_same('12.51', $pdo->query("SELECT total_amount FROM invoices WHERE id=$invoice")->fetchColumn());
    $lines = $pdo->query("SELECT quantity,unit_amount,total_amount FROM order_items WHERE service_id=$service")->fetchAll(PDO::FETCH_ASSOC);
    test_assert_same(3, (int) $lines[0]['quantity']);
    test_assert_same('4.17', $lines[0]['unit_amount']);
    test_assert_same('12.51', $lines[0]['total_amount']);
    test_assert_same(3, $app->services()->forCustomer(1, $service)['email_accounts']);
    test_assert_same(null, $app->services()->forCustomer(2, $service));
    $pdo->exec("UPDATE plans SET billing_unit_amount=99.99, email_accounts=1 WHERE id=$email");
    $pdo->exec("UPDATE invoices SET status='paid' WHERE id=$invoice; UPDATE subscriptions SET status='active',next_invoice_at='2000-01-01 00:00:00' WHERE service_id=$service");
    $app->billing()->handleRenewalSweep([]);
    $renewals = $pdo->query("SELECT oi.quantity, oi.unit_amount, oi.total_amount, i.id AS invoice_id, i.total_amount AS invoice_total
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        JOIN invoices i ON i.order_id = o.id
        WHERE oi.service_id=$service AND o.order_type='renewal'")->fetchAll(PDO::FETCH_ASSOC);
    test_assert_same(1, count($renewals), 'The sweep must create one distinct renewal invoice.');
    $line = $renewals[0];
    test_assert_true((int) $line['invoice_id'] > $invoice);
    test_assert_same('12.51', $line['invoice_total']);
    test_assert_same(3, (int) $line['quantity']);
    test_assert_same('4.17', $line['unit_amount']);
    test_assert_same('12.51', $line['total_amount']);
    test_assert_same(3, $app->services()->forCustomer(1, $service)['email_accounts']);
    echo "[PASS] Initial and renewal invoices use 3 × 4.17 exactly even after the current catalog changes\n";
} finally {
    $_SESSION = $previous;
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE ' . chr(96) . $database . chr(96));
}
echo "Passed: 2; Failed: 0\n";
