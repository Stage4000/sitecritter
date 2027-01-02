<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Controllers\WebhookController;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');

function settlement_app(string $dsn, string $user, string $password): Application
{
    return new Application(['url' => 'https://fixture.invalid', 'db' => ['dsn' => $dsn, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'stripe' => ['webhook_secret' => 'whsec_disposable_settlement'], 'notifications' => ['email_transport' => 'log']]);
}

function settlement_checkout_object(string $id, string $url, int $invoice, int $customer, int $amount): array
{
    return ['id'=>$id,'url'=>$url,'object'=>'checkout.session','mode'=>'payment','status'=>'open','payment_status'=>'unpaid',
        'metadata'=>['invoice_id'=>(string)$invoice,'customer_id'=>(string)$customer],'currency'=>'usd','amount_total'=>$amount];
}

function settlement_deliver(Application $app, int $invoiceId, int $customerId, int $amount = 9000, string $currency = 'usd',
    ?string $reference = null, string $type = 'checkout.session.completed', bool $validSignature = true
): void
{
    $request=settlement_request($invoiceId,$customerId,$amount,$currency,$reference,$type,$validSignature);
    $app->billing()->handleStripeWebhook($request->rawBody(), (string)$request->header('Stripe-Signature'));
}

if (($argv[1] ?? '') === '--order-email-addon') {
    $input = json_decode((string) stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    if (!is_string($input['database'] ?? null)
        || preg_match('/\Asitecritter_settlement_test_[a-f0-9]{16}\z/D', $input['database']) !== 1
        || !is_int($input['plan'] ?? null) || $input['plan'] < 1 || !is_int($input['parent'] ?? null) || $input['parent'] < 1) {
        exit(2);
    }
    $app = settlement_app($dsn . ';dbname=' . $input['database'], $user, $password);
    $pdo = $app->db()->pdo();
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=8');
    echo 'READY ' . $pdo->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n";
    flush();
    try {
        $invoice = $app->billing()->createOrderWithInboxQuantity(1, $input['plan'], null, $input['parent'], '2');
        echo 'ORDERED ' . $invoice;
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'The selected website hosting service must be active before adding business email.') {
            throw $error;
        }
        echo 'HELD';
    }
    exit(0);
}

function settlement_overdue_transition(Application $app, int $invoice): void
{
    // Execute the real transition on an invoice ID already observed by a sweep.
    // This fixes the timing of selection without any application test hooks.
    $billing = $app->billing();
    (new ReflectionMethod($billing, 'markOneInvoiceOverdue'))->invoke($billing, $app->db()->pdo(), 'mysql', $invoice);
}

if (($argv[1] ?? '') === '--collections-worker') {
    $input = json_decode((string) stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $app = settlement_app($input['dsn'], $user, $password);
    $pdo = $app->db()->pdo();
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=5');
    echo 'READY ' . $pdo->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n";
    fflush(STDOUT);
    try {
        settlement_overdue_transition($app, $input['invoice']);
        echo "DONE\n";
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) !== 1020 || $pdo->inTransaction()) { throw $error; }
        echo "RETRY\n";
    }
    exit(0);
}

if (($argv[1] ?? '') === '--worker') {
    $input = json_decode((string) stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $app = settlement_app($input['dsn'], $user, $password);
    $pdo = $app->db()->pdo();
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=' . (($input['signal'] ?? false) ? '5' : '1'));
    if ($input['signal'] ?? false) {
        echo 'READY ' . $pdo->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n";
        fflush(STDOUT);
    }
    try {
        settlement_deliver($app, $input['invoice'], $input['customer']);
        echo "SETTLED\n";
    } catch (PDOException $error) {
        // MariaDB 11.8 enables snapshot isolation by default. Error 1020
        // aborts the whole transaction; model a later signed webhook delivery
        // rather than acknowledging that failed delivery as settled.
        if (($input['signal'] ?? false) && ($error->errorInfo[1] ?? null) === 1020) {
            test_assert_same(false, $pdo->inTransaction());
            echo "RETRY\n";
            exit(0);
        }
        if (($error->errorInfo[1] ?? null) !== 1205) { throw $error; }
        test_assert_same(false, $pdo->inTransaction());
        echo "LOCKED\n";
    }
    exit(0);
}

function settlement_worker(string $dsn, int $invoice, int $customer): string
{
    $process = proc_open([PHP_BINARY, __FILE__, '--worker'], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
    test_assert_true(is_resource($process));
    fwrite($pipes[0], json_encode(compact('dsn', 'invoice', 'customer'), JSON_THROW_ON_ERROR)); fclose($pipes[0]);
    stream_set_timeout($pipes[1], 10); stream_set_timeout($pipes[2], 10);
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    $timeout = stream_get_meta_data($pipes[1])['timed_out'];
    fclose($pipes[1]); fclose($pipes[2]);
    if ($timeout) { proc_terminate($process); }
    test_assert_same(0, proc_close($process), 'Synthetic settlement worker failed: ' . $error);
    return trim($output);
}

function settlement_renewal(PDO $pdo, int $service, int $customer): int
{
    $pdo->exec("INSERT INTO orders(customer_id,order_type,status,total_amount,currency,created_at,updated_at) VALUES($customer,'renewal','unpaid',90,'USD',NOW(),NOW())");
    $order = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO order_items(order_id,service_id,description,unit_amount,quantity,total_amount,created_at) VALUES($order,$service,'Synthetic renewal',90,1,90,NOW());
        INSERT INTO invoices(customer_id,order_id,status,total_amount,currency,due_at,created_at,updated_at) VALUES($customer,$order,'overdue',90,'USD',NOW(),NOW(),NOW())");
    return (int) $pdo->lastInsertId();
}

function settlement_suspended_service(PDO $pdo, string $type = 'email_service', bool $builder = false): int
{
    $statement = $pdo->prepare("INSERT INTO services(customer_id,plan_id,name,service_type,status,billing_status,suspension_reason,created_at,updated_at)
        VALUES(1,1,'Synthetic suspended service',:type,'suspended','overdue','Automatic billing suspension for overdue invoice.',NOW(),NOW())");
    $statement->execute(['type' => $type]);
    $id = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO subscriptions(customer_id,service_id,status,billing_interval,interval_count,current_amount,currency,current_period_ends_at,created_at,updated_at)
        VALUES(1,$id,'past_due','month',1,90,'USD','2099-01-01 00:00:00',NOW(),NOW())");
    if ($builder) {
        $pdo->exec("UPDATE plans SET builder_enabled=1 WHERE id=1;
            INSERT INTO websites(service_id,name,site_path,builder_enrolled,created_at,updated_at) VALUES($id,'Synthetic builder','/unused/synthetic-builder',1,NOW(),NOW())");
    }
    return $id;
}

function settlement_reactivation_jobs(PDO $pdo, int $service): array
{
    $query = $pdo->prepare("SELECT * FROM jobs WHERE type='service.reactivate' AND CAST(JSON_EXTRACT(payload_json,'$.service_id') AS UNSIGNED)=:service");
    $query->execute(['service' => $service]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function settlement_request(int $invoiceId, int $customerId, int $amount = 9000, string $currency = 'usd',
    ?string $reference = null, string $type = 'checkout.session.completed', bool $validSignature = true
): Request
{
    $payload = json_encode(['type' => $type, 'data' => ['object' => [
        'id' => $reference ?? ('cs_disposable_invoice_' . $invoiceId), 'object' => 'checkout.session', 'mode' => 'payment',
        'status' => 'complete', 'payment_status' => $type === 'checkout.session.async_payment_failed' ? 'unpaid' : 'paid',
        'amount_total' => $amount, 'currency' => $currency,
        'client_reference_id' => (string) $invoiceId,
        'metadata' => ['invoice_id' => (string) $invoiceId, 'customer_id' => (string) $customerId],
    ]]], JSON_THROW_ON_ERROR);
    $time = time();
    $signature = 't=' . $time . ',v1=' . hash_hmac('sha256', $time . '.' . $payload, $validSignature ? 'whsec_disposable_settlement' : 'whsec_invalid');
    return new Request('POST','/webhooks/stripe',[],[],$payload,['HTTP_STRIPE_SIGNATURE'=>$signature]);
}

final class SettlementCommitFault extends PDO
{
    public string $nextCommit = '';
    public bool $rejectNextBegin = false;

    public function beginTransaction(): bool
    {
        if ($this->rejectNextBegin) {
            $this->rejectNextBegin = false;
            return false;
        }
        return parent::beginTransaction();
    }

    public function commit(): bool
    {
        $fault = $this->nextCommit;
        $this->nextCommit = '';
        if ($fault === 'before') { return false; }
        $committed = parent::commit();
        return $fault === 'after' ? false : $committed;
    }
}

function settlement_webhook_status(WebhookController $webhook, Request $request): int
{
    $response = $webhook->stripe($request);
    return (new ReflectionProperty(Response::class, 'status'))->getValue($response);
}

$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_settlement_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
try {
    $fixtureDsn = $dsn . ';dbname=' . $database;
    $app = settlement_app($fixtureDsn, $user, $password);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES (1,'Synthetic one','one@example.invalid',NOW(),NOW()),(2,'Synthetic two','two@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES(1,1,'Synthetic plan',90,'USD',NOW(),NOW())");
    foreach ([1, 2] as $id) {
        $pdo->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES($id,$id,1,'Synthetic site','website_hosting','active','overdue',NOW(),NOW());
            INSERT INTO orders(id,customer_id,order_type,status,total_amount,currency,created_at,updated_at) VALUES($id,$id,'renewal','unpaid',90,'USD',NOW(),NOW());
            INSERT INTO order_items(order_id,service_id,description,unit_amount,quantity,total_amount,created_at) VALUES($id,$id,'Synthetic renewal',90,1,90,NOW());
            INSERT INTO invoices(id,customer_id,order_id,status,total_amount,currency,due_at,created_at,updated_at) VALUES($id,$id,$id,'overdue',90,'USD',NOW(),NOW(),NOW());
            INSERT INTO subscriptions(customer_id,service_id,status,billing_interval,interval_count,current_amount,currency,current_period_ends_at,created_at,updated_at) VALUES($id,$id,'past_due','month',1,90,'USD','2099-01-01 00:00:00',NOW(),NOW())");
    }
    $pdo->exec("UPDATE services SET service_type='email_service',status='suspended',suspension_reason='Automatic billing suspension for overdue invoice #1.' WHERE id=1");
    $failedType = 'checkout.session.async_payment_failed';
    $expectedSession = 'cs_disposable_invoice_1';
    $pdo->exec("INSERT INTO invoice_stripe_checkout_attempts
        (invoice_id,customer_id,attempt_key,fingerprint,started_epoch,session_id)
        VALUES (1,1,REPEAT('a',32),REPEAT('b',64),UNIX_TIMESTAMP(),'cs_disposable_invoice_1')");
    $failureReceipts = static fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM invoice_stripe_failure_receipts')->fetchColumn();
    $failureAudits = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='billing.stripe_checkout_failed'")->fetchColumn();
    test_assert_throws(static fn () => settlement_deliver($app,1,1,type:$failedType,validSignature:false), RuntimeException::class);
    settlement_deliver($app, 1, 2, reference:$expectedSession, type:$failedType);
    settlement_deliver($app, 1, 1, amount:8999, reference:$expectedSession, type:$failedType);
    settlement_deliver($app, 1, 1, reference:'cs_Disposable_invoice_1', type:$failedType);
    test_assert_same(0, $failureReceipts());
    $pdo->exec("CREATE TRIGGER reject_failure_audit BEFORE INSERT ON audit_logs
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit storage failure'");
    try {
        test_assert_throws(static fn () => settlement_deliver($app,1,1,type:$failedType), PDOException::class);
        test_assert_same(0, $failureReceipts());
    } finally {
        $pdo->exec('DROP TRIGGER reject_failure_audit');
    }
    settlement_deliver($app,1,1,type:$failedType);
    settlement_deliver($app,1,1,type:$failedType);
    test_assert_same(1, $failureReceipts());
    test_assert_same(1, $failureAudits());
    test_assert_same('overdue', $pdo->query('SELECT status FROM invoices WHERE id=1')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    test_assert_same(0, count(settlement_reactivation_jobs($pdo, 1)));
    echo "[PASS] Signed delayed failures bind exact attempts, roll back with audit errors, and never settle\n";
    $locker = new PDO($fixtureDsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $locker->beginTransaction();
    $locker->query('SELECT id FROM invoices WHERE id=1 FOR UPDATE')->fetchColumn();
    test_assert_same('LOCKED', settlement_worker($fixtureDsn, 1, 1));
    test_assert_same('SETTLED', settlement_worker($fixtureDsn, 2, 2));
    test_assert_same('overdue', $pdo->query('SELECT status FROM invoices WHERE id=1')->fetchColumn());
    $locker->rollBack();
    echo "[PASS] Held invoice excludes settlement while another tenant settles independently\n";
    $pdo->exec("INSERT INTO invoice_stripe_checkout_attempts
        (invoice_id,customer_id,attempt_key,fingerprint,started_epoch,session_id)
        VALUES (2,2,REPEAT('c',32),REPEAT('d',64),UNIX_TIMESTAMP(),'cs_disposable_invoice_2')");
    settlement_deliver($app,2,2,type:$failedType);
    test_assert_same(1, $failureReceipts());
    test_assert_same(1, $failureAudits());
    test_assert_same('paid', $pdo->query('SELECT status FROM invoices WHERE id=2')->fetchColumn());


    // Park both actual signed deliveries at the locked invoice, then release
    // them together. A pre-transaction paid-status read would let both fulfill.
    $locker->beginTransaction();
    $locker->query('SELECT id FROM invoices WHERE id=1 FOR UPDATE')->fetchColumn();
    $competing = [];
    try {
        foreach ([1, 2] as $attempt) {
            $process = proc_open([PHP_BINARY, __FILE__, '--worker'], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
            test_assert_true(is_resource($process));
            $competing[] = [$process, $pipes];
            fwrite($pipes[0], json_encode(['dsn' => $fixtureDsn, 'invoice' => 1, 'customer' => 1, 'signal' => true], JSON_THROW_ON_ERROR)); fclose($pipes[0]);
            stream_set_timeout($pipes[1], 5); stream_set_timeout($pipes[2], 5);
            $ready = fgets($pipes[1]);
            test_assert_true(is_string($ready) && preg_match('/^READY ([0-9]+)\n$/D', $ready, $match) === 1);
            $connection = (int) $match[1];
            $deadline = microtime(true) + 3;
            do {
                // Read only the known synthetic child connection on this
                // explicitly opted-in disposable MariaDB server.
                // PROCESSLIST has a different snapshot from INNODB_TRX. Observe
                // the known one-row invoice statement while the parent owns its
                // record lock, rather than relying on a cached transaction list.
                $query = $server->prepare('SELECT COMMAND,STATE,INFO,TIME_MS FROM information_schema.PROCESSLIST WHERE ID=:id AND DB=:database');
                $query->execute(['id' => $connection, 'database' => $database]);
                $observed = $query->fetch(PDO::FETCH_ASSOC);
                $query->closeCursor();
                $sql = is_array($observed) ? (string) ($observed['INFO'] ?? '') : '';
                $invoiceStatement = (str_starts_with(ltrim($sql), 'SELECT i.*') && str_contains($sql, 'FOR UPDATE'))
                    || str_starts_with(ltrim($sql), 'UPDATE invoices SET status');
                $waiting = is_array($observed) && $observed['COMMAND'] === 'Query'
                    && (float) $observed['TIME_MS'] >= 50 && $invoiceStatement;
                if (!$waiting) { usleep(20000); }
            } while (!$waiting && microtime(true) < $deadline);
            test_assert_true($waiting, 'Synthetic delivery did not reach the invoice lock: ' . json_encode($observed));
        }
        $locker->rollBack();
        foreach ($competing as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
            test_assert_same("SETTLED\n", $output, 'Concurrent settlement failed: ' . $error);
            fclose($pipes[1]); fclose($pipes[2]);
            test_assert_same(0, proc_close($process), $error);
        }
    } finally {
        if ($locker->inTransaction()) { $locker->rollBack(); }
        foreach ($competing as [$process, $pipes]) {
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            if (is_resource($process)) { proc_terminate($process); proc_close($process); }
        }
    }
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=1')->fetchColumn());
    test_assert_same('2099-02-01 00:00:00', $pdo->query('SELECT current_period_ends_at FROM subscriptions WHERE service_id=1')->fetchColumn());
    test_assert_count(1, settlement_reactivation_jobs($pdo, 1));
    test_assert_same('reactivating', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
    echo "[PASS] Two simultaneous signed deliveries record one payment and advance the subscription once\n";

    test_assert_same('SETTLED', settlement_worker($fixtureDsn, 1, 1));
    test_assert_same('SETTLED', settlement_worker($fixtureDsn, 1, 1));
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=1')->fetchColumn());
    test_assert_same('2099-02-01 00:00:00', $pdo->query('SELECT current_period_ends_at FROM subscriptions WHERE service_id=1')->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE customer_id=1 AND event_type='billing.invoice_paid'")->fetchColumn());
    echo "[PASS] Retry after lock release settles once; duplicate cannot extend the period or duplicate notices\n";

    $alertCount = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM operator_alerts WHERE source='billing_stripe_reconciliation'")->fetchColumn();
    $evidence = static fn (): array => $pdo->query("SELECT entity_id,context_json FROM audit_logs
        WHERE action='billing.stripe_additional_payment' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    test_assert_same(0, $alertCount(), 'Repeated delivery of the settled session is not a second payment.');
    test_assert_same([], $evidence());

    $additional = 'cs_disposable_extra_payment_A';
    foreach ([
        static fn () => settlement_deliver($app, 1, 2, reference: $additional),
        static fn () => settlement_deliver($app, 1, 1, amount: 8999, reference: $additional),
        static fn () => settlement_deliver($app, 1, 1, currency: 'eur', reference: $additional),
        static fn () => settlement_deliver($app, 1, 1, reference: $additional, validSignature: false),
    ] as $mismatchedDelivery) {
        test_assert_throws($mismatchedDelivery, RuntimeException::class);
    }
    test_assert_same(0, $alertCount());
    test_assert_same([], $evidence());
    echo "[PASS] Bad signature, tenant, amount or currency cannot record duplicate-payment evidence\n";

    $fault = new SettlementCommitFault($fixtureDsn,$user,$password,[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
    $faultDb = new class($fault) extends Database {
        public function __construct(private readonly PDO $connection) { parent::__construct([]); }
        public function pdo(): PDO { return $this->connection; }
    };
    $faultApp = new class($faultDb) extends Application {
        public function __construct(private readonly Database $connection) {
            parent::__construct(['url'=>'https://fixture.invalid',
                'stripe'=>['webhook_secret'=>'whsec_disposable_settlement'], 'notifications'=>['email_transport'=>'log']]);
        }
        public function db(): Database { return $this->connection; }
    };
    $webhook = new WebhookController($faultApp);
    test_assert_same(400, settlement_webhook_status($webhook, settlement_request(1,1,validSignature:false)));
    $pdo->exec("CREATE TRIGGER reject_reconciliation_audit BEFORE INSERT ON audit_logs
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit storage failure'");
    test_assert_throws(static fn () => settlement_deliver($app, 1, 1, reference: $additional), PDOException::class);
    test_assert_same(503, settlement_webhook_status($webhook, settlement_request(1,1,reference:$additional)));
    test_assert_same(0, $alertCount(), 'An alert without durable audit evidence must roll back.');
    $pdo->exec('DROP TRIGGER reject_reconciliation_audit');

    $fault->nextCommit = 'before';
    test_assert_same(503, settlement_webhook_status($webhook, settlement_request(1,1,reference:$additional)));
    test_assert_same(false, $fault->inTransaction());
    test_assert_same(0, $alertCount());
    test_assert_same([], $evidence());

    $fault->nextCommit = 'after';
    test_assert_same(503, settlement_webhook_status($webhook, settlement_request(1,1,reference:$additional)));
    test_assert_same(false, $fault->inTransaction());
    test_assert_same(1, $alertCount());
    test_assert_same(200, settlement_webhook_status($webhook, settlement_request(1,1,reference:$additional)));
    settlement_deliver($app, 1, 1, reference: $additional, type: 'checkout.session.async_payment_succeeded');
    test_assert_same(1, $alertCount());
    $entries = $evidence();
    test_assert_count(1, $entries);
    test_assert_same(1, (int) $entries[0]['entity_id']);
    $context = json_decode($entries[0]['context_json'], true, 512, JSON_THROW_ON_ERROR);
    $alert = $pdo->query("SELECT id,status,context_json FROM operator_alerts WHERE source='billing_stripe_reconciliation'")->fetch(PDO::FETCH_ASSOC);
    test_assert_same('open', $alert['status']);
    test_assert_same([], json_decode($alert['context_json'], true, 512, JSON_THROW_ON_ERROR));
    test_assert_same([
        'operator_alert_id' => (int) $alert['id'],
        'settled_session' => 'cs_disposable_invoice_1',
        'additional_session' => $additional,
        'amount_minor' => 9000,
        'currency' => 'usd',
    ], $context);

    $alertId = (int) $alert['id'];
    $recorded = App\Services\StripeReconciliationEvidence::forAlert($pdo, $alertId);
    test_assert_same($additional, $recorded['additional'] ?? null);
    test_assert_same('cs_disposable_invoice_1', $recorded['settled'] ?? null);
    $pdo->beginTransaction();
    try {
        $manual = $pdo->prepare("INSERT INTO payments(invoice_id,amount,gateway,reference,paid_at,created_at) VALUES(1,90.00,'manual',?,NOW(),NOW())");
        $manual->execute([strtolower($additional)]);
        test_assert_same($additional, App\Services\StripeReconciliationEvidence::forAlert($pdo, $alertId)['additional'] ?? null);
        $manual->execute([$additional]);
        test_assert_same(null, App\Services\StripeReconciliationEvidence::forAlert($pdo, $alertId));
    } finally {
        $pdo->rollBack();
    }
    echo "[PASS] Alert detail confirms exact local payment evidence and keeps case-distinct references separate\n";

    // A case-distinct provider ID is not collapsed by MariaDB's default collation.
    settlement_deliver($app, 1, 1, reference: 'cs_disposable_extra_payment_a');
    test_assert_same(2, $alertCount());
    test_assert_count(2, $evidence());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=1')->fetchColumn());
    test_assert_same('2099-02-01 00:00:00', $pdo->query('SELECT current_period_ends_at FROM subscriptions WHERE service_id=1')->fetchColumn());
    test_assert_count(1, settlement_reactivation_jobs($pdo, 1));
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE customer_id=1 AND event_type='billing.invoice_paid'")->fetchColumn());
    echo "[PASS] Additional distinct payments get private evidence and one alert each without fulfilling again\n";

    // Offer admission precedes settlement. Keep settlement on the default
    // unavailable runtime to verify it never requires or executes setup.
    $ordering = new Application($app->config(), new Tests\Support\BuilderOfferRuntime());

    // Exercise the actual purchase -> signed settlement -> durable provisioning
    // queue path. Never run the provisioning or notification worker/provider.
    $invoice = $ordering->billing()->createOrderFromPlan(1, 1, null);
    $fault->rejectNextBegin = true;
    test_assert_same(503, settlement_webhook_status($webhook, settlement_request($invoice,1)));
    test_assert_same(false, $fault->inTransaction());
    test_assert_same('unpaid', $pdo->query('SELECT status FROM invoices WHERE id=' . $invoice)->fetchColumn());
    $fault->nextCommit = 'before';
    test_assert_same(503, settlement_webhook_status($webhook, settlement_request($invoice,1)));
    test_assert_same(false, $fault->inTransaction());
    test_assert_same('unpaid', $pdo->query('SELECT status FROM invoices WHERE id=' . $invoice)->fetchColumn());
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
    $fault->nextCommit = 'after';
    test_assert_same(503, settlement_webhook_status($webhook, settlement_request($invoice,1)));
    test_assert_same(false, $fault->inTransaction());
    test_assert_same('paid', $pdo->query('SELECT status FROM invoices WHERE id=' . $invoice)->fetchColumn());
    test_assert_same(200, settlement_webhook_status($webhook, settlement_request($invoice,1)));
    echo "[PASS] Unconfirmed commits return 503; redelivery settles or reconciles once without sending external effects\n";
    settlement_deliver($app, $invoice, 1);
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
    test_assert_same('queued', $pdo->query('SELECT status FROM services ORDER BY id DESC LIMIT 1')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=' . $invoice)->fetchColumn());
    test_assert_same(false, $app->hostingRuntime()->capabilities()->supports('provision'));
    echo "[PASS] Real purchase and paid confirmation queue exactly one provisioning job; runtime stays disabled\n";

    $retryInvoice = $ordering->billing()->createOrderFromPlan(1, 1, null);
    $jobsBefore = (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
    $pdo->exec("CREATE TRIGGER reject_paid_audit BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action='billing.invoice_paid' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic late settlement failure'; END IF; END");
    test_assert_throws(static fn() => settlement_deliver($app, $retryInvoice, 1), PDOException::class);
    test_assert_same('unpaid', $pdo->query('SELECT status FROM invoices WHERE id=' . $retryInvoice)->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=' . $retryInvoice)->fetchColumn());
    test_assert_same('awaiting_payment', $pdo->query('SELECT status FROM services ORDER BY id DESC LIMIT 1')->fetchColumn());
    test_assert_same($jobsBefore, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    test_assert_same(false, $pdo->inTransaction());
    $pdo->exec('DROP TRIGGER reject_paid_audit');
    settlement_deliver($app, $retryInvoice, 1);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=' . $retryInvoice)->fetchColumn());
    echo "[PASS] Late settlement failure rolls back payment subscription lifecycle and queued notices; retry succeeds\n";

    foreach (['queue', 'late_audit'] as $failure) {
        $service = settlement_suspended_service($pdo, 'website_hosting', true);
        $renewal = settlement_renewal($pdo, $service, 1);
        $condition = $failure === 'queue' ? "NEW.type='service.reactivate'" : "NEW.action='billing.invoice_paid'";
        $table = $failure === 'queue' ? 'jobs' : 'audit_logs';
        $pdo->exec("CREATE TRIGGER reject_reactivation BEFORE INSERT ON $table FOR EACH ROW BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic reactivation handoff failure'; END IF; END");
        test_assert_throws(static fn() => settlement_deliver($app, $renewal, 1), PDOException::class);
        test_assert_same(false, $pdo->inTransaction());
        test_assert_same('overdue', $pdo->query("SELECT status FROM invoices WHERE id=$renewal")->fetchColumn());
        test_assert_same('suspended', $pdo->query("SELECT status FROM services WHERE id=$service")->fetchColumn());
        test_assert_same('2099-01-01 00:00:00', $pdo->query("SELECT current_period_ends_at FROM subscriptions WHERE service_id=$service")->fetchColumn());
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$renewal")->fetchColumn());
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=$service")->fetchColumn());
        test_assert_same([], settlement_reactivation_jobs($pdo, $service));
        $pdo->exec('DROP TRIGGER reject_reactivation');
        // The real signed-delivery process commits and exits. Its queued work
        // must survive independently, without executing a host or mail worker.
        test_assert_same('SETTLED', settlement_worker($fixtureDsn, $renewal, 1));
        test_assert_same('SETTLED', settlement_worker($fixtureDsn, $renewal, 1));
        $jobs = settlement_reactivation_jobs($pdo, $service);
        test_assert_count(1, $jobs);
        test_assert_same('queued', $jobs[0]['status']);
        $payload = json_decode($jobs[0]['payload_json'], true, 512, JSON_THROW_ON_ERROR);
        test_assert_same(['service_id' => $service, 'expected_customer_id' => 1, 'paid_invoice_id' => $renewal], $payload);
        // Reject transferred ownership before the handler can touch files,
        // native adapters, lifecycle state or customer notifications.
        $pdo->exec("UPDATE services SET customer_id=2 WHERE id=$service");
        test_assert_throws(static fn() => $app->operations()->handleReactivate(['id' => (int) $jobs[0]['id'], 'payload' => $payload]), App\Hosting\HostingIntentChanged::class);
        test_assert_same('reactivating', $pdo->query("SELECT status FROM services WHERE id=$service")->fetchColumn());
        $pdo->exec("UPDATE services SET customer_id=1 WHERE id=$service");
    }
    echo "[PASS] Queue and late audit failures roll back renewal and intent; process-exit retries retain exactly one tenant-bound builder job\n";

    $service = settlement_suspended_service($pdo);
    $renewals = [settlement_renewal($pdo, $service, 1), settlement_renewal($pdo, $service, 1)];
    $locker->beginTransaction();
    $locker->query("SELECT id FROM services WHERE id=$service FOR UPDATE")->fetchColumn();
    $competing = [];
    $retryInvoices = [];
    try {
        foreach ($renewals as $renewal) {
            $process = proc_open([PHP_BINARY, __FILE__, '--worker'], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
            test_assert_true(is_resource($process)); $competing[] = [$process, $pipes, $renewal];
            fwrite($pipes[0], json_encode(['dsn' => $fixtureDsn, 'invoice' => $renewal, 'customer' => 1, 'signal' => true], JSON_THROW_ON_ERROR)); fclose($pipes[0]);
            stream_set_timeout($pipes[1], 8); stream_set_timeout($pipes[2], 8);
            $ready = fgets($pipes[1]);
            test_assert_true(is_string($ready) && preg_match('/^READY ([0-9]+)\n$/D', $ready, $match) === 1);
            $deadline = microtime(true) + 3;
            do {
                $query = $server->prepare('SELECT COMMAND,INFO,TIME_MS FROM information_schema.PROCESSLIST WHERE ID=:id AND DB=:database');
                $query->execute(['id' => (int) $match[1], 'database' => $database]);
                $observed = $query->fetch(PDO::FETCH_ASSOC); $query->closeCursor();
                $waiting = is_array($observed) && $observed['COMMAND'] === 'Query' && (float) $observed['TIME_MS'] >= 50
                    && str_starts_with(ltrim((string) $observed['INFO']), 'SELECT oi.service_id') && str_contains((string) $observed['INFO'], 'FOR UPDATE');
                if (!$waiting) { usleep(20000); }
            } while (!$waiting && microtime(true) < $deadline);
            test_assert_true($waiting, 'Synthetic renewal did not reach the shared service lock: ' . json_encode($observed));
        }
        $locker->rollBack();
        foreach ($competing as [$process, $pipes, $renewal]) {
            $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
            test_assert_true(in_array($output, ["SETTLED\n", "RETRY\n"], true), $error);
            fclose($pipes[1]); fclose($pipes[2]); test_assert_same(0, proc_close($process), $error);
            if ($output === "RETRY\n") {
                test_assert_same('overdue', $pdo->query("SELECT status FROM invoices WHERE id=$renewal")->fetchColumn());
                test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$renewal")->fetchColumn());
                test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='billing.invoice_paid' AND entity_id=$renewal")->fetchColumn());
                $retryInvoices[] = $renewal;
            }
        }
    } finally {
        if ($locker->inTransaction()) { $locker->rollBack(); }
        foreach ($competing as [$process, $pipes]) {
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            if (is_resource($process)) { proc_terminate($process); proc_close($process); }
        }
    }
    foreach ($retryInvoices as $renewal) {
        test_assert_same('SETTLED', settlement_worker($fixtureDsn, $renewal, 1));
    }
    test_assert_count(1, settlement_reactivation_jobs($pdo, $service));
    test_assert_same('2099-03-01 00:00:00', $pdo->query("SELECT current_period_ends_at FROM subscriptions WHERE service_id=$service")->fetchColumn());
    foreach ($renewals as $renewal) {
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$renewal")->fetchColumn());
        settlement_deliver($app, $renewal, 1);
    }
    test_assert_count(1, settlement_reactivation_jobs($pdo, $service));
    echo "[PASS] Concurrent paid renewals settle exactly once after retryable snapshot conflicts and queue one reactivation\n";

    foreach (['native', 'manual', 'active'] as $policy) {
        $service = settlement_suspended_service($pdo, $policy === 'native' ? 'website_hosting' : 'email_service');
        if ($policy === 'manual') { $pdo->exec("UPDATE services SET suspension_reason='Staff abuse hold' WHERE id=$service"); }
        if ($policy === 'active') { $pdo->exec("UPDATE services SET status='active' WHERE id=$service"); }
        $renewal = settlement_renewal($pdo, $service, 1);
        settlement_deliver($app, $renewal, 1);
        test_assert_same([], settlement_reactivation_jobs($pdo, $service));
        test_assert_same($policy === 'active' ? 'active' : 'suspended', $pdo->query("SELECT status FROM services WHERE id=$service")->fetchColumn());
        if ($policy === 'native') {
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='billing.reactivation_blocked' AND entity_id=$service")->fetchColumn());
            test_assert_same(false, $app->hostingRuntime()->capabilities()->supports('reactivate'));
        }
    }
    echo "[PASS] Paid renewals preserve native runtime gates manual holds and already-active service state\n";

    foreach (['service', 'subscription', 'duplicate'] as $invalid) {
        $service = settlement_suspended_service($pdo);
        $renewal = settlement_renewal($pdo, $service, 1);
        if ($invalid === 'service') { $pdo->exec("UPDATE services SET customer_id=2 WHERE id=$service"); }
        if ($invalid === 'subscription') { $pdo->exec("UPDATE subscriptions SET customer_id=2 WHERE service_id=$service"); }
        if ($invalid === 'duplicate') {
            $pdo->exec("INSERT INTO order_items(order_id,service_id,description,unit_amount,quantity,total_amount,created_at)
                SELECT order_id,service_id,description,unit_amount,quantity,total_amount,created_at FROM order_items WHERE service_id=$service");
        }
        test_assert_throws(static fn() => settlement_deliver($app, $renewal, 1), RuntimeException::class);
        test_assert_same('overdue', $pdo->query("SELECT status FROM invoices WHERE id=$renewal")->fetchColumn());
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$renewal")->fetchColumn());
        test_assert_same([], settlement_reactivation_jobs($pdo, $service));
    }
    echo "[PASS] Foreign service or subscription and duplicate order links cannot publish payment or reactivation\n";

    $paymentEvidenceCheckout = new \App\Services\BillingService($app,
        new \App\Services\StripeService('synthetic-key', 'whsec_disposable_settlement', static function (): never {
            throw new LogicException('Checkout unexpectedly contacted its synthetic transport.');
        }));
    foreach (['date', 'row', 'order_date', 'order_status'] as $evidence) {
        $service = settlement_suspended_service($pdo);
        $conflictingInvoice = settlement_renewal($pdo, $service, 1);
        if ($evidence === 'date') {
            $pdo->exec("UPDATE invoices SET paid_at=NOW() WHERE id=$conflictingInvoice");
        } elseif ($evidence === 'order_date' || $evidence === 'order_status') {
            $assignment = $evidence === 'order_date' ? 'paid_at=NOW()' : "status='paid'";
            $pdo->exec("UPDATE orders SET $assignment WHERE id=(SELECT order_id FROM invoices WHERE id=$conflictingInvoice)");
        } else {
            $pdo->exec("INSERT INTO payments(invoice_id,amount,gateway,reference,paid_at,created_at)
                VALUES ($conflictingInvoice,90,'stripe','cs_saved_payment_evidence',NOW(),NOW())");
        }
        $invoiceBefore = $pdo->query("SELECT * FROM invoices WHERE id=$conflictingInvoice")->fetch(PDO::FETCH_ASSOC);
        $paymentsBefore = $pdo->query("SELECT * FROM payments WHERE invoice_id=$conflictingInvoice")->fetchAll(PDO::FETCH_ASSOC);
        test_assert_throws(static fn () => $paymentEvidenceCheckout->startStripeCheckoutForCustomer(1,$conflictingInvoice,null),
            RuntimeException::class, 'Check with support before paying again.');
        test_assert_same($invoiceBefore, $pdo->query("SELECT * FROM invoices WHERE id=$conflictingInvoice")->fetch(PDO::FETCH_ASSOC));
        test_assert_same($paymentsBefore, $pdo->query("SELECT * FROM payments WHERE invoice_id=$conflictingInvoice")->fetchAll(PDO::FETCH_ASSOC));
        test_assert_same(0,(int) $pdo->query("SELECT COUNT(*) FROM invoice_stripe_checkout_attempts WHERE invoice_id=$conflictingInvoice")->fetchColumn());
        test_assert_same([],settlement_reactivation_jobs($pdo,$service));
        test_assert_same(false,$pdo->inTransaction());
    }
    echo "[PASS] Local payment evidence blocks Checkout before any reservation or provider activity\n";

    // Same saved total, including a credit. One cent changed after the dashboard was read.
    $reviewService = settlement_suspended_service($pdo);
    $reviewInvoice = settlement_renewal($pdo, $reviewService, 1);
    $pdo->exec("INSERT INTO invoice_items(invoice_id, description, amount, created_at)
        VALUES ($reviewInvoice, 'Renewal', 100, NOW()), ($reviewInvoice, 'Credit', -10, NOW())");
    $requests = 0;
    $reviewBilling = new App\Services\BillingService($app, new App\Services\StripeService(
        'synthetic-key', 'whsec_disposable_settlement',
        static function () use (&$requests, $reviewInvoice): array {
            $requests++;
            return ['status'=>200, 'body'=>json_encode(settlement_checkout_object('cs_charge_review', 'https://fixture.invalid/review',
                $reviewInvoice, 1, 9000), JSON_THROW_ON_ERROR)];
        }
    ));
    $editor = new PDO($fixtureDsn, $user, $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $editor->exec("UPDATE invoice_items SET amount=-10.01 WHERE invoice_id=$reviewInvoice AND description='Credit'");
    test_assert_throws(static fn () => $reviewBilling->startStripeCheckoutForCustomer(1, $reviewInvoice, null),
        RuntimeException::class, 'charge breakdown');
    test_assert_same(0, $requests);
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM invoice_stripe_checkout_attempts WHERE invoice_id=$reviewInvoice")->fetchColumn());
    test_assert_same(0, (int)$pdo->query("SELECT stripe_checkout_exposure FROM invoices WHERE id=$reviewInvoice")->fetchColumn());
    test_assert_same(false, $pdo->inTransaction());
    $readQuote = static function (int $id) use ($pdo): array {
        return $pdo->query("SELECT i.order_id, i.total_amount, i.currency,
            o.currency AS order_currency, o.total_amount AS order_total_amount
            FROM invoices i JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
            WHERE i.id=$id")->fetch(PDO::FETCH_ASSOC);
    };
    $quote = $readQuote($reviewInvoice);
    $editor->exec("UPDATE invoices i JOIN orders o ON o.id=i.order_id
        SET i.total_amount=89.99, o.total_amount=89.99 WHERE i.id=$reviewInvoice");
    test_assert_throws(static fn () => App\Services\StripeCheckoutAttempt::reserve(
        $pdo, $reviewInvoice, 1, hash('sha256', 'synthetic'), time(), $quote
    ), RuntimeException::class, 'Invoice terms changed');
    test_assert_same(false, $pdo->inTransaction());
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM invoice_stripe_checkout_attempts WHERE invoice_id=$reviewInvoice")->fetchColumn());
    $editor->exec("UPDATE invoices i JOIN orders o ON o.id=i.order_id
        SET i.total_amount=90, o.total_amount=90 WHERE i.id=$reviewInvoice");
    $editor->exec("UPDATE invoice_items SET amount=-10 WHERE invoice_id=$reviewInvoice AND description='Credit'");
    test_assert_same('https://fixture.invalid/review', $reviewBilling->startStripeCheckoutForCustomer(1, $reviewInvoice, null));
    test_assert_same(1, $requests);
    $editor->exec("UPDATE invoice_items SET amount=-9.99 WHERE invoice_id=$reviewInvoice AND description='Credit'");
    test_assert_throws(static fn () => $reviewBilling->startStripeCheckoutForCustomer(1, $reviewInvoice, null),
        RuntimeException::class, 'charge breakdown');
    test_assert_same(1, $requests);
    test_assert_same('cs_charge_review', $pdo->query("SELECT session_id FROM invoice_stripe_checkout_attempts WHERE invoice_id=$reviewInvoice")->fetchColumn());
    test_assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$reviewInvoice")->fetchColumn());
    test_assert_same([], settlement_reactivation_jobs($pdo, $reviewService));
    echo "[PASS] Checkout checks saved charges and credits before creating or reopening an attempt\n";

    $service = settlement_suspended_service($pdo);
    $guardedInvoice = settlement_renewal($pdo, $service, 1);
    $noSigning = new \App\Services\BillingService($app,
        new \App\Services\StripeService('synthetic-key', '', static function (): never {
            throw new LogicException('Checkout contacted a provider without a signing secret.');
        }));
    test_assert_same(false, $noSigning->stripeCheckoutEnabled());
    test_assert_throws(static fn () => $noSigning->startStripeCheckoutForCustomer(1,$guardedInvoice,null),
        RuntimeException::class, 'No new payment was started');
    test_assert_same('overdue', $pdo->query("SELECT status FROM invoices WHERE id=$guardedInvoice")->fetchColumn());
    test_assert_same(0,(int) $pdo->query("SELECT COUNT(*) FROM invoice_stripe_checkout_attempts WHERE invoice_id=$guardedInvoice")->fetchColumn());
    test_assert_same(0,(int) $pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$guardedInvoice")->fetchColumn());
    test_assert_same([],settlement_reactivation_jobs($pdo,$service));
    // This application has a signing secret but no outbound key. An older valid paid session
    // must still be able to settle, even though we cannot start another Checkout.
    test_assert_same(false,$app->billing()->stripeCheckoutEnabled());
    settlement_deliver($app,$guardedInvoice,1);
    settlement_deliver($app,$guardedInvoice,1);
    test_assert_same('paid',$pdo->query("SELECT status FROM invoices WHERE id=$guardedInvoice")->fetchColumn());
    test_assert_same(1,(int) $pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$guardedInvoice")->fetchColumn());
    test_assert_count(1,settlement_reactivation_jobs($pdo,$service));
    echo "[PASS] Missing signing secret blocks Checkout; signed in-flight payment still settles once without an outbound key\n";

    foreach ([['0.01', 1], ['19.99', 1999], ['999999.99', 99_999_999]] as [$decimal, $cents]) {
        $service = settlement_suspended_service($pdo);
        $renewal = settlement_renewal($pdo, $service, 1);
        $pdo->exec("UPDATE invoices SET total_amount=$decimal WHERE id=$renewal;
            UPDATE orders SET total_amount=$decimal WHERE id=(SELECT order_id FROM invoices WHERE id=$renewal)");
        $requests = []; $keys = []; $fail = true;
        $stripe = new App\Services\StripeService('synthetic-key', 'whsec_synthetic_billing_fixture', static function(string $method, string $url, array $headers, string $body) use (&$requests, &$keys, &$fail, $renewal): array {
            parse_str($body, $request); $requests[] = $request;
            $keys[] = array_values(array_filter($headers, static fn (string $header): bool=>str_starts_with($header,'Idempotency-Key: ')));
            return $fail ? ['status' => 503, 'body' => '{"error":{"message":"Synthetic checkout failure"}}']
                : ['status' => 200, 'body' => json_encode(settlement_checkout_object('cs_synthetic_currency_'.$renewal,'https://fixture.invalid/checkout',
                    $renewal,1,(int)$request['line_items'][0]['price_data']['unit_amount']))];
        });
        $billing = new App\Services\BillingService($app, $stripe);
        test_assert_throws(static fn() => $billing->startStripeCheckoutForCustomer(1, $renewal, null), RuntimeException::class, 'Stripe rejected the request.');
        test_assert_same('overdue', $pdo->query("SELECT status FROM invoices WHERE id=$renewal")->fetchColumn());
        $fail = false;
        test_assert_same('https://fixture.invalid/checkout', $billing->startStripeCheckoutForCustomer(1, $renewal, null));
        test_assert_count(2, $requests); test_assert_same($requests[0], $requests[1]);
        test_assert_count(1,$keys[0]); test_assert_same($keys[0],$keys[1]);
        test_assert_same("https://fixture.invalid/dashboard?checkout_invoice=$renewal&payment=success#invoice-$renewal", $requests[1]['success_url']);
        test_assert_same("https://fixture.invalid/dashboard?checkout_invoice=$renewal&payment=cancelled#invoice-$renewal", $requests[1]['cancel_url']);
        test_assert_same((string) $cents, $requests[1]['line_items'][0]['price_data']['unit_amount']);
        test_assert_same('usd', $requests[1]['line_items'][0]['price_data']['currency']);
        test_assert_throws(static fn() => settlement_deliver($app, $renewal, 1, $cents + 1), RuntimeException::class);
        test_assert_throws(static fn() => settlement_deliver($app, $renewal, 1, $cents, 'eur'), RuntimeException::class);
        settlement_deliver($app, $renewal, 1, $cents); settlement_deliver($app, $renewal, 1, $cents);
        test_assert_same($decimal, $pdo->query("SELECT amount FROM payments WHERE invoice_id=$renewal")->fetchColumn());
        test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$renewal")->fetchColumn());
        test_assert_count(1, settlement_reactivation_jobs($pdo, $service));
    }
    echo "[PASS] MariaDB DECIMAL cents survive mocked checkout retry mismatch rejection and duplicate signed payment exactly\n";

    $service = settlement_suspended_service($pdo);
    $checkoutInvoice = settlement_renewal($pdo,$service,1);
    $seen = [];
    $post = [];
    $loseFirstResponse = true;
    $states = [];
    $wrongCustomer = false;
    $provider = new App\Services\StripeService('synthetic-key','whsec_synthetic_billing_fixture',static function (string $method,string $url,array $headers,string $body)
        use ($checkoutInvoice,&$seen,&$post,&$states,&$loseFirstResponse,&$wrongCustomer): array {
        if ($method === 'GET') {
            $id = basename($url);
            test_assert_true(isset($states[$id]));
            return ['status'=>200,'body'=>json_encode([
                'id'=>$id, 'status'=>$states[$id], 'payment_status'=>$states[$id] === 'complete'?'paid':'unpaid',
                'amount_total'=>9000,'currency'=>'usd','metadata'=>['invoice_id'=>(string)$checkoutInvoice,'customer_id'=>$wrongCustomer?'2':'1'],
                'url'=>$states[$id] === 'open'?'https://fixture.invalid/'.$id:null,
            ])];
        }
        test_assert_same('POST',$method);
        $key = array_values(array_filter($headers,static fn(string $header):bool=>str_starts_with($header,'Idempotency-Key: ')))[0] ?? '';
        test_assert_true(str_starts_with($key,'Idempotency-Key: sitecritter-invoice-'));
        $post[] = $key;
        if (!isset($seen[$key])) {
            $seen[$key] = 'cs_synthetic_rotation_' . (count($seen)+1);
            $states[$seen[$key]] = 'open';
        }
        $id = $seen[$key];
        if ($loseFirstResponse) {
            $loseFirstResponse = false;
            throw new RuntimeException('Synthetic response lost after provider acceptance.');
        }
        return ['status'=>200,'body'=>json_encode(settlement_checkout_object($id,'https://fixture.invalid/'.$id,$checkoutInvoice,1,9000))];
    });
    $checkout = new App\Services\BillingService($app,$provider);
    test_assert_throws(static fn()=>$checkout->startStripeCheckoutForCustomer(1,$checkoutInvoice,null),RuntimeException::class,'could not be completed');
    $first = $checkout->startStripeCheckoutForCustomer(1,$checkoutInvoice,null);
    test_assert_same('https://fixture.invalid/cs_synthetic_rotation_1',$first);
    test_assert_same($post[0],$post[1]);
    test_assert_same($first,$checkout->startStripeCheckoutForCustomer(1,$checkoutInvoice,null));
    test_assert_count(2,$post);
    $states['cs_synthetic_rotation_1'] = 'complete';
    $savedAttemptQuery = "SELECT session_id, attempt_key FROM invoice_stripe_checkout_attempts WHERE invoice_id=$checkoutInvoice";
    $savedAttempt = $pdo->query($savedAttemptQuery)->fetch();
    try {
        $checkout->startStripeCheckoutForCustomer(1,$checkoutInvoice,null);
        throw new LogicException('Complete/paid Checkout must remain pending until signed settlement.');
    } catch (App\Services\StripeCheckoutPending $pending) {
        test_assert_same($checkoutInvoice, $pending->invoiceId());
    }
    test_assert_same($savedAttempt,$pdo->query($savedAttemptQuery)->fetch());
    test_assert_same('overdue',$pdo->query("SELECT status FROM invoices WHERE id=$checkoutInvoice")->fetchColumn());
    test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$checkoutInvoice")->fetchColumn());
    test_assert_count(2,$post);
    $states['cs_synthetic_rotation_1'] = 'expired';
    $wrongCustomer = true;
    test_assert_throws(static fn()=>$checkout->startStripeCheckoutForCustomer(1,$checkoutInvoice,null),RuntimeException::class,'does not match');
    test_assert_count(2,$post);
    $wrongCustomer = false;
    test_assert_same('https://fixture.invalid/cs_synthetic_rotation_2',$checkout->startStripeCheckoutForCustomer(1,$checkoutInvoice,null));
    test_assert_count(3,$post);
    test_assert_true($post[2] !== $post[1]);
    test_assert_same('overdue',$pdo->query("SELECT status FROM invoices WHERE id=$checkoutInvoice")->fetchColumn());
    test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$checkoutInvoice")->fetchColumn());

    $legacyService = settlement_suspended_service($pdo);
    $legacyInvoice = settlement_renewal($pdo,$legacyService,1);
    $pdo->exec("UPDATE invoices SET stripe_checkout_exposure=1 WHERE id=$legacyInvoice");
    test_assert_throws(static fn()=>$checkout->startStripeCheckoutForCustomer(1,$legacyInvoice,null),RuntimeException::class,'earlier checkout');
    test_assert_count(3,$post);
    echo "[PASS] Lost provider response recovers one checkout session, open session reuses it, and only proven expired matching checkout rotates\n";

    $readbackService = settlement_suspended_service($pdo);
    $readbackInvoice = settlement_renewal($pdo,$readbackService,1);
    $readbackKeys = [];
    $correctObject = false;
    $readback = new App\Services\BillingService($app,new App\Services\StripeService('synthetic-key','whsec_readback_fixture',
        static function (string $method,string $url,array $headers,string $body) use (&$readbackKeys,&$correctObject,$readbackInvoice): array {
            test_assert_same('POST',$method);
            $readbackKeys[] = array_values(array_filter($headers,static fn (string $h): bool => str_starts_with($h,'Idempotency-Key: ')));
            $response = settlement_checkout_object('cs_synthetic_readback','https://fixture.invalid/readback',$readbackInvoice,$correctObject?1:2,9000);
            return ['status'=>200,'body'=>json_encode($response,JSON_THROW_ON_ERROR)];
        }));
    test_assert_throws(static fn()=>$readback->startStripeCheckoutForCustomer(1,$readbackInvoice,null),RuntimeException::class,'does not match');
    $savedReadback = "SELECT session_id FROM invoice_stripe_checkout_attempts WHERE invoice_id=$readbackInvoice";
    test_assert_same(null,$pdo->query($savedReadback)->fetchColumn());
    test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='billing.stripe_checkout_started' AND entity_id=$readbackInvoice")->fetchColumn());
    test_assert_same('overdue',$pdo->query("SELECT status FROM invoices WHERE id=$readbackInvoice")->fetchColumn());
    $correctObject = true;
    test_assert_same('https://fixture.invalid/readback',$readback->startStripeCheckoutForCustomer(1,$readbackInvoice,null));
    test_assert_count(2,$readbackKeys);
    test_assert_count(1,$readbackKeys[0]);
    test_assert_same($readbackKeys[0],$readbackKeys[1]);
    test_assert_same('cs_synthetic_readback',$pdo->query($savedReadback)->fetchColumn());
    test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$readbackInvoice")->fetchColumn());
    echo "[PASS] Mismatched checkout response commits no session or startup receipt and retry uses the original provider key\n";

    $agedService = settlement_suspended_service($pdo);
    $agedInvoice = settlement_renewal($pdo,$agedService,1);
    $agedBase = "https://fixture.invalid/dashboard?checkout_invoice=$agedInvoice&payment=";
    $agedHash = hash('sha256',json_encode([$agedInvoice,1,'USD',9000,
        $agedBase.'success#invoice-'.$agedInvoice,$agedBase.'cancelled#invoice-'.$agedInvoice],JSON_THROW_ON_ERROR));
    App\Services\StripeCheckoutAttempt::reserve($pdo,$agedInvoice,1,$agedHash,time()-App\Services\StripeCheckoutAttempt::SAFE_RETRY_SECONDS-30, $readQuote($agedInvoice));
    test_assert_throws(static fn()=>$checkout->startStripeCheckoutForCustomer(1,$agedInvoice,null),RuntimeException::class,'earlier checkout');
    test_assert_count(3,$post);

    $parallelService = settlement_suspended_service($pdo);
    $parallelInvoice = settlement_renewal($pdo,$parallelService,1);
    $parallel = null;
    $interleave = true;
    $parallelKeys = [];
    $parallelStripe = new App\Services\StripeService('synthetic-key','whsec_synthetic_billing_fixture',static function(string $method,string $url,array $headers)
        use (&$parallel,&$interleave,&$parallelKeys,$parallelInvoice): array {
        test_assert_same('POST',$method);
        $parallelKeys[] = array_values(array_filter($headers,static fn(string $header):bool=>str_starts_with($header,'Idempotency-Key: ')))[0] ?? '';
        if ($interleave) {
            $interleave = false;
            test_assert_same('https://fixture.invalid/parallel',$parallel->startStripeCheckoutForCustomer(1,$parallelInvoice,null));
        }
        return ['status'=>200,'body'=>json_encode(settlement_checkout_object('cs_synthetic_parallel','https://fixture.invalid/parallel',
            $parallelInvoice,1,9000))];
    });
    $parallel = new App\Services\BillingService($app,$parallelStripe);
    test_assert_same('https://fixture.invalid/parallel',$parallel->startStripeCheckoutForCustomer(1,$parallelInvoice,null));
    test_assert_count(2,$parallelKeys);
    test_assert_same($parallelKeys[0],$parallelKeys[1]);
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='billing.stripe_checkout_started' AND entity_id=$parallelInvoice")->fetchColumn());
    echo "[PASS] Interleaved checkout calls use one provider key and audit row, and out-of-window ambiguity never issues another provider request\n";



    foreach (['jpy', 'eur', 'order_currency', 'order_amount', 'zero', 'negative', 'overflow'] as $invalid) {
        $service = settlement_suspended_service($pdo);
        $renewal = settlement_renewal($pdo, $service, 1);
        $order = (int) $pdo->query("SELECT order_id FROM invoices WHERE id=$renewal")->fetchColumn();
        if (in_array($invalid, ['jpy', 'eur'], true)) {
            $pdo->exec("UPDATE invoices SET currency='$invalid' WHERE id=$renewal; UPDATE orders SET currency='$invalid' WHERE id=$order");
        }
        if ($invalid === 'order_currency') { $pdo->exec("UPDATE orders SET currency='EUR' WHERE id=$order"); }
        if ($invalid === 'order_amount') { $pdo->exec("UPDATE orders SET total_amount=89.99 WHERE id=$order"); }
        if (in_array($invalid, ['zero', 'negative', 'overflow'], true)) {
            $decimal = ['zero' => '0', 'negative' => '-1', 'overflow' => '1000000'][$invalid];
            $pdo->exec("UPDATE invoices SET total_amount=$decimal WHERE id=$renewal; UPDATE orders SET total_amount=$decimal WHERE id=$order");
        }
        $requests = 0;
        $stripe = new App\Services\StripeService('synthetic-key', 'whsec_synthetic_billing_fixture', static function() use (&$requests): array { $requests++; throw new RuntimeException('Unexpected synthetic request'); });
        $billing = new App\Services\BillingService($app, $stripe);
        test_assert_throws(static fn() => $billing->startStripeCheckoutForCustomer(1, $renewal, null), RuntimeException::class);
        test_assert_same(0, $requests);
        test_assert_throws(static fn() => settlement_deliver($app, $renewal, 1), RuntimeException::class);
        test_assert_same('overdue', $pdo->query("SELECT status FROM invoices WHERE id=$renewal")->fetchColumn());
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$renewal")->fetchColumn());
        test_assert_same([], settlement_reactivation_jobs($pdo, $service));
        test_assert_same(false, $pdo->inTransaction());
    }
    echo "[PASS] Unsupported currencies mismatched order money and invalid amounts fail before provider dispatch or paid lifecycle writes\n";

    foreach (['initial', 'renewal'] as $kind) {
        if ($kind === 'initial') {
            $renewal = $ordering->billing()->createOrderFromPlan(1, 1, null);
            $service = (int) $pdo->query("SELECT oi.service_id FROM order_items oi INNER JOIN invoices i ON i.order_id=oi.order_id WHERE i.id=$renewal")->fetchColumn();
        } else {
            $service = settlement_suspended_service($pdo);
            $renewal = settlement_renewal($pdo, $service, 1);
        }
        $pdo->exec("UPDATE subscriptions SET currency='EUR' WHERE service_id=$service");
        $requests = 0;
        $stripe = new App\Services\StripeService('synthetic-key', 'whsec_synthetic_billing_fixture', static function() use (&$requests): array { $requests++; throw new RuntimeException('Unexpected synthetic request'); });
        $billing = new App\Services\BillingService($app, $stripe);
        test_assert_throws(static fn() => $billing->startStripeCheckoutForCustomer(1, $renewal, null), RuntimeException::class, 'USD');
        test_assert_same(0, $requests);
        $jobsBefore = (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
        test_assert_throws(static fn() => settlement_deliver($app, $renewal, 1), RuntimeException::class, 'USD');
        test_assert_same($jobsBefore, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        test_assert_same($kind === 'initial' ? 'awaiting_payment' : 'suspended', $pdo->query("SELECT status FROM services WHERE id=$service")->fetchColumn());
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$renewal")->fetchColumn());
        $pdo->exec("UPDATE subscriptions SET currency='USD' WHERE service_id=$service");
        settlement_deliver($app, $renewal, 1);
        test_assert_same('paid', $pdo->query("SELECT status FROM invoices WHERE id=$renewal")->fetchColumn());
    }
    echo "[PASS] Initial and renewal subscription currency conflicts roll back lifecycle work and permit corrected signed retries\n";

    $app->catalog()->createProductWithPlan(['product_name'=>'Synthetic email', 'plan_name'=>'Two test inboxes',
        'description'=>'Disposable add-on', 'service_type'=>'email_service', 'billing_unit_amount'=>'4.17',
        'storage_gb'=>1, 'email_accounts'=>5], null);
    $emailPlan = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $parentInvoice = $ordering->billing()->createOrderFromPlan(1, 1, null);
    settlement_deliver($app, $parentInvoice, 1);
    $parent = (int) $pdo->query("SELECT oi.service_id FROM order_items oi JOIN invoices i ON i.order_id=oi.order_id WHERE i.id=$parentInvoice")->fetchColumn();
    // Record synthetic runtime availability; this test doesn't execute native provisioning.
    $pdo->exec("UPDATE services SET status='active' WHERE id=$parent");
    $snapshot = static function () use ($pdo): array {
        return array_map(static fn (string $table): int => (int) $pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn(),
            ['orders','order_items','invoices','invoice_items','services','subscriptions','jobs','notifications','audit_logs','payments']);
    };
    $before = $snapshot();
    $locker->beginTransaction();
    $locker->exec("UPDATE services SET status='suspended' WHERE id=$parent");
    $pipes = [];
    $process = proc_open([PHP_BINARY, __FILE__, '--order-email-addon'], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
    test_assert_true(is_resource($process));
    fwrite($pipes[0], json_encode(['database'=>$database, 'plan'=>$emailPlan, 'parent'=>$parent], JSON_THROW_ON_ERROR)); fclose($pipes[0]);
    stream_set_timeout($pipes[1], 10);
    try {
        $ready = fgets($pipes[1]);
        test_assert_true(is_string($ready) && preg_match('/^READY ([0-9]+)\n$/D', $ready, $match) === 1);
        $query = $server->prepare('SELECT INFO, TIME_MS FROM information_schema.PROCESSLIST WHERE ID=:id AND DB=:database');
        $waited = false;
        $deadline = microtime(true) + 4;
        do {
            $query->execute(['id'=>(int)$match[1], 'database'=>$database]);
            $row = $query->fetch(PDO::FETCH_ASSOC); $query->closeCursor();
            $sql = is_array($row) ? (string) $row['INFO'] : '';
            $waited = is_array($row) && (float)$row['TIME_MS'] >= 50
                && (str_contains($sql,'FROM services') && str_contains($sql,'FOR UPDATE') || str_contains($sql,'INSERT INTO services'));
            if (!$waited) { usleep(20_000); }
        } while (!$waited && microtime(true)<$deadline);
        test_assert_true($waited, 'The email order did not reach the held service row.');
        $locker->commit();
        $outcome = trim(stream_get_contents($pipes[1]));
        $stderr = stream_get_contents($pipes[2]);
    } finally {
        if ($locker->inTransaction()) { $locker->rollBack(); }
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process);
    }
    test_assert_same(0,$exit,$stderr);
    test_assert_same('HELD',$outcome);
    test_assert_same($before,$snapshot());
    $pdo->exec("UPDATE services SET status='active' WHERE id=$parent");
    $emailInvoice = $app->billing()->createOrderWithInboxQuantity(1, $emailPlan, null, $parent, '2');
    settlement_deliver($app, $emailInvoice, 1, 834);
    settlement_deliver($app, $emailInvoice, 1, 834);
    $email = $pdo->query("SELECT i.status AS payment_status, i.total_amount, s.id AS email_id, s.parent_service_id,
            s.purchased_mailbox_slots, sub.billing_quantity, sub.billing_unit_amount
        FROM invoices i JOIN order_items oi ON oi.order_id=i.order_id
        JOIN services s ON s.id=oi.service_id JOIN subscriptions sub ON sub.service_id=s.id WHERE i.id=$emailInvoice")->fetch();
    test_assert_same('paid',$email['payment_status']);
    test_assert_same('8.34',$email['total_amount']);
    test_assert_same($parent,(int)$email['parent_service_id']);
    test_assert_same(2,(int)$email['purchased_mailbox_slots']);
    test_assert_same(2,(int)$email['billing_quantity']);
    test_assert_same('4.17',$email['billing_unit_amount']);
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$emailInvoice")->fetchColumn());
    test_assert_same('active',$pdo->query("SELECT status FROM services WHERE id=$parent")->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM mailboxes WHERE service_id='.(int)$email['email_id'])->fetchColumn());
    echo "[PASS] A paused parent refuses child purchase; resumed parent admits exactly two billed inbox seats after signed replay\n";

    $prepareDue = static function () use ($ordering, $pdo): array {
        $invoice = $ordering->billing()->createOrderFromPlan(1, 1, null);
        $lookup = $pdo->prepare('SELECT i.order_id,oi.service_id FROM invoices i JOIN order_items oi ON oi.order_id=i.order_id WHERE i.id=?');
        $lookup->execute([$invoice]); $ids = $lookup->fetch(PDO::FETCH_ASSOC);
        test_assert_true(is_array($ids));
        $pdo->prepare('UPDATE invoices SET due_at=DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id=?')->execute([$invoice]);
        return [$invoice, (int) $ids['order_id'], (int) $ids['service_id']];
    };
    $overdueNoticeCount = static function (int $invoice) use ($pdo): int {
        $q = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE event_type='billing.invoice_overdue'
            AND JSON_UNQUOTE(JSON_EXTRACT(context_json,'$.invoice_id')) = ?");
        $q->execute([(string) $invoice]); return (int) $q->fetchColumn();
    };
    [$due, $order, $dueService] = $prepareDue();
    settlement_deliver($app, $due, 1);
    settlement_overdue_transition($app, $due);
    test_assert_same('paid', $pdo->query("SELECT status FROM invoices WHERE id=$due")->fetchColumn());
    test_assert_same('paid', $pdo->query("SELECT status FROM orders WHERE id=$order")->fetchColumn());
    test_assert_true($pdo->query("SELECT billing_status FROM services WHERE id=$dueService")->fetchColumn() !== 'overdue');
    test_assert_same(0, $overdueNoticeCount($due));
    echo "[PASS] Signed payment wins over a previously selected overdue candidate without reversing settlement\n";

    [$due, $order, $dueService] = $prepareDue();
    $locker->beginTransaction();
    $locker->query("SELECT id FROM invoices WHERE id=$due FOR UPDATE")->fetchColumn();
    $collectors = [];
    try {
        for ($i=0; $i<2; $i++) {
            $child = proc_open([PHP_BINARY, __FILE__, '--collections-worker'], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
            test_assert_true(is_resource($child));
            $collectors[] = [$child, $pipes];
            fwrite($pipes[0], json_encode(['dsn'=>$fixtureDsn,'invoice'=>$due], JSON_THROW_ON_ERROR)); fclose($pipes[0]);
            stream_set_timeout($pipes[1], 7); stream_set_timeout($pipes[2], 7);
            $line = fgets($pipes[1]);
            test_assert_true(is_string($line) && preg_match('/^READY ([0-9]+)\n$/D',$line,$match)===1);
            $watch = $server->prepare('SELECT INFO,TIME_MS FROM information_schema.PROCESSLIST WHERE ID=? AND DB=?');
            $deadline = microtime(true)+3;
            do {
                $watch->execute([(int)$match[1],$database]);
                $waiting = $watch->fetch(PDO::FETCH_ASSOC); $watch->closeCursor();
                if (is_array($waiting) && (float) $waiting['TIME_MS']>=25 && str_contains((string) $waiting['INFO'],'FOR UPDATE')) { break; }
                usleep(20000);
            } while (microtime(true)<$deadline);
            test_assert_true(is_array($waiting) && (float) $waiting['TIME_MS']>=25 && str_contains((string) $waiting['INFO'],'FOR UPDATE'));
        }
        $locker->rollBack();
        foreach ($collectors as [$child,$pipes]) {
            $state = trim((string) stream_get_contents($pipes[1]));
            $error = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            test_assert_same(0,proc_close($child),$error);
            test_assert_true(in_array($state,['DONE','RETRY'],true),$error);
        }
        settlement_overdue_transition($app, $due);
        test_assert_same('overdue',$pdo->query("SELECT status FROM invoices WHERE id=$due")->fetchColumn());
        test_assert_same('overdue',$pdo->query("SELECT status FROM orders WHERE id=$order")->fetchColumn());
        test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=$dueService AND event_type='invoice_overdue'")->fetchColumn());
        test_assert_same(1,$overdueNoticeCount($due));
    } finally {
        if ($locker->inTransaction()) { $locker->rollBack(); }
        foreach ($collectors as [$child,$pipes]) {
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            if (is_resource($child)) { proc_terminate($child); proc_close($child); }
        }
    }
    echo "[PASS] Native concurrent collection attempts record one overdue transition and notification per service\n";

    [$due, $order, $dueService] = $prepareDue();
    $pdo->exec("CREATE TRIGGER reject_collection_notice BEFORE INSERT ON notifications
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic collection storage failure'");
    try {
        test_assert_throws(static fn()=>settlement_overdue_transition($app,$due),PDOException::class);
    } finally {
        $pdo->exec('DROP TRIGGER reject_collection_notice');
    }
    test_assert_same('unpaid',$pdo->query("SELECT status FROM invoices WHERE id=$due")->fetchColumn());
    test_assert_same('pending',$pdo->query("SELECT status FROM orders WHERE id=$order")->fetchColumn());
    test_assert_true($pdo->query("SELECT billing_status FROM services WHERE id=$dueService")->fetchColumn()!=='overdue');
    test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=$dueService AND event_type='invoice_overdue'")->fetchColumn());
    test_assert_same(0,$overdueNoticeCount($due));
    $pdo->exec("UPDATE order_items SET service_id=2 WHERE order_id=$order");
    settlement_overdue_transition($app,$due);
    test_assert_same('unpaid',$pdo->query("SELECT status FROM invoices WHERE id=$due")->fetchColumn());
    test_assert_same(0,$overdueNoticeCount($due));
    echo "[PASS] Overdue marking rolls back state and notices together and refuses a foreign order item\n";


    [$bundleDue, $bundleOrder, $bundleService] = $prepareDue();
    [, , $secondBundleService] = $prepareDue();
    $copyLine = $pdo->prepare('INSERT INTO order_items
        (order_id,service_id,description,unit_amount,quantity,total_amount,created_at)
        SELECT order_id,?,description,unit_amount,quantity,total_amount,NOW()
        FROM order_items WHERE order_id=? LIMIT 1');
    $copyLine->execute([$secondBundleService,$bundleOrder]);
    settlement_overdue_transition($app, $bundleDue);
    settlement_overdue_transition($app, $bundleDue);
    test_assert_same(1, $overdueNoticeCount($bundleDue));
    $q = $pdo->prepare("SELECT context_json FROM notifications WHERE event_type='billing.invoice_overdue'
        AND JSON_UNQUOTE(JSON_EXTRACT(context_json,'$.invoice_id')) = ?");
    $q->execute([(string)$bundleDue]);
    $expected = [$bundleService,$secondBundleService]; sort($expected, SORT_NUMERIC);
    test_assert_same(['invoice_id'=>$bundleDue,'service_ids'=>$expected],json_decode((string)$q->fetchColumn(),true,flags:JSON_THROW_ON_ERROR));
    foreach ($expected as $linked) {
        test_assert_same('overdue', $pdo->query("SELECT billing_status FROM services WHERE id=$linked")->fetchColumn());
        test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=$linked AND event_type='invoice_overdue'")->fetchColumn());
    }
    echo "[PASS] One overdue invoice emails its owner once while recording the event for both services\n";

    $paidBuilder = require __DIR__ . '/fixtures/paid-builder-publication.php';
    $paidBuilder($ordering);

    $receiptChecks = require __DIR__ . '/dev-sandbox-receipt.php';
    $receiptChecks($app, $pdo, ['APP_URL' => 'https://test.sitecritter.com',
        'DB_DSN' => $fixtureDsn, 'DB_USER' => $user, 'DB_PASS' => $password]);

    $unsupportedInvoice = $ordering->billing()->createOrderFromPlan(1, 1, null);
    $pdo->exec('ALTER TABLE payments DROP FOREIGN KEY fk_payments_invoice; ALTER TABLE payments ENGINE=MyISAM');
    test_assert_throws(static fn() => settlement_deliver($app, $unsupportedInvoice, 1), RuntimeException::class, 'InnoDB');
    test_assert_same('unpaid', $pdo->query('SELECT status FROM invoices WHERE id=' . $unsupportedInvoice)->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=' . $unsupportedInvoice)->fetchColumn());
    test_assert_same(false, $pdo->inTransaction());
    echo "[PASS] Nontransactional settlement tables are refused before payment mutations\n";
} finally {
    if (isset($locker) && $locker->inTransaction()) { $locker->rollBack(); }
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
echo "Passed: 23; Failed: 0\n";
