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
    return ['headers' => $field('headers'), 'status' => $field('status'), 'body'=>$field('body')];
}
function catalog_counts(PDO $pdo): array
{
    $counts = [];
    foreach (['products','plans','orders','order_items','invoices','invoice_items','services','subscriptions','jobs','notifications','audit_logs','customer_order_receipts'] as $table) {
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
    $app = new Application(['name'=>'Synthetic catalog', 'paths'=>['views'=>dirname(__DIR__,2).'/views'], 'url' => 'https://fixture.invalid', 'db' => ['dsn' => $dsn . ';dbname=' . $database,
        'user' => (string) getenv('MIGRATION_TEST_USER'), 'pass' => (string) getenv('MIGRATION_TEST_PASSWORD'),
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'notifications' => ['email_transport' => 'log']], new Tests\Support\BuilderOfferRuntime());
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
    $app->router()->post('/admin/products', [AdminController::class, 'storeProduct']);
    $pdo->beginTransaction();
    \App\Services\PlatformSuperAdmin::bindFirstActiveAdmin($pdo, 1, 'admin@example.invalid', true);
    $pdo->commit();
    $app->router()->post('/orders', [CustomerController::class, 'createOrder']);
    $input = ['_csrf' => 'synthetic-catalog-csrf', 'product_name' => 'Synthetic product', 'description' => 'Synthetic catalog',
        'service_type' => 'website_hosting', 'plan_name' => 'Synthetic plan', 'price_monthly' => '19.99', 'storage_gb' => '10', 'email_accounts' => '1'];
    $before = catalog_counts($pdo);
    foreach ([null, 2] as $user) {
        catalog_identity($app, $user);
        $response = catalog_request($app, '/admin/products', $input);
        test_assert_true(in_array($response['status'], [302,303,403], true));
        test_assert_true(($response['headers']['Location'] ?? null) !== '/admin/products');
        test_assert_same($before, catalog_counts($pdo));
    }
    catalog_identity($app, 1);
    catalog_request($app, '/admin/products', array_replace($input, ['_csrf' => 'wrong']));
    test_assert_same($before, catalog_counts($pdo));
    foreach (['19.999', '-1', '1e2', 'NaN', 'INF', '100000000', '', ['19.99']] as $invalid) {
        $rejected = catalog_request($app, '/admin/products', array_replace($input, ['price_monthly' => $invalid]));
        test_assert_same(422, $rejected['status']);
        test_assert_same('private, no-store, max-age=0', $rejected['headers']['Cache-Control']);
        test_assert_true(str_contains($rejected['body'], 'Your entered product is not confirmed saved.'));
        $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">' . $rejected['body']);
        $price = (new DOMXPath($dom))->query('//input[@id="product-website_hosting-price"]')->item(0);
        test_assert_true($price instanceof DOMElement);
        if (is_string($invalid)) {
            test_assert_same($invalid, $price->getAttribute('value'), 'The rejected price is retained exactly.');
            test_assert_true(str_contains($rejected['body'], 'Price must be'));
        } else {
            test_assert_same('', $price->getAttribute('value'));
            test_assert_true(str_contains($rejected['body'], 'was not retained'));
        }
        test_assert_same($before, catalog_counts($pdo));
        test_assert_same(false, $pdo->inTransaction());
    }
    foreach ([['currency' => 'EUR'], ['currency' => null], ['price_monthly' => INF], ['price_monthly' => new stdClass()]] as $invalid) {
        test_assert_throws(static fn() => $app->catalog()->createProductWithPlan(array_replace($input, $invalid), 1), RuntimeException::class);
        test_assert_same($before, catalog_counts($pdo));
    }
    echo "[PASS] Admin authorization CSRF and exact price validation reject requests before any catalog audit or billing writes\n";

    $plans = [];
    foreach (['0.00', '0.01', '0.49', '0.50', '0.51', '19.99', '999999.99', '99999999.99'] as $price) {
        catalog_request($app, '/admin/products', array_replace($input, ['price_monthly' => $price, 'builder_enabled' => '1']));
        $id = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn(); $plans[$price] = $id;
        test_assert_same($price, $pdo->query("SELECT price_monthly FROM plans WHERE id=$id")->fetchColumn());
        test_assert_same('USD', $pdo->query("SELECT currency FROM plans WHERE id=$id")->fetchColumn());
    }
    // Management preserves every stored price. Discovery and locked purchase
    // admission both require a payable first month within the invoice limit.
    $planIds = static function (array $rows): array {
        $values = array_map('intval', array_column($rows, 'id'));
        sort($values);
        return $values;
    };
    $payable = [$plans['0.50'], $plans['0.51'], $plans['19.99'], $plans['999999.99']];
    test_assert_same(array_values($plans), $planIds($app->catalog()->plansForManagement()));
    test_assert_same($payable, $planIds($app->catalog()->listPlans()));
    test_assert_same($payable, $planIds($app->catalog()->listPlans(1)));
    $before = catalog_counts($pdo);
    $pdo->exec("CREATE TRIGGER reject_catalog_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic catalog audit failure'");
    test_assert_throws(static fn() => $app->catalog()->createProductWithPlan($input, 1), PDOException::class);
    test_assert_same($before, catalog_counts($pdo));
    $pdo->exec('DROP TRIGGER reject_catalog_audit');
    echo "[PASS] Zero cent and full DECIMAL storage prices are preserved exactly; late SQL failure leaves no partial product or plan\n";

    catalog_identity($app, 2);
    $plan = $plans['19.99'];
    $before = catalog_counts($pdo);
    foreach ($plans as $id) {
        $selection = $app->catalog()->signupWebsitePlan((string) $id)['selected'];
        if (in_array($id, $payable, true)) {
            test_assert_same($id, $selection['id']);
            continue;
        }
        test_assert_same(null, $selection);
        $refused = catalog_request($app, '/orders', [
            '_csrf' => 'synthetic-catalog-csrf', 'plan_id' => (string) $id, 'price_monthly' => '19.99',
        ]);
        test_assert_same('/catalog', $refused['headers']['Location']);
        test_assert_same($before, catalog_counts($pdo));
        test_assert_same(false, $pdo->inTransaction());
    }
    // An active legacy plan is ordinary inventory. It has no private pilot
    // marker, and switching the submitted entitlement must have no effect.
    $pdo->exec("UPDATE plans SET builder_enabled=0 WHERE id=$plan");
    test_assert_same(array_values($plans), $planIds($app->catalog()->plansForManagement()));
    test_assert_same(array_values(array_diff($payable, [$plan])), $planIds($app->catalog()->listPlans()));
    test_assert_same(null, $app->catalog()->signupWebsitePlan((string) $plan)['selected']);
    test_assert_true(!in_array($plan, array_map('intval', array_column($app->catalog()->listPlans(1), 'id')), true));
    $unchanged = catalog_counts($pdo);
    foreach ([[], ['purchase_request_key' => str_repeat('e', 32)]] as $extra) {
        $rejected = catalog_request($app, '/orders', $extra + [
            '_csrf'=>'synthetic-catalog-csrf', 'plan_id'=>(string) $plan, 'builder_enabled'=>'1',
        ]);
        test_assert_same('/catalog', $rejected['headers']['Location']);
        test_assert_same($unchanged, catalog_counts($pdo));
        test_assert_same(false, $pdo->inTransaction());
    }
    $pdo->exec("UPDATE plans SET builder_enabled=1 WHERE id=$plan");
    test_assert_same($plan, $app->catalog()->signupWebsitePlan((string) $plan)['selected']['id']);
    // The initial step is shared by both kinds of website. A submitted
    // entitlement cannot create a website on an unavailable or held backend.
    $unavailable = new Application($app->config());
    $broker = new App\Hosting\HeldNativeHostingRuntime(static function (): never {
        throw new LogicException('Admission cannot call the broker.');
    });
    foreach ([$unavailable, new Application($app->config(), $broker)] as $blocked) {
        $blocked->router()->post('/orders', [CustomerController::class, 'createOrder']);
        test_assert_same(array_values($plans), $planIds($blocked->catalog()->plansForManagement()));
        test_assert_same([], $blocked->catalog()->listPlans());
        test_assert_same(null, $blocked->catalog()->signupWebsitePlan((string) $plan)['selected']);
        foreach ([[], ['purchase_request_key' => str_repeat('d', 32)]] as $extra) {
            $rejected = catalog_request($blocked, '/orders', $extra + [
                '_csrf'=>'synthetic-catalog-csrf', 'plan_id'=>(string) $plan, 'builder_enabled'=>'1',
            ]);
            test_assert_same('/catalog', $rejected['headers']['Location']);
            test_assert_same($unchanged, catalog_counts($pdo));
            test_assert_same(false, $blocked->db()->pdo()->inTransaction());
        }
    }
    echo "[PASS] Unmarked hosting is retained for management and denied at public discovery, signup and locked order admission\n";

    $response = catalog_request($app, '/orders', ['_csrf' => 'synthetic-catalog-csrf', 'plan_id' => (string) $plan, 'price_monthly' => '0.01', 'currency' => 'JPY']);
    $invoiceId = (int)$pdo->query('SELECT id FROM invoices WHERE customer_id=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
    test_assert_true($invoiceId > 0);
    test_assert_same(303, $response['status']);
    test_assert_same('/dashboard?invoice_search=%23'.$invoiceId.'#invoice-'.$invoiceId, $response['headers']['Location']);
    foreach (['orders' => 'total_amount', 'order_items' => 'unit_amount', 'invoices' => 'total_amount', 'invoice_items' => 'amount', 'subscriptions' => 'current_amount'] as $table => $field) {
        test_assert_same('19.99', $pdo->query("SELECT $field FROM $table ORDER BY id DESC LIMIT 1")->fetchColumn());
    }
    test_assert_same('19.99', $pdo->query("SELECT price_monthly FROM plans WHERE id=$plan")->fetchColumn());
    echo "[PASS] Real customer purchase ignores submitted price and currency and copies the trusted exact plan amount through every invoice record\n";

    // Reopen the order through its actual redirect after a catalog change.
    // Only render the form. Neither Stripe nor a worker is invoked.
    $review = new Application(array_replace($app->config(), [
        'stripe'=>['secret_key'=>'synthetic-checkout', 'webhook_secret'=>'synthetic-receipts'],
    ]), new Tests\Support\BuilderOfferRuntime());
    $review->router()->get('/dashboard', [CustomerController::class, 'dashboard']);
    $destination = $response['headers']['Location'];
    parse_str((string) parse_url($destination, PHP_URL_QUERY), $query);
    $openOrder = static function () use ($review, $query): string {
        $response = $review->router()->dispatch(new Request('GET', '/dashboard', $query, [], '', []), $review);
        test_assert_same(200, (new ReflectionProperty(Response::class, 'status'))->getValue($response));
        return (new ReflectionProperty(Response::class, 'body'))->getValue($response);
    };
    $before = catalog_counts($pdo);
    $pdo->exec("UPDATE plans SET price_monthly=42.50 WHERE id=$plan");
    $saved = $openOrder();
    test_assert_true(str_contains($saved, 'Your first month starts when you can edit your site in Builder.'));
    test_assert_true(str_contains($saved, '$19.99 is due on the first of each month.'));
    test_assert_true(!str_contains($saved, '$42.50 is due'));
    test_assert_same(1, substr_count($saved, 'action="/billing/checkout"'));
    test_assert_same($before, catalog_counts($pdo));
    $pdo->exec("UPDATE subscriptions SET billing_unit_amount=42.50");
    test_assert_true(!str_contains($openOrder(), 'How renewals work'));
    $pdo->exec("UPDATE subscriptions SET billing_unit_amount=19.99; UPDATE plans SET price_monthly=19.99 WHERE id=$plan");
    echo "[PASS] Initial dashboard checkout keeps the purchased rate after repricing and omits inconsistent terms\n";

    $before = catalog_counts($pdo);
    foreach ([['0.00', 'USD'], ['1000000.00', 'USD'], ['-1.00', 'USD'], ['19.99', 'JPY']] as [$price, $currency]) {
        $pdo->exec("UPDATE plans SET price_monthly=$price,currency='$currency' WHERE id=$plan");
        catalog_request($app, '/orders', ['_csrf' => 'synthetic-catalog-csrf', 'plan_id' => (string) $plan]);
        test_assert_same($before, catalog_counts($pdo));
        test_assert_same(false, $pdo->inTransaction());
    }
    $pdo->exec("UPDATE plans SET price_monthly=19.99,currency='USD' WHERE id=$plan");
    // A missing prepayment receipt cannot move a new Builder contract onto
    // the legacy renewal path, even if a due date was erroneously recorded.
    $pdo->exec("UPDATE invoices SET status='paid'; UPDATE subscriptions SET status='active',next_invoice_at='2000-01-01 00:00:00'");
    test_assert_same('builder_month_from_ready', $pdo->query('SELECT billing_model FROM subscriptions')->fetchColumn());
    $before = catalog_counts($pdo);
    test_assert_throws(static fn() => $app->billing()->handleRenewalSweep([]), RuntimeException::class);
    test_assert_same($before, catalog_counts($pdo));
    test_assert_same(false, $pdo->inTransaction());

    // Reconstruct a pre-upgrade subscription for the existing legacy price
    // correction checks. The paid Builder fixture exercises calendar renewals.
    test_assert_same(1, $pdo->exec("UPDATE subscriptions
        SET billing_model=NULL, billing_unit_amount=NULL, billing_quantity=NULL
        WHERE billing_model='builder_month_from_ready'"));
    $before = catalog_counts($pdo);
    foreach ([['0.00', 'USD'], ['1000000.00', 'USD'], ['-1.00', 'USD'], ['19.99', 'EUR']] as [$price, $currency]) {
        $pdo->exec("UPDATE subscriptions SET current_amount=$price,currency='$currency'");
        test_assert_throws(static fn() => $app->billing()->handleRenewalSweep([]), RuntimeException::class);
        test_assert_same($before, catalog_counts($pdo));
        test_assert_same(false, $pdo->inTransaction());
    }
    $pdo->exec("UPDATE subscriptions SET current_amount=19.99,currency='USD'");
    $app->billing()->handleRenewalSweep([]);
    test_assert_same('19.99', $pdo->query('SELECT total_amount FROM invoices ORDER BY id DESC LIMIT 1')->fetchColumn());
    test_assert_same($before['invoices'] + 1, catalog_counts($pdo)['invoices']);
    test_assert_same(false, $unavailable->hostingRuntime()->capabilities()->supports('provision'));
    echo "[PASS] Purchase and renewal reject unpayable or unsupported stored values before invoice writes and corrected renewal preserves exact cents\n";

    $form = ['_csrf'=>'synthetic-catalog-csrf','plan_id'=>(string)$plan,'purchase_request_key'=>str_repeat('a',32)];
    $before = catalog_counts($pdo);
    $first = catalog_request($app,'/orders',$form);
    test_assert_same(303,$first['status']);
    $completed = catalog_counts($pdo);
    foreach (['orders','order_items','invoices','invoice_items','services','subscriptions','customer_order_receipts'] as $table) {
        test_assert_same($before[$table]+1,$completed[$table]);
    }
    $same = catalog_request($app,'/orders',$form);
    test_assert_same($first['headers']['Location'],$same['headers']['Location']);
    test_assert_same($completed,catalog_counts($pdo));
    $receiptId = (int)$pdo->query("SELECT invoice_id FROM customer_order_receipts WHERE customer_id=1")->fetchColumn();
    test_assert_true($receiptId > 0);
    $pdo->prepare("UPDATE invoices SET status='paid',paid_at=NOW() WHERE id=? AND customer_id=1")->execute([$receiptId]);
    $paidReplay = catalog_request($app,'/orders',$form);
    test_assert_same(303, $paidReplay['status']);
    test_assert_same('/dashboard?invoice_search=%23'.$receiptId.'#invoice-'.$receiptId,$paidReplay['headers']['Location']);
    test_assert_same($completed,catalog_counts($pdo));
    test_assert_same('paid',$pdo->query("SELECT status FROM invoices WHERE id=".$receiptId)->fetchColumn());
    // A setup hold must not hide an owned, already-paid Builder receipt.
    // The same key cannot authorize a different order and a new key is refused.
    $heldReplay = catalog_request($unavailable, '/orders', $form);
    test_assert_same(303, $heldReplay['status']);
    test_assert_same($paidReplay['headers']['Location'], $heldReplay['headers']['Location']);
    foreach (['plan_id' => (string) $plans['0.01'], 'purchase_request_key' => str_repeat('c', 32)] as $field => $value) {
        $refused = catalog_request($unavailable, '/orders', array_replace($form, [$field => $value]));
        test_assert_same('/catalog', $refused['headers']['Location']);
        test_assert_same($completed, catalog_counts($pdo));
    }
    $changed = catalog_request($app,'/orders',array_replace($form,['plan_id'=>(string)$plans['0.01']]));
    test_assert_same('/catalog',$changed['headers']['Location']);
    test_assert_same($completed,catalog_counts($pdo));
    $pdo->exec("UPDATE plans SET is_active=0 WHERE id=$plan");
    test_assert_same($first['headers']['Location'],catalog_request($app,'/orders',$form)['headers']['Location']);
    test_assert_same($completed,catalog_counts($pdo));
    $pdo->exec("UPDATE plans SET is_active=1 WHERE id=$plan");
    $newForm = array_replace($form,['purchase_request_key'=>str_repeat('b',32)]);
    $pdo->exec("CREATE TRIGGER reject_order_receipt_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic order audit failure'");
    test_assert_same('/catalog',catalog_request($app,'/orders',$newForm)['headers']['Location']);
    test_assert_same($completed,catalog_counts($pdo));
    $pdo->exec('DROP TRIGGER reject_order_receipt_audit');
    test_assert_same(303,catalog_request($app,'/orders',$newForm)['status']);
    test_assert_same($completed['customer_order_receipts']+1,catalog_counts($pdo)['customer_order_receipts']);
    echo "[PASS] Saved form receipts reuse the exact original invoice across retries, reject mismatched intent and roll back failed attempts\n";

    $worker = <<<'CHILD'
require $argv[1];
$dsn = getenv('MIGRATION_TEST_DSN') . ';dbname=' . $argv[2];
$app = new App\Application(['url'=>'https://fixture.invalid',
    'db'=>['dsn'=>$dsn,'user'=>(string)getenv('MIGRATION_TEST_USER'),'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
    'notifications'=>['email_transport'=>'log']], new Tests\Support\BuilderOfferRuntime());
echo $app->billing()->createOrderOnce(1,(int)$argv[3],2,null,null,$argv[4]) . "\n";
CHILD;
    $before = catalog_counts($pdo);
    $children = [];
    $raceKey = str_repeat('c',32);
    try {
        for ($i=0; $i<4; $i++) {
            $process = proc_open([PHP_BINARY,'-r',$worker,dirname(__DIR__).'/bootstrap.php',$database,(string)$plan,$raceKey],
                [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
            test_assert_true(is_resource($process));
            fclose($pipes[0]);
            $children[] = [$process,$pipes[1],$pipes[2]];
        }
        $ids = [];
        while ($children !== []) {
            [$process,$stdout,$stderr] = array_shift($children);
            $id = trim((string)stream_get_contents($stdout));
            $error = stream_get_contents($stderr);
            fclose($stdout);
            fclose($stderr);
            test_assert_same(0,proc_close($process),(string)$error);
            test_assert_same('', $error);
            test_assert_true(preg_match('/^[1-9][0-9]*$/D',$id) === 1);
            $ids[] = $id;
        }
        test_assert_same(1,count(array_unique($ids)));
        $after = catalog_counts($pdo);
        foreach (['orders','order_items','invoices','invoice_items','services','subscriptions','customer_order_receipts'] as $table) {
            test_assert_same($before[$table]+1,$after[$table]);
        }
    } finally {
        foreach ($children as [$process,$stdout,$stderr]) {
            fclose($stdout);
            fclose($stderr);
            proc_terminate($process);
            proc_close($process);
        }
    }
    echo "[PASS] Four simultaneous submissions of one form reused one invoice and created one service and subscription\n";

    // Full capabilities admit Builder without opening custom plans to ordinary orders.
    // No adapter action, payment, customer adoption or worker is permitted.
    $runtime = new class implements App\Hosting\HostingRuntimeAdapter {
        public function capabilities(): App\Hosting\RuntimeCapabilities
        {
            return new App\Hosting\RuntimeCapabilities(isolated: true, provision: true, suspend: true,
                reactivate: true, filesRecovery: true, databaseRecovery: true);
        }

        public function reconcile(App\Hosting\RuntimeTarget $target, string $state, string $operationId,
            ?App\Hosting\ClaimedJobAttempt $attempt = null): App\Hosting\RuntimeReceipt
        {
            throw new LogicException('Order admission must not invoke the runtime.');
        }
    };
    $capable = new Application($app->config(), $runtime);
    test_assert_same(true, $capable->catalog()->signupWebsitePlan((string) $plan)['selected']['builder']);
    $key = str_repeat('f', 32);
    $invoice = $capable->billing()->createOrderOnce(1, $plan, 2, null, null, $key);
    test_assert_true($invoice > 0);
    $held = catalog_counts($pdo);
    // A later hold must neither conceal the completed receipt nor allow a new purchase.
    $pdo->exec("UPDATE plans SET builder_enabled=0 WHERE id=$plan");
    test_assert_same(null, $capable->catalog()->signupWebsitePlan((string) $plan)['selected']);
    test_assert_same($invoice, $capable->billing()->createOrderOnce(1, $plan, 2, null, null, $key));
    test_assert_throws(fn() => $capable->billing()->createOrderOnce(1, $plan, 2, null, null, bin2hex(random_bytes(16))),
        RuntimeException::class, 'The selected hosting plan is not available.');
    test_assert_same(false, $capable->db()->pdo()->inTransaction());
    test_assert_same($invoice, $app->billing()->createOrderOnce(1, $plan, 2, null, null, $key));
    test_assert_same($invoice, $unavailable->billing()->createOrderOnce(1, $plan, 2, null, null, $key));
    test_assert_throws(fn() => $app->billing()->createOrderFromPlan(1, $plan, 2), RuntimeException::class);
    test_assert_same($held, catalog_counts($pdo));
    test_assert_same('19.99', $pdo->query("SELECT total_amount FROM invoices WHERE id=$invoice")->fetchColumn());
    echo "[PASS] Ordinary hosting needs runtime capabilities for a new order and preserves committed receipts after a hold\n";


    // Exercise the actual form across two requests. Plan edits between GET and
    // POST precede both of the transaction's existing admission reads.
    $pdo->exec("UPDATE plans SET builder_enabled=1 WHERE id=$plan");
    catalog_identity($app, 2);
    $_SESSION['_csrf_token'] = 'synthetic-catalog-csrf';
    $app->router()->get('/catalog', [CustomerController::class, 'catalog']);
    $reviewedOrder = static function (int $id, string $displayed) use ($app): array {
        $response = $app->router()->dispatch(new Request('GET', '/catalog', [], [], '', ['REMOTE_ADDR'=>'192.0.2.99']), $app);
        test_assert_same(200, (new ReflectionProperty(Response::class, 'status'))->getValue($response));
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">'.(new ReflectionProperty(Response::class, 'body'))->getValue($response),
            LIBXML_NOERROR | LIBXML_NOWARNING);
        $query = new DOMXPath($doc);
        $card = $query->query("//*[@id='plan-$id']")->item(0);
        test_assert_true($card instanceof DOMElement && str_contains($card->textContent, $displayed));
        $fields = [];
        foreach ($query->query(".//form[@action='/orders']//input[@type='hidden']", $card) as $input) {
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        test_assert_same((string) $id, $fields['plan_id']);
        return $fields;
    };
    $original = $reviewedOrder($plan, '$19.99');
    test_assert_same(1, preg_match('/^[a-f0-9]{64}$/D', $original['reviewed_offer']));
    $rejectChange = static function (array $fields) use ($app, $pdo): void {
        consume_flashes();
        $before = catalog_counts($pdo);
        $denied = catalog_request($app, '/orders', $fields);
        test_assert_same('/catalog', $denied['headers']['Location']);
        test_assert_same($before, catalog_counts($pdo));
        test_assert_same(false, $pdo->inTransaction());
        test_assert_true(str_contains(consume_flashes()[0]['message'], 'No order was created'));
    };
    $pdo->exec("UPDATE plans SET storage_gb=5 WHERE id=$plan");
    $rejectChange($original);
    $pdo->exec("UPDATE plans SET storage_gb=10, price_monthly=23.95 WHERE id=$plan");
    $rejectChange($original);
    $current = $reviewedOrder($plan, '$23.95');
    test_assert_true($original['reviewed_offer'] !== $current['reviewed_offer']);
    $rejectChange(array_replace($current, ['reviewed_offer' => str_repeat('0', 64)]));
    $placed = catalog_request($app, '/orders', $current);
    test_assert_same(303, $placed['status']);
    $freshInvoice = (int) $pdo->query('SELECT MAX(id) FROM invoices')->fetchColumn();
    test_assert_same('23.95', $pdo->query("SELECT total_amount FROM invoices WHERE id=$freshInvoice")->fetchColumn());
    $parent = (int) $pdo->query('SELECT MAX(id) FROM services')->fetchColumn();
    $pdo->exec("UPDATE plans SET price_monthly=19.99 WHERE id=$plan");
    $after = catalog_counts($pdo);
    test_assert_same($placed['headers']['Location'], catalog_request($app, '/orders', $current)['headers']['Location']);
    test_assert_same($after, catalog_counts($pdo));
    test_assert_same('23.95', $pdo->query("SELECT total_amount FROM invoices WHERE id=$freshInvoice")->fetchColumn());

    $pdo->exec("UPDATE services SET status='active' WHERE id=$parent");
    $app->catalog()->createProductWithPlan([
        'service_type' => 'email_service', 'product_name' => 'Synthetic inboxes', 'plan_name' => 'Per inbox',
        'description' => 'Disposable', 'storage_gb' => 5, 'email_accounts' => 10, 'billing_unit_amount' => '1.00',
    ], 1);
    $email = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $seats = ['parent_service_id' => (string) $parent, 'inbox_quantity' => '3'];
    $inboxes = $reviewedOrder($email, '$1.00') + $seats;
    $pdo->exec("UPDATE plans SET email_accounts=6 WHERE id=$email");
    $rejectChange($inboxes);
    $pdo->exec("UPDATE plans SET email_accounts=10, billing_unit_amount=1.25 WHERE id=$email");
    $rejectChange($inboxes);
    $mail = $reviewedOrder($email, '$1.25') + $seats;
    test_assert_same(303, catalog_request($app, '/orders', $mail)['status']);
    test_assert_same('3.75', $pdo->query('SELECT total_amount FROM invoices ORDER BY id DESC LIMIT 1')->fetchColumn());
    echo "[PASS] Updated prices and allowances require a fresh catalog review while completed receipts replay unchanged\n";
} finally {
    $_SESSION = $previous;
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
echo "Passed: 9; Failed: 0\n";
