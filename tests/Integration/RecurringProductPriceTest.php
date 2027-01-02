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
if (($argv[1] ?? '') === '--sweep-worker') {
    $target = $argv[2] ?? '';
    if (!preg_match('/^sitecritter_catalog_test_[a-f0-9]{16}$/D', $target)) {
        throw new RuntimeException('Invalid disposable renewal worker database.');
    }
    $worker = new class (['dsn'=>$dsn . ';dbname=' . $target,
        'user'=>(string) getenv('MIGRATION_TEST_USER'), 'pass'=>(string) getenv('MIGRATION_TEST_PASSWORD'),
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]) extends Application {
        private ?App\Database\Database $fixture = null;
        public function __construct(private readonly array $fixtureConfig) { parent::__construct([]); }
        public function db(): App\Database\Database
        {
            return $this->fixture ??= new class ($this->fixtureConfig) extends App\Database\Database {
                public function query(string $sql): PDOStatement
                {
                    $selection = parent::query($sql);
                    if (str_contains($sql, 'sub.next_invoice_at <= NOW()')) {
                        echo "SELECTED\n"; fflush(STDOUT);
                        if (fgets(STDIN) !== "CONTINUE\n") { throw new RuntimeException('Missing renewal fixture continuation.'); }
                    }
                    return $selection;
                }
            };
        }
    };
    $worker->billing()->handleRenewalSweep([]);
    echo "DONE\n";
    exit;
}
$server = new PDO($dsn, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_catalog_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$children = [];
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
    $app = new class (['url' => 'https://fixture.invalid', 'paths' => ['views' => dirname(__DIR__,2).'/views'], 'db' => ['dsn' => $dsn . ';dbname=' . $database,
        'user' => (string) getenv('MIGRATION_TEST_USER'), 'pass' => (string) getenv('MIGRATION_TEST_PASSWORD'),
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'stripe' => ['webhook_secret' => 'whsec_fixture_recurring_price'],
        'notifications' => ['email_transport' => 'log']]) extends Application {
        public function render(string $template, array $data = [], int $status = 200): Response
        {
            return new Response($this->view()->renderStandalone($template, $data), $status);
        }
    };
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
    $app->catalog()->createProductWithPlan($base + ['service_type'=>'website_hosting', 'builder_enabled'=>'1', 'price_monthly'=>'19.00'], 1);
    $hosting = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $app->catalog()->createProductWithPlan($base + ['service_type'=>'email_service', 'price_monthly'=>'10.00'], null);
    $legacy = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $ordering = new Application($app->config(), new Tests\Support\BuilderOfferRuntime());
    $hostingInvoice = $ordering->billing()->createOrderFromPlan(1, $hosting, 2);
    $parent = (int) $pdo->query('SELECT MAX(id) FROM services')->fetchColumn();
    test_assert_same('19.00', $pdo->query("SELECT total_amount FROM invoices WHERE id=$hostingInvoice")->fetchColumn());
    $siteTerm = $pdo->query("SELECT current_amount, billing_interval FROM subscriptions WHERE service_id=$parent")->fetch(PDO::FETCH_ASSOC);
    test_assert_same(['current_amount'=>'19.00', 'billing_interval'=>'month'], $siteTerm);
    // Change only the renewal. Neither the displayed total nor a saved checkout
    // session establishes that this is still the purchased monthly contract.
    $calls = [];
    $provider = new App\Services\StripeService('fixture-only', 'fixture-only',
        static function (string $method, string $url, array $headers, string $body) use (&$calls): array {
            parse_str($body, $request);
            $id = $request['metadata']['invoice_id'];
            $amount = (int) $request['line_items'][0]['price_data']['unit_amount'];
            $calls[] = [$method, (int) $id, $amount];
            return ['status'=>200, 'body'=>json_encode([
                'id'=>'cs_fixture_first_' . $id, 'object'=>'checkout.session', 'status'=>'open', 'mode'=>'payment',
                'metadata'=>$request['metadata'], 'amount_total'=>$amount, 'currency'=>'usd',
                'payment_status'=>'unpaid', 'url'=>'https://fixture.invalid/review',
            ], JSON_THROW_ON_ERROR)];
        });
    $checkout = new App\Services\BillingService($app, $provider);
    $router = (static fn () => (require dirname(__DIR__,2).'/bootstrap/app.php')->router())();
    $invoicePage = static function (int $id) use ($router, $app): string {
        catalog_identity($app, 2);
        $response = $router->dispatch(new Request('GET', '/billing/invoices/'.$id, [], [], '', []), $app);
        test_assert_same(200, (new ReflectionProperty(Response::class, 'status'))->getValue($response));
        return (new ReflectionProperty(Response::class, 'body'))->getValue($response);
    };
    $review = static function (int $id) use ($pdo): bool {
        $rows = $pdo->query("SELECT i.*,o.order_type FROM invoices i JOIN orders o ON i.order_id=o.id WHERE i.id=$id")
            ->fetchAll(PDO::FETCH_ASSOC);
        return !empty(App\Services\SubscriptionCheckoutTerms::forDashboard($pdo, 1, $rows)[0]['subscription_terms_review']);
    };
    $held = static function (int $id) use ($checkout, $review, $pdo, &$calls): void {
        $state = static fn(): array => $pdo->query("SELECT i.stripe_checkout_exposure,a.* FROM invoices i
            LEFT JOIN invoice_stripe_checkout_attempts a ON a.invoice_id=i.id WHERE i.id=$id")->fetchAll(PDO::FETCH_ASSOC);
        $before = [$state(), $calls];
        test_assert_true($review($id));
        test_assert_throws(fn() => $checkout->startStripeCheckoutForCustomer(1, $id, 2), App\Services\SubscriptionCheckoutReview::class);
        test_assert_same(false, $pdo->inTransaction());
        test_assert_same($before, [$state(), $calls]);
    };
    $startSite = static fn(): string => $checkout->startStripeCheckoutForCustomer(1, $hostingInvoice, 2);
    $pdo->exec("UPDATE subscriptions SET current_amount=25, billing_unit_amount=25 WHERE service_id=$parent");
    $held($hostingInvoice);
    $heldBody = $invoicePage($hostingInvoice);
    test_assert_true(str_contains($heldBody, 'We couldn’t confirm your monthly price'));
    test_assert_true(str_contains($heldBody, 'class="invoice-support" open'));
    test_assert_true(str_contains($heldBody, 'Invoice #'.$hostingInvoice.' — Could you confirm my monthly price and renewal terms before I pay?'));
    test_assert_true(!str_contains($heldBody, 'available payment options'));
    test_assert_true(!str_contains($heldBody, '25.00 USD'));
    test_assert_same([], $calls);
    $pdo->exec("UPDATE subscriptions SET current_amount=19, billing_unit_amount=19 WHERE service_id=$parent");
    test_assert_same(false, $review($hostingInvoice));
    test_assert_true(str_contains($invoicePage($hostingInvoice), 'dashboard for available payment options'));
    test_assert_same('https://fixture.invalid/review', $startSite());
    $pdo->exec("UPDATE subscriptions SET interval_count=2 WHERE service_id=$parent");
    $held($hostingInvoice);
    $pdo->exec("UPDATE subscriptions SET interval_count=1 WHERE service_id=$parent");
    test_assert_same([['POST', $hostingInvoice, 1900]], $calls);
    echo "[PASS] Initial Builder terms hold a different rate or period before opening or reusing a checkout\n";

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

    test_assert_same(false, $review($legacyInvoice));
    test_assert_same(false, $review($invoice));
    $pdo->exec("UPDATE services SET purchased_mailbox_slots=2 WHERE id=$service");
    $held($invoice);
    test_assert_true(str_contains($invoicePage($invoice), 'Check the renewal terms with support before paying.'));
    test_assert_true(!str_contains($invoicePage($legacyInvoice), 'Check the renewal terms'));
    // Same total, valid arithmetic, different seats and unit price.
    $pdo->exec("UPDATE services SET purchased_mailbox_slots=1 WHERE id=$service;
        UPDATE subscriptions SET billing_quantity=1,billing_unit_amount=12.51 WHERE service_id=$service");
    $held($invoice);
    $pdo->exec("UPDATE services SET purchased_mailbox_slots=3 WHERE id=$service;
        UPDATE subscriptions SET billing_quantity=3,billing_unit_amount=4.17 WHERE service_id=$service");
    test_assert_same(false, $review($invoice));
    test_assert_same('https://fixture.invalid/review', $checkout->startStripeCheckoutForCustomer(1, $invoice, 2));
    test_assert_same([['POST', $hostingInvoice, 1900], ['POST', $invoice, 1251]], $calls);
    echo "[PASS] Inbox checkout uses the saved seats and unit rate, independent of today's catalog\n";

    // Signed fixture messages enter the real settlement service. No Stripe call,
    // mailbox server, notification delivery, or provisioning worker is involved.
    $deliver = static function (string $type, string $paymentStatus) use ($app, $invoice): void {
        $payload = json_encode(['type'=>$type,'livemode'=>false,'data'=>['object'=>[
            'id'=>'cs_fixture_inbox_purchase_' . $invoice,'object'=>'checkout.session','mode'=>'payment',
            'status'=>'complete','payment_status'=>$paymentStatus,'amount_total'=>1251,'currency'=>'usd',
            'client_reference_id'=>(string) $invoice,
            'metadata'=>['invoice_id'=>(string) $invoice,'customer_id'=>'1'],
        ]]], JSON_THROW_ON_ERROR);
        $time = time();
        $app->billing()->handleStripeWebhook($payload, 't=' . $time . ',v1='
            . hash_hmac('sha256', $time . '.' . $payload, 'whsec_fixture_recurring_price'));
    };
    $jobs = static fn(): int => (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn();
    $invoiceStatus = static fn(): string => (string) $pdo->query("SELECT status FROM invoices WHERE id=$invoice")->fetchColumn();
    $payments = static fn(): array => $pdo->query("SELECT amount FROM payments WHERE invoice_id=$invoice")->fetchAll(PDO::FETCH_COLUMN);
    $paidService = static fn(): array => $pdo->query("SELECT status,billing_status,purchased_mailbox_slots FROM services WHERE id=$service")->fetch(PDO::FETCH_ASSOC);
    $pdo->exec("INSERT INTO domains(customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
        VALUES(1,$parent,'purchased-inboxes.invalid',1,'active',NOW(),NOW())");
    $mailboxInput = ['local_part'=>'not-yet','password'=>'fixture-password-only'];
    $attemptMailbox = static fn(): int => $app->email()->createMailbox(1, $service, $mailboxInput, 2);
    test_assert_throws($attemptMailbox, RuntimeException::class, 'Wait until the service is active');
    $beforeJobs = $jobs();
    $beforeService = $paidService();
    $beforeInvoice = $invoiceStatus();
    test_assert_same('unpaid', $beforeInvoice);
    $deliver('checkout.session.completed', 'unpaid');
    $deliver('checkout.session.async_payment_failed', 'unpaid');
    test_assert_same($beforeInvoice, $invoiceStatus());
    test_assert_same($beforeService, $paidService());
    test_assert_same($beforeJobs, $jobs());
    test_assert_same([], $payments());

    $deliver('checkout.session.async_payment_succeeded', 'paid');
    $deliver('checkout.session.completed', 'unpaid');
    $deliver('checkout.session.completed', 'paid');
    $deliver('checkout.session.async_payment_succeeded', 'paid');
    test_assert_same('paid', $invoiceStatus());
    test_assert_same(['12.51'], $payments());
    test_assert_same($beforeJobs + 1, $jobs());
    $settled = $paidService();
    test_assert_same('queued', $settled['status']);
    test_assert_same('current', $settled['billing_status']);
    test_assert_same(3, (int) $settled['purchased_mailbox_slots']);
    test_assert_throws($attemptMailbox, RuntimeException::class, 'Wait until the service is active');
    test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM mailboxes WHERE service_id=$service")->fetchColumn());
    test_assert_same(false, $app->hostingRuntime()->capabilities()->supports('provision'));
    echo "[PASS] Delayed paid confirmation reserves three purchased inboxes and queues fulfillment once; unpaid and reordered deliveries cannot activate mail.\n";

    $dueDate = static function (string $date) use ($pdo, $service): void {
        $pdo->prepare('UPDATE subscriptions SET next_invoice_at=? WHERE service_id=?')->execute([$date, $service]);
    };
    $spawn = static function () use ($database, &$children): int {
        $child = proc_open([PHP_BINARY,__FILE__,'--sweep-worker',$database],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        test_assert_true(is_resource($child), 'Cannot start a disposable renewal worker.');
        foreach ($pipes as $pipe) { stream_set_timeout($pipe,15); }
        $children[] = [$child,$pipes];
        test_assert_same("SELECTED\n",fgets($pipes[1]),'Both workers must observe the due subscription before either can write.');
        return array_key_last($children);
    };
    $resume = static function (array $selected) use (&$children): void {
        foreach ($selected as $i) { fwrite($children[$i][1][0],"CONTINUE\n"); }
        foreach ($selected as $i) {
            [$child,$pipes] = $children[$i];
            $output = fgets($pipes[1]); $error = stream_get_contents($pipes[2]);
            foreach ($pipes as $pipe) { fclose($pipe); }
            $status = proc_close($child);
            unset($children[$i]);
            test_assert_same(0,$status,(string)$error);
            test_assert_same("DONE\n",$output);
        }
    };
    $dueDate('2000-01-01 00:00:00');
    $beforeStale = catalog_counts($pdo);
    $stale = $spawn();
    $dueDate('2099-01-01 00:00:00');
    $resume([$stale]);
    test_assert_same($beforeStale, catalog_counts($pdo));

    $dueDate('2000-01-01 00:00:00');
    $pdo->exec("CREATE TRIGGER reject_late_renewal_notice BEFORE INSERT ON notifications FOR EACH ROW
        BEGIN IF NEW.event_type='billing.renewal_invoice_created' THEN SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT='Synthetic renewal rollback'; END IF; END");
    $renewalFailure = null;
    try {
        $app->billing()->handleRenewalSweep([]);
    } catch (RuntimeException $error) {
        $renewalFailure = $error;
    } finally { $pdo->exec('DROP TRIGGER reject_late_renewal_notice'); }
    test_assert_true($renewalFailure instanceof RuntimeException, 'The sweep must report the failed renewal.');
    test_assert_true(str_contains($renewalFailure->getMessage(),'standard renewals require review: 1 (first service #' . $service . ')'));
    test_assert_true(!str_contains($renewalFailure->getMessage(),'Synthetic renewal rollback'));
    $triggerFailure = $renewalFailure->getPrevious();
    test_assert_true($triggerFailure instanceof PDOException && str_contains($triggerFailure->getMessage(),'Synthetic renewal rollback'));
    test_assert_same($beforeStale, catalog_counts($pdo));
    test_assert_same('current', $pdo->query("SELECT billing_status FROM services WHERE id=$service")->fetchColumn());
    echo "[PASS] A stale due selection and a late renewal notification error leave customer billing unchanged\n";

    $first = $spawn();
    $second = $spawn();
    $resume([$first,$second]);
    $once = catalog_counts($pdo);
    $app->billing()->handleRenewalSweep([]);
    test_assert_same($once,catalog_counts($pdo));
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
    echo "[PASS] Two simultaneous sweeps produce one renewal at the frozen 3 × 4.17 terms and replay adds nothing\n";
    $renewal = (int) $line['invoice_id'];
    catalog_identity($app, 2);
    $response = $router->dispatch(new Request('GET','/billing/invoices/'.$renewal,[],[],'',[]),$app);
    $body = (new ReflectionProperty(Response::class,'body'))->getValue($response);
    test_assert_same(200,(new ReflectionProperty(Response::class,'status'))->getValue($response));
    test_assert_true(str_contains($body,'Invoice #'.$renewal));
    test_assert_true(str_contains($body,'12.51 USD') && str_contains($body,'3 × $4.17 per inbox/month'));
    test_assert_true(str_contains($body,'Unpaid'));
    test_assert_true(!str_contains($body,'99.99'));
    echo "[PASS] Real customer invoice route shows the exact saved unpaid renewal and original inbox price\n";
    // The invoice was correct when issued. Reconcile again when the
    // customer pays, including after a session has already been saved.
    test_assert_same(false, $review($renewal));
    $pdo->exec("UPDATE services SET purchased_mailbox_slots=2 WHERE id=$service");
    $held($renewal);
    $paused = $invoicePage($renewal);
    test_assert_true(str_contains($paused, 'Check the renewal terms with support before paying.'));
    test_assert_true(str_contains($paused, 'confirm the quantity and monthly rate for this renewal'));
    test_assert_true(!str_contains($paused, 'dashboard for available payment options'));
    test_assert_true(!str_contains($invoicePage($invoice), 'Check the renewal terms'));
    $pdo->exec("UPDATE services SET purchased_mailbox_slots=3 WHERE id=$service");
    test_assert_same(false, $review($renewal));
    test_assert_same('https://fixture.invalid/review', $checkout->startStripeCheckoutForCustomer(1, $renewal, 2));
    test_assert_same(['POST', $renewal, 1251], $calls[array_key_last($calls)]);

    // The same total for a different quantity is not the same purchase.
    $pdo->exec("UPDATE invoices SET status='overdue' WHERE id=$renewal;
        UPDATE subscriptions SET billing_quantity=1,billing_unit_amount=12.51 WHERE service_id=$service;
        UPDATE services SET purchased_mailbox_slots=1 WHERE id=$service");
    $held($renewal);
    $pdo->exec("UPDATE subscriptions SET billing_quantity=3,billing_unit_amount=4.17 WHERE service_id=$service;
        UPDATE services SET purchased_mailbox_slots=3 WHERE id=$service");
    test_assert_same(false, $review($renewal));
    echo "[PASS] An inbox renewal rechecks quantity and rate before checkout and reuse, preserving paid history\n";

    $firstDetails=$router->dispatch(new Request('GET','/billing/invoices/'.$invoice,[],[],'',[]),$app);
    $firstBody=(new ReflectionProperty(Response::class,'body'))->getValue($firstDetails);
    test_assert_same(200,(new ReflectionProperty(Response::class,'status'))->getValue($firstDetails));
    test_assert_true(str_contains($firstBody,'Service after first payment'));
    test_assert_true(str_contains($firstBody,'href="/services/'.$service.'"') && str_contains($firstBody,'access is not confirmed yet'));
    test_assert_true(!str_contains($firstBody,'<form'));
    echo "[PASS] The settled initial inbox invoice opens its own queued service without another checkout or setup claim\n";
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at)
        VALUES(2,'Synthetic unrelated owner','unrelated@example.invalid',NOW(),NOW());
        INSERT INTO services(customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        VALUES(2,$hosting,'Synthetic unrelated hosting','website_hosting','active','paid',NOW(),NOW())");
    $unrelated = (int)$pdo->lastInsertId();
    $pdo->exec("UPDATE services SET parent_service_id=$unrelated WHERE id=$service");
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        test_assert_same(null,$app->services()->forCustomer(1,$service),'A mailbox add-on with an unrelated domain authority is not an owned workspace.');
        $other = $app->services()->forCustomer(2,$unrelated);
        test_assert_true(is_array($other));
        test_assert_true(!in_array($service,array_map('intval',array_column($other['child_services'],'id')),true),
            'A similarly malformed child will not be represented as belonging to the website owner.');
    } finally { $pdo->rollBack(); }
    $pdo->exec("UPDATE services SET parent_service_id=$parent WHERE id=$service");
    test_assert_same($parent,(int)$app->services()->forCustomer(1,$service)['parent_service']['id']);
    $seedDomain = $pdo->prepare("INSERT INTO domains(customer_id,service_id,domain_name,status,created_at,updated_at) VALUES(?,?,?,'dns_ready',NOW(),NOW())");
    $seedZone = $pdo->prepare("INSERT INTO dns_zones(customer_id,service_id,domain_id,zone_name,status,created_at,updated_at) VALUES(?,?,?,?,'active',NOW(),NOW())");
    $seedRecord = $pdo->prepare("INSERT INTO dns_records(zone_id,type,host,value,ttl,created_at,updated_at) VALUES(?,'TXT','@',?,300,NOW(),NOW())");
    $seedCert = $pdo->prepare("INSERT INTO certificates(service_id,domain_id,common_name,status,created_at,updated_at) VALUES(?,?,?,'active',NOW(),NOW())");
    foreach ([1=>'owner-fixture.invalid',2=>'unrelated-fixture.invalid'] as $owner=>$host) {
        $seedDomain->execute([$owner,$parent,$host]);
        $domainId = (int)$pdo->lastInsertId();
        $seedZone->execute([$owner,$parent,$domainId,$host]);
        $seedRecord->execute([(int)$pdo->lastInsertId(),$host]);
        $seedCert->execute([$parent,$domainId,$host]);
    }
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        $linked = $app->services()->forCustomer(1,$service);
        foreach ([$linked, $linked['parent_service']] as $projection) {
            foreach (['domains'=>'domain_name','dns_records'=>'zone_name','certificates'=>'domain_name'] as $bucket=>$field) {
                test_assert_same(['owner-fixture.invalid'],array_values(array_filter(array_column($projection[$bucket],$field), static fn (string $host): bool => str_ends_with($host,'-fixture.invalid'))));
            }
        }
    } finally { $pdo->rollBack(); }
    echo "[PASS] Read-only customer service projection requires a same-owner hosting parent and omits unrelated children.\n";

} finally {
    foreach ($children as [$child,$pipes]) {
        if (is_resource($child)) {
            proc_terminate($child);
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            proc_close($child);
        }
    }
    $_SESSION = $previous;
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE ' . chr(96) . $database . chr(96));
}
echo "Passed: 5; Failed: 0\n";
