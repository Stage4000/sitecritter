<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';

use App\Application;
use App\Controllers\SignupTrialController;
use App\Hosting\ClaimedJobAttempt;
use App\Hosting\RuntimeCapabilities;
use App\Hosting\RuntimeReceipt;
use App\Hosting\RuntimeTarget;
use App\Hosting\TrialEntitledHostingRuntime;
use App\Http\Request;
use App\Http\Response;
use App\Services\SignupTrialEnrollment;
use App\Services\SignupTrialTerms;
use App\Services\TrialProgress;

final class TrialSetupReviewRuntime implements TrialEntitledHostingRuntime
{
    public bool $accepted = true;
    public ?Closure $duringPolicy = null;
    public function assertTarget(RuntimeTarget $target): void
    {
        test_assert_true($target->serviceId > 0 && $target->customerId > 0);
    }
    public function capabilities(): RuntimeCapabilities { return new RuntimeCapabilities(true, true, true, false); }
    public function assertTrialPolicyAccepted(): void
    {
        if ($this->duringPolicy !== null) { ($this->duringPolicy)(); }
        if (!$this->accepted) { throw new RuntimeException('Fixture policy unavailable /root/private-key'); }
    }
    public function reconcile(RuntimeTarget $target, string $state, string $operationId, ?ClaimedJobAttempt $attempt = null): RuntimeReceipt
    {
        throw new LogicException('Customer review must never perform a host effect.');
    }
}

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB configuration is required.\n"); exit(1);
}
$server = new PDO($dsn, (string)getenv('MIGRATION_TEST_USER'), (string)getenv('MIGRATION_TEST_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_trial_setup_ui_'.bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `'.$database.'`');
$sites = sys_get_temp_dir().'/sc-trial-review-'.bin2hex(random_bytes(8)); mkdir($sites, 0700);
try {
    $config = ['url' => 'https://fixture.invalid', 'name' => 'Fixture',
        'paths' => ['views' => dirname(__DIR__, 2).'/views', 'sites' => $sites],
        'billing' => ['signup_trials_enabled' => true], 'db' => ['dsn' => $dsn.';dbname='.$database,
            'user' => (string)getenv('MIGRATION_TEST_USER'), 'pass' => (string)getenv('MIGRATION_TEST_PASSWORD'),
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]];
    $runtime = new TrialSetupReviewRuntime(); $app = new Application($config, $runtime); $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2).'/migrations/*.sql') ?: [] as $file) { $pdo->exec((string)file_get_contents($file)); }
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00');
        INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
            (1,'One','one@example.invalid',NOW(),NOW()),(2,'Two','two@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES
            (1,NULL,'Owner','owner@example.invalid','fixture',NOW(),NOW()),
            (2,1,'One','one@example.invalid','fixture',NOW(),NOW()),(3,2,'Two','two@example.invalid','fixture',NOW(),NOW());
        INSERT INTO user_roles VALUES(1,1,NOW()),(2,2,NOW()),(3,2,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Trial <script>unsafe()</script>','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Plan <b>monthly</b>',12.70,NOW(),NOW());
        INSERT INTO signup_trial_offers(plan_id,trial_days,revision,enabled,updated_by,created_at,updated_at) VALUES(1,14,1,1,1,NOW(),NOW())");
    $hash = SignupTrialTerms::fromPlan(['id' => 1, 'name' => 'Plan <b>monthly</b>', 'product_name' => 'Trial <script>unsafe()</script>',
        'service_type' => 'website_hosting', 'plan_active' => 1, 'product_active' => 1, 'price_monthly' => '12.70', 'currency' => 'USD'], 14, 1)->snapshot()['terms_sha256'];
    $_SESSION = ['auth_user_id' => 2, '_csrf_token' => 'trial-setup-review-fixture'];
    // Enroll before switching to the broker-owned setup fixture. A held broker
    // alone cannot admit a new customer to an ordinary website offer.
    $offers = new Tests\Support\TrialLedgerApplication($config);
    $offers->db()->pdo()->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00')");
    $service = (new SignupTrialEnrollment($offers))->start(1, 1, 2, '1', $hash);
    $app->router()->get('/trials/{id}', [SignupTrialController::class, 'show']);
    $app->router()->post('/trials/{id}/setup', [SignupTrialController::class, 'provision']);
    $app->router()->post('/trials/{id}/cancel', [SignupTrialController::class, 'cancel']);
    $dispatch = static function(string $method = 'GET', array $body = [], array $query = [], string $suffix = '') use ($app): array {
        $response = $app->router()->dispatch(new Request($method, '/trials/1'.$suffix, $query, $body, '', []), $app);
        return [(new ReflectionProperty(Response::class, 'status'))->getValue($response),
            (new ReflectionProperty(Response::class, 'body'))->getValue($response),
            (new ReflectionProperty(Response::class, 'headers'))->getValue($response)];
    };
    $counts = static function() use ($pdo): array {
        $out = []; foreach (['services', 'subscriptions', 'signup_trial_enrollments', 'jobs', 'audit_logs', 'service_events',
            'orders', 'invoices', 'payments', 'websites', 'domains'] as $table) { $out[$table] = (int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn(); }
        return $out;
    };
    $save = static function(string $name, string $html): void {
        $dir = getenv('TRIAL_SETUP_HTML_DIR'); if (is_string($dir) && $dir !== '') { file_put_contents($dir.'/'.$name.'.html', $html); }
    };
    $body = ['_csrf' => 'trial-setup-review-fixture', 'trial_identity' => '2:1', 'terms_sha256' => $hash, 'request_setup' => '1'];
    $before = $counts(); $ready = $dispatch();
    test_assert_same(200, $ready[0]); test_assert_same($before, $counts());
    test_assert_true(str_contains($ready[1], 'action="/trials/1/setup"'));
    test_assert_true(str_contains($ready[1], 'name="request_setup" value="1" required'));
    test_assert_true(str_contains($ready[1], '&lt;script&gt;unsafe()&lt;/script&gt;'));
    test_assert_true(str_contains($ready[2]['Cache-Control'], 'no-store'));
    $save('ready', $ready[1]);
    $runtime->accepted = false; $held = $dispatch();
    test_assert_same(200, $held[0]); test_assert_true(!str_contains($held[1], 'action="/trials/1/setup"'));
    test_assert_true(str_contains($held[1], 'awaiting environment readiness'));
    test_assert_true(!str_contains($held[1], '/root/private-key')); test_assert_same($before, $counts()); $save('held', $held[1]);
    test_assert_same(409, $dispatch('POST', $body, [], '/setup')[0]); test_assert_same($before, $counts());
    $runtime->accepted = true;
    foreach (['_csrf' => 'bad', 'trial_identity' => '3:2'] as $key => $value) {
        test_assert_same(403, $dispatch('POST', array_replace($body, [$key => $value]), [], '/setup')[0]);
    }
    foreach ([null, true, 1, 'yes', ['1']] as $confirm) {
        test_assert_same(409, $dispatch('POST', array_replace($body, ['request_setup' => $confirm]), [], '/setup')[0]);
    }
    test_assert_same(409, $dispatch('POST', array_replace($body, ['terms_sha256' => str_repeat('b', 64)]), [], '/setup')[0]);
    // Query parameters never substitute for missing POST consent or identity.
    test_assert_same(403, $dispatch('POST', [], $body, '/setup')[0]); test_assert_same($before, $counts());
    $_SESSION['auth_user_id'] = 3;
    test_assert_same(403, $dispatch('POST', $body, [], '/setup')[0]);
    $_SESSION['auth_user_id'] = 2;
    $runtime->duringPolicy = static function() use ($pdo): void { $pdo->exec('UPDATE users SET is_active=0 WHERE id=2'); };
    test_assert_same(409, $dispatch('POST', $body, [], '/setup')[0]); test_assert_same($before, $counts());
    $pdo->exec('UPDATE users SET is_active=1 WHERE id=2'); $runtime->duringPolicy = null;
    echo "Private read-only ready/held states, explicit POST consent, account/CSRF binding and policy-race revocation verified.\n";

    $pdo->exec("CREATE TRIGGER fixture_refuse_setup_ui BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN
        IF NEW.action='billing.signup_trial_provisioning_queued' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture refusal'; END IF; END");
    test_assert_same(503, $dispatch('POST', $body, [], '/setup')[0]); $pdo->exec('DROP TRIGGER fixture_refuse_setup_ui');
    test_assert_same($before, $counts());
    $queued = $dispatch('POST', $body, [], '/setup'); test_assert_same(303, $queued[0]); test_assert_same('/trials/1', $queued[2]['Location']);
    $once = $counts(); test_assert_same($before['jobs'] + 1, $once['jobs']);
    $runtime->accepted = false;
    test_assert_same(303, $dispatch('POST', $body, [], '/setup')[0]); test_assert_same($once, $counts());
    $page = $dispatch(); test_assert_same(200, $page[0]); $save('queued', $page[1]);
    test_assert_true(str_contains($page[1], 'Website setup requested')); test_assert_true(!str_contains($page[1], 'action="/trials/1/setup"'));
    $job = (int)$pdo->query('SELECT provisioning_job_id FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn();
    foreach (['running', 'completed', 'failed'] as $phase) {
        $pdo->prepare('UPDATE jobs SET status=?,last_error=? WHERE id=?')->execute([$phase, '/root/hidden.env password', $job]);
        $html = $dispatch()[1]; test_assert_true(!str_contains($html, 'hidden.env')); $save($phase, $html);
        test_assert_true(!str_contains($html, 'action="/trials/1/setup"'));
    }
    $pdo->prepare('DELETE FROM jobs WHERE id=?')->execute([$job]);
    $missing = $dispatch(); test_assert_same(200, $missing[0]); test_assert_true(str_contains($missing[1], 'Setup needs review'));
    test_assert_same(409, $dispatch('POST', $body, [], '/setup')[0]); $save('missing', $missing[1]);
    echo "One durable setup survives lost acknowledgement/policy outage; failed or deleted intents never become replacement requests.\n";

    $insert = $pdo->prepare('INSERT INTO service_events(service_id,event_type,message,created_at) VALUES(?,?,?,UTC_TIMESTAMP())');
    for ($i = 0; $i < 30; $i++) { $insert->execute([$service, 'signup_trial_provisioning_queued', 'Private operator error /root/hidden.env']); }
    $insert->execute([$service, 'unknown_private_event', 'Never reveal this event']);
    $progress = new TrialProgress($app); $first = $progress->read(1, 1, 2);
    test_assert_same(25, count($first['history']['events'])); test_assert_true($first['history']['next'] > 0);
    $second = $progress->read(1, 1, 2, (string)$first['history']['next']);
    test_assert_same(7, count($second['history']['events'])); test_assert_same(null, $second['history']['next']);
    $page = $dispatch(); $save('history', $page[1]);
    test_assert_true(str_contains($page[1], 'Earlier recorded activity')); test_assert_true(!str_contains($page[1], 'hidden.env'));
    test_assert_true(!str_contains($page[1], 'unknown_private_event'));
    $earlier = $dispatch('GET', [], ['before_event' => (string)$first['history']['next']]);
    test_assert_same(200, $earlier[0]); $save('earlier', $earlier[1]);
    test_assert_true(!str_contains($earlier[1], 'Earlier recorded activity'));
    test_assert_true(!str_contains($earlier[1], 'hidden.env'));
    test_assert_same(409, $dispatch('GET', [], ['before_event' => ['bad']])[0]);
    test_assert_same(409, $dispatch('GET', [], ['before_event' => '999999'])[0]);
    $_SESSION['auth_user_id'] = 3;
    $foreign = $dispatch('GET', [], ['before_event' => (string)$first['history']['next']]);
    test_assert_true(!str_contains($foreign[1], 'Website setup requested'));
    $_SESSION['auth_user_id'] = 2;
    $pdo->exec("UPDATE services SET customer_id=2 WHERE id=$service");
    test_assert_same([], $progress->read(1, 1, 2)['history']['events']);
    $pdo->exec("UPDATE services SET customer_id=1 WHERE id=$service");
    echo "Bounded native history is scoped to the current owned service and omits raw messages, unknown event types and foreign cursors.\n";

    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-15 12:00:00')");
    $ended = $dispatch(); test_assert_true(str_contains($ended[1], 'Trial period ended')); $save('ended', $ended[1]);
    test_assert_same(409, $dispatch('POST', $body, [], '/setup')[0]);
    $cancel = ['_csrf' => $body['_csrf'], 'trial_identity' => '2:1', 'terms_sha256' => $hash, 'cancel_trial' => '1'];
    test_assert_same(303, $dispatch('POST', $cancel, [], '/cancel')[0]);
    $canceled = $dispatch(); test_assert_true(str_contains($canceled[1], 'Automatic paid conversion is stopped')); $save('canceled', $canceled[1]);
    test_assert_true(!str_contains($canceled[1], 'action="/trials/1/setup"'));
    foreach (['orders', 'invoices', 'payments', 'websites', 'domains'] as $table) { test_assert_same(0, $counts()[$table]); }
    test_assert_same([], array_values(array_diff(scandir($sites), ['.', '..'])));
    echo "Exact expiry closes setup; cancellation stays available, without billing or website effects.\n";
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00')");
    $_SESSION['auth_user_id']=3;
    $secondService=(new SignupTrialEnrollment($offers))->start(2,1,3,'1',$hash);
    $pdo->prepare("UPDATE services SET status='active' WHERE id=?")->execute([$secondService]);
    $pdo->exec("UPDATE signup_trial_enrollments SET status='active' WHERE customer_id=2");
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-15 12:00:00')");
    $invoice=$app->billing()->convertExpiredSignupTrial(2);
    test_assert_true(is_int($invoice) && $invoice>0);
    $snapshot=$counts();
    $converted=$dispatch();
    test_assert_same(200,$converted[0]);
    test_assert_true(str_contains($converted[1],'href="/billing/invoices/'.$invoice.'"'),'Exact owned conversion invoice link missing');
    test_assert_true(!str_contains($converted[1],'Your trial ended and was paid'));
    test_assert_true(!str_contains($converted[1],'action="/trials/1/cancel"'));
    test_assert_same($snapshot,$counts());
    test_assert_same(0,$counts()['payments']);
    $save('converted',$converted[1]);

    foreach (['foreign invoice','foreign order','wrong service','missing invoice reference'] as $case) {
        $order=(int)$pdo->query('SELECT order_id FROM invoices WHERE id='.(int)$invoice)->fetchColumn();
        $pdo->beginTransaction();
        try {
            match($case) {
                'foreign invoice'=>$pdo->prepare('UPDATE invoices SET customer_id=1 WHERE id=?')->execute([$invoice]),
                'foreign order'=>$pdo->prepare('UPDATE orders SET customer_id=1 WHERE id=?')->execute([$order]),
                'wrong service'=>$pdo->prepare('UPDATE order_items SET service_id=? WHERE order_id=?')->execute([$service,$order]),
                default=>$pdo->exec('UPDATE signup_trial_enrollments SET converted_invoice_id=NULL WHERE customer_id=2'),
            };
            $unverified=$dispatch();
            test_assert_same(200,$unverified[0]);
            test_assert_true(str_contains($unverified[1],'The linked invoice could not be verified.'),$case);
            test_assert_true(!str_contains($unverified[1],'/billing/invoices/'),$case);
            test_assert_true(!str_contains($unverified[1],'an invoice was created'),$case);
            test_assert_same($snapshot,$counts());
            if ($case==='missing invoice reference') { $save('unverified',$unverified[1]); }
        } finally {
            $pdo->rollBack();
        }
    }
    // A credit on the original invoice does not change the agreed monthly
    // rate on the order line. Keep the correct historical record available.
    $pdo->beginTransaction();
    try {
        $pdo->exec("INSERT INTO invoice_items(invoice_id,description,amount,created_at)
            VALUES ($invoice,'Recorded credit',-2,NOW())");
        $pdo->exec("UPDATE invoices SET total_amount=total_amount-2 WHERE id=$invoice");
        test_assert_true(str_contains($dispatch()[1], 'href="/billing/invoices/'.$invoice.'"'));
    } finally {
        $pdo->rollBack();
    }
    // A later renewal can agree on the service, customer and price. It still
    // must not replace the first invoice on the customer's trial record.
    $pdo->beginTransaction();
    try {
        $pdo->exec("INSERT INTO orders(customer_id,order_type,status,total_amount,currency,created_at,updated_at)
            VALUES(2,'renewal','pending',12.70,'USD',NOW(),NOW())");
        $later = (int)$pdo->lastInsertId();
        $pdo->exec("INSERT INTO order_items(order_id,service_id,description,unit_amount,quantity,total_amount,created_at)
            VALUES ($later,$secondService,'Later renewal',12.70,1,12.70,NOW())");
        $pdo->exec("INSERT INTO invoices(customer_id,order_id,status,total_amount,currency,due_at,created_at,updated_at)
            VALUES(2,$later,'unpaid',12.70,'USD',NOW(),NOW(),NOW())");
        $other = (int)$pdo->lastInsertId();
        $pdo->exec("UPDATE signup_trial_enrollments SET converted_invoice_id=$other WHERE customer_id=2");
        $prior = $counts();
        $laterReview = $dispatch();
        test_assert_same(200, $laterReview[0]);
        test_assert_true(str_contains($laterReview[1], 'The linked invoice could not be verified.'));
        test_assert_true(!str_contains($laterReview[1], '/billing/invoices/'));
        test_assert_same($prior, $counts());
    } finally {
        $pdo->rollBack();
    }
    test_assert_true(str_contains($dispatch()[1], 'href="/billing/invoices/'.$invoice.'"'));
    echo "Converted trials link only to the exact owned service invoice; altered bindings and unavailable records fail closed without billing changes.\n";

} finally {
    $server->exec('DROP DATABASE `'.$database.'`'); rmdir($sites);
}
