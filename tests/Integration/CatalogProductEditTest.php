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
$database = 'sitecritter_product_edit_fixture_' . bin2hex(random_bytes(8));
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

    $pdo->exec("UPDATE platform_owner SET user_id=1, bound_at=NOW() WHERE singleton=1;
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at)
        VALUES (3,NULL,'Ordinary admin','ordinary@example.invalid','fixture',1,NOW(),NOW());
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(3,1,NOW())");
    $app->router()->post('/admin/products/{id}/edit', [AdminController::class, 'updateProduct']);
    $app->router()->post('/admin/products/{id}/remove-from-sale', [AdminController::class, 'removeProductFromSale']);
    $offer = ['product_name'=>'Fixture first', 'plan_name'=>'Fixture plan', 'description'=>'Original description','storage_gb'=>7,'email_accounts'=>5];
    $app->catalog()->createProductWithPlan($offer + ['service_type'=>'website_hosting','price_monthly'=>'19.00'], 1);
    $hostPlan = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $app->billing()->createOrderFromPlan(1, $hostPlan, 2);
    $host = (int) $pdo->query('SELECT MAX(id) FROM services')->fetchColumn();
    $pdo->exec("UPDATE services SET status='active' WHERE id=$host");
    $app->catalog()->createProductWithPlan($offer + ['service_type'=>'email_service','billing_unit_amount'=>'4.17'], 1);
    $plan = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $invoice = $app->billing()->createOrderWithInboxQuantity(1, $plan, 2, $host, '2');
    $emailService = (int) $pdo->query('SELECT MAX(id) FROM services')->fetchColumn();
    $app->catalog()->createProductWithPlan($offer + ['service_type'=>'domain_service','billing_unit_amount'=>'17.88'], 1);
    $domain = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $row = static fn (int $id): array => array_column($app->catalog()->listPlans(), null, 'id')[$id];
    $input = ['product_name'=>'Fixture renamed','description'=>'Edited & <escaped>','plan_name'=>'New plan label','price'=>'6.43',
        'edit_version'=>App\Services\CatalogService::productEditVersion($row($plan)), '_csrf'=>'synthetic-catalog-csrf',
        'billing_model'=>'domain_annual','service_type'=>'website_hosting','email_accounts'=>1000,'storage_gb'=>99];
    $path = '/admin/products/'.$plan.'/edit';
    $before = catalog_counts($pdo);
    foreach ([null,2,3] as $nonOwner) {
        catalog_identity($app, $nonOwner);
        test_assert_same(403, catalog_request($app, $path, $input)['status']);
    }
    catalog_identity($app, 1);
    $_SESSION['admin_customer_preview'] = ['id'=>1];
    test_assert_same(403, catalog_request($app, $path, $input)['status']);
    unset($_SESSION['admin_customer_preview']);
    test_assert_same(403,catalog_request($app,$path,array_replace($input,['_csrf'=>['synthetic-catalog-csrf']]))['status']);
    test_assert_same($before,catalog_counts($pdo));
    foreach (['0.00','199999.999','200000.00','1e2','99.999'] as $bad) {
        catalog_request($app,$path,array_replace($input,['price'=>$bad]));
        test_assert_same('4.17',$row($plan)['billing_unit_amount']);
        test_assert_same($before,catalog_counts($pdo));
        consume_flashes();
    }
    $pdo->exec("CREATE TRIGGER fixture_reject_product_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    catalog_request($app,$path,$input);
    test_assert_same('4.17',$row($plan)['billing_unit_amount']);
    test_assert_same('Fixture first',$row($plan)['product_name']);
    test_assert_same($before,catalog_counts($pdo));
    $pdo->exec('DROP TRIGGER fixture_reject_product_audit');
    consume_flashes();
    echo "[PASS] Scope, CSRF, invalid USD/rate limits, transactional audit rollback\n";

    $changed = catalog_request($app,$path,$input);
    test_assert_same(303,$changed['status']);
    test_assert_same('/admin/products',$changed['headers']['Location']);
    $after = $row($plan);
    test_assert_same('6.43',$after['billing_unit_amount']);
    test_assert_same('Fixture renamed',$after['product_name']);
    test_assert_same('New plan label',$after['name']);
    test_assert_same('Edited & <escaped>',$after['product_description']);
    test_assert_same('email_per_inbox_month',$after['billing_model']);
    test_assert_same('email_service',$after['service_type']);
    test_assert_same(5,(int)$after['email_accounts']);
    test_assert_same(7,(int)$after['storage_gb']);
    test_assert_same($before['audit_logs']+1,catalog_counts($pdo)['audit_logs']);
    $audited = catalog_counts($pdo);
    catalog_request($app,$path,array_replace($input,['price'=>'8.99']));
    test_assert_same('6.43',$row($plan)['billing_unit_amount']);
    test_assert_same($audited,catalog_counts($pdo));

    test_assert_same('8.34',$pdo->query("SELECT total_amount FROM invoices WHERE id=$invoice")->fetchColumn());
    test_assert_same('8.34',$pdo->query("SELECT current_amount FROM subscriptions WHERE service_id=$emailService")->fetchColumn());
    $new = $app->billing()->createOrderWithInboxQuantity(1,$plan,2,$host,'2');
    test_assert_same('12.86',$pdo->query("SELECT total_amount FROM invoices WHERE id=$new")->fetchColumn());
    $pdo->exec("UPDATE invoices SET status='paid' WHERE id=$invoice;
                UPDATE subscriptions SET status='active',next_invoice_at='2000-01-01 00:00:00' WHERE service_id=$emailService");
    $app->billing()->handleRenewalSweep([]);
    test_assert_same('8.34',$pdo->query('SELECT total_amount FROM invoices ORDER BY id DESC LIMIT 1')->fetchColumn());

    $annual = $row($domain);
    catalog_request($app,'/admin/products/'.$domain.'/edit',array_replace($input,['price'=>'23.00','edit_version'=>App\Services\CatalogService::productEditVersion($annual)]));
    test_assert_same('domain_annual',$row($domain)['billing_model']);
    test_assert_same('23.00',$row($domain)['billing_unit_amount']);
    test_assert_same('0.00',$row($domain)['price_monthly']);
    echo "[PASS] Stale form refused, supported fields only, existing invoices and renewal snapshots unchanged, annual rate remains annual\n";

    $product = $row($plan);
    $pdo->exec("INSERT INTO plans (product_id,name,price_monthly,currency,storage_gb,email_accounts,builder_enabled,is_active,created_at,updated_at)
        SELECT product_id,'Sibling plan',price_monthly,currency,storage_gb,email_accounts,builder_enabled,is_active,NOW(),NOW() FROM plans WHERE id=$plan");
    $sibling = (int) $pdo->lastInsertId();
    test_assert_same((int) $product['product_id'], (int) $row($sibling)['product_id']);
    $pid = (int) $product['product_id'];
    $removePath = '/admin/products/'.$pid.'/remove-from-sale';
    $post = ['_csrf'=>'synthetic-catalog-csrf', 'confirm_remove'=>'1',
        'removal_version'=>App\Services\CatalogService::productRemovalVersion($product)];
    catalog_identity($app, 3);
    test_assert_same(403, catalog_request($app, $removePath, $post)['status']);
    catalog_identity($app, 1);
    test_assert_same(403, catalog_request($app, $removePath, array_replace($post, ['_csrf'=>'bad']))['status']);
    test_assert_same(422, catalog_request($app, $removePath, array_replace($post, ['confirm_remove'=>'0']))['status']);
    $before = catalog_counts($pdo);
    catalog_request($app, $removePath, array_replace($post, ['removal_version'=>str_repeat('0', 64)]));
    test_assert_same($before, catalog_counts($pdo));
    test_assert_same('6.43', $row($plan)['billing_unit_amount']);
    $pdo->exec("CREATE TRIGGER fixture_reject_removal_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    catalog_request($app, $removePath, $post);
    $pdo->exec('DROP TRIGGER fixture_reject_removal_audit');
    test_assert_same($before, catalog_counts($pdo));
    test_assert_same('6.43', $row($plan)['billing_unit_amount']);
    test_assert_same(303, catalog_request($app, $removePath, $post)['status']);
    $visible = array_column($app->catalog()->listPlans(), null, 'id');
    test_assert_true(!isset($visible[$plan], $visible[$sibling]) && isset($visible[$hostPlan]));
    test_assert_true(!isset($visible[$plan]) && !isset($visible[$sibling]));
    $after = catalog_counts($pdo);
    $before['audit_logs']++;
    test_assert_same($before, $after);
    catalog_request($app, $removePath, $post);
    try {
        $app->billing()->createOrderWithInboxQuantity(1, $plan, 2, $host, '2');
        throw new LogicException('A removed plan was ordered.');
    } catch (RuntimeException $error) {
        test_assert_same('The selected plan is not available.', $error->getMessage());
    }
    test_assert_same($after, catalog_counts($pdo));
    test_assert_same('8.34', $pdo->query("SELECT total_amount FROM invoices WHERE id=$invoice")->fetchColumn());
    test_assert_same('8.34', $pdo->query("SELECT current_amount FROM subscriptions WHERE service_id=$emailService")->fetchColumn());
    $pdo->exec("UPDATE invoices i JOIN order_items oi ON oi.order_id=i.order_id
                SET i.status='paid' WHERE oi.service_id=$emailService AND i.status IN ('unpaid','overdue');
                UPDATE subscriptions SET next_invoice_at='2000-01-01 00:00:00' WHERE service_id=$emailService");
    $priorInvoiceCount = catalog_counts($pdo)['invoices'];
    $app->billing()->handleRenewalSweep([]);
    test_assert_same($priorInvoiceCount + 1, catalog_counts($pdo)['invoices']);
    test_assert_same('8.34', $pdo->query('SELECT total_amount FROM invoices ORDER BY id DESC LIMIT 1')->fetchColumn());
    echo "[PASS] Scoped product removal blocks new orders, rolls back on audit faults, and preserves invoices and renewals\n";
} finally {
    $_SESSION = $previous;
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE '.chr(96).$database.chr(96));
}
echo "Passed: 3; Failed: 0\n";
