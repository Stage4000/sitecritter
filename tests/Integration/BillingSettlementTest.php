<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');

function settlement_app(string $dsn, string $user, string $password): Application
{
    return new Application(['db' => ['dsn' => $dsn, 'user' => $user, 'pass' => $password,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'stripe' => ['webhook_secret' => 'whsec_disposable_settlement'], 'notifications' => ['email_transport' => 'log']]);
}

function settlement_deliver(Application $app, int $invoiceId, int $customerId): void
{
    $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
        'id' => 'cs_disposable_invoice_' . $invoiceId, 'object' => 'checkout.session', 'mode' => 'payment',
        'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 9000, 'currency' => 'usd',
        'client_reference_id' => (string) $invoiceId,
        'metadata' => ['invoice_id' => (string) $invoiceId, 'customer_id' => (string) $customerId],
    ]]], JSON_THROW_ON_ERROR);
    $time = time();
    $signature = 't=' . $time . ',v1=' . hash_hmac('sha256', $time . '.' . $payload, 'whsec_disposable_settlement');
    $app->billing()->handleStripeWebhook($payload, $signature);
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
    $locker = new PDO($fixtureDsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $locker->beginTransaction();
    $locker->query('SELECT id FROM invoices WHERE id=1 FOR UPDATE')->fetchColumn();
    test_assert_same('LOCKED', settlement_worker($fixtureDsn, 1, 1));
    test_assert_same('SETTLED', settlement_worker($fixtureDsn, 2, 2));
    test_assert_same('overdue', $pdo->query('SELECT status FROM invoices WHERE id=1')->fetchColumn());
    $locker->rollBack();
    echo "[PASS] Held invoice excludes settlement while another tenant settles independently\n";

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
    echo "[PASS] Two simultaneous signed deliveries record one payment and advance the subscription once\n";

    test_assert_same('SETTLED', settlement_worker($fixtureDsn, 1, 1));
    test_assert_same('SETTLED', settlement_worker($fixtureDsn, 1, 1));
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=1')->fetchColumn());
    test_assert_same('2099-02-01 00:00:00', $pdo->query('SELECT current_period_ends_at FROM subscriptions WHERE service_id=1')->fetchColumn());
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE customer_id=1 AND event_type='billing.invoice_paid'")->fetchColumn());
    echo "[PASS] Retry after lock release settles once; duplicate cannot extend the period or duplicate notices\n";

    // Exercise the actual purchase -> signed settlement -> durable provisioning
    // queue path. Never run the provisioning or notification worker/provider.
    $invoice = $app->billing()->createOrderFromPlan(1, 1, null);
    settlement_deliver($app, $invoice, 1);
    settlement_deliver($app, $invoice, 1);
    test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
    test_assert_same('queued', $pdo->query('SELECT status FROM services ORDER BY id DESC LIMIT 1')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments WHERE invoice_id=' . $invoice)->fetchColumn());
    test_assert_same(false, $app->hostingRuntime()->capabilities()->supports('provision'));
    echo "[PASS] Real purchase and paid confirmation queue exactly one provisioning job; runtime stays disabled\n";

    $retryInvoice = $app->billing()->createOrderFromPlan(1, 1, null);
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

    $unsupportedInvoice = $app->billing()->createOrderFromPlan(1, 1, null);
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
echo "Passed: 6; Failed: 0\n";
