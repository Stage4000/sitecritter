<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';

use App\Application;
use App\Controllers\AdminSignupTrialOffersController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AdminTrialEnrollments;
use App\Services\SignupTrialEnrollment;
use App\Services\SignupTrialTerms;

final class TrialMonitorStatement extends PDOStatement
{
    public static ?Closure $afterRead = null;
    protected function __construct() {}
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = parent::fetchAll($mode, ...$args);
        if (str_starts_with($this->queryString, 'SELECT e.customer_id') && self::$afterRead !== null) {
            $callback = self::$afterRead; self::$afterRead = null; $callback();
        }
        return $rows;
    }
}
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB configuration is required.\n"); exit(1);
}
$server = new PDO($dsn, (string)getenv('MIGRATION_TEST_USER'), (string)getenv('MIGRATION_TEST_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_trial_monitor_'.bin2hex(random_bytes(8)); $server->exec('CREATE DATABASE `'.$database.'`');
$prior = $_SESSION ?? [];
try {
    $config = ['name' => 'Synthetic trial monitor', 'url' => 'https://fixture.invalid',
        'paths' => ['views' => dirname(__DIR__, 2).'/views'], 'billing' => ['signup_trials_enabled' => false],
        'db' => ['dsn' => $dsn.';dbname='.$database, 'user' => (string)getenv('MIGRATION_TEST_USER'),
            'pass' => (string)getenv('MIGRATION_TEST_PASSWORD'), 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_STATEMENT_CLASS => [TrialMonitorStatement::class]]]];
    $app = new Application($config); $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2).'/migrations/*.sql') ?: [] as $file) { $pdo->exec((string)file_get_contents($file)); }
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00');
        INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO users(id,name,email,password_hash,is_active,created_at,updated_at) VALUES
            (1,'Owner','owner@example.invalid','fixture',1,NOW(),NOW()),(2,'Delegate','delegate@example.invalid','fixture',1,NOW(),NOW()),
            (3,'Ordinary','ordinary@example.invalid','fixture',1,NOW(),NOW()),(4,'Customer','customer@example.invalid','fixture',1,NOW(),NOW());
        INSERT INTO user_roles VALUES(1,1,NOW()),(2,1,NOW()),(3,1,NOW()),(4,2,NOW());
        UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1;
        INSERT INTO platform_super_admin_grants(user_id,granted_at) VALUES(2,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Original website','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Original plan',12.70,NOW(),NOW());
        INSERT INTO signup_trial_offers(plan_id,trial_days,revision,enabled,updated_by,created_at,updated_at) VALUES(1,14,1,1,1,NOW(),NOW())");
    $enrollmentConfig = $config; $enrollmentConfig['billing']['signup_trials_enabled'] = true;
    $enrollment = new Tests\Support\TrialLedgerApplication($enrollmentConfig); $enrollment->db()->pdo()->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-01 12:00:00')");
    $hash = SignupTrialTerms::fromPlan(['id' => 1, 'name' => 'Original plan', 'product_name' => 'Original website',
        'service_type' => 'website_hosting', 'plan_active' => 1, 'product_active' => 1, 'price_monthly' => '12.70', 'currency' => 'USD'], 14, 1)->snapshot()['terms_sha256'];
    $services = [];
    foreach (range(101, 136) as $id) {
        $name = $id === 132 ? '100%_! Café <script>unsafe()</script>' : 'Customer '.$id;
        $pdo->prepare('INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(?,?,?,NOW(),NOW())')->execute([$id, $name, 'customer-'.$id.'@example.invalid']);
        $pdo->prepare('INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES(?,?,?,?,\'fixture\',1,NOW(),NOW())')->execute([$id+1000, $id, $name, 'customer-'.$id.'@example.invalid']);
        $pdo->prepare('INSERT INTO user_roles VALUES(?,2,NOW())')->execute([$id+1000]); $_SESSION = ['auth_user_id' => $id+1000];
        $services[$id] = (new SignupTrialEnrollment($enrollment))->start($id, 1, $id+1000, '1', $hash);
    }
    $pdo->exec('DELETE FROM services WHERE id='.$services[101]);
    $pdo->exec("UPDATE signup_trial_enrollments SET status='active' WHERE customer_id IN(102,105,106,110);
        UPDATE services SET status='failed' WHERE customer_id=102;
        UPDATE services SET customer_id=106 WHERE id=".$services[105].";
        UPDATE subscriptions SET current_amount=99.99 WHERE customer_id=106;
        UPDATE signup_trial_enrollments SET status='canceled',canceled_at=UTC_TIMESTAMP() WHERE customer_id=104;
        UPDATE services SET billing_status='trial_canceled' WHERE customer_id=104;
        UPDATE subscriptions SET status='canceled' WHERE customer_id=104;
        UPDATE signup_trial_enrollments SET terms_sha256=REPEAT('b',64) WHERE customer_id=107;
        UPDATE signup_trial_enrollments SET accepted_terms=JSON_OBJECT('private_operator_note',REPEAT('x',12000)) WHERE customer_id=108;
        UPDATE services SET status='runtime_ready' WHERE customer_id=110;
        UPDATE services SET status='active' WHERE customer_id=103;
        UPDATE signup_trial_enrollments SET status='active' WHERE customer_id=103");
    // Use the real conversion transaction, including its original service line
    // and audit receipt. The monitor itself runs with new trials turned off.
    $enrollment->db()->pdo()->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-15 12:00:00')");
    $invoice = $enrollment->billing()->convertExpiredSignupTrial(103);
    test_assert_true(is_int($invoice) && $invoice > 0);
    $order = (int)$pdo->query('SELECT order_id FROM invoices WHERE id='.$invoice)->fetchColumn();
    $pdo->exec("UPDATE invoices SET status='paid' WHERE id=$invoice;
        UPDATE orders SET status='paid' WHERE id=$order");
    $pdo->exec("UPDATE signup_trial_enrollments SET status='converted',converted_at=UTC_TIMESTAMP() WHERE customer_id=109;
        UPDATE plans SET name='Changed catalog plan',price_monthly=99.99 WHERE id=1;
        UPDATE products SET name='Changed catalog product' WHERE id=1");
    $signIn = static function(?int $id) use ($app): void { $app->auth()->logout(); $_SESSION = ['_csrf_token' => 'monitor-fixture']; if ($id !== null) { $_SESSION['auth_user_id'] = $id; } };
    $app->router()->get('/admin/trial-offers', [AdminSignupTrialOffersController::class, 'index']);
    $dispatch = static function(array $query = []) use ($app): array {
        $r = $app->router()->dispatch(new Request('GET', '/admin/trial-offers', $query + ['view' => 'enrollments'], [], '', []), $app);
        return [(new ReflectionProperty(Response::class, 'status'))->getValue($r), (new ReflectionProperty(Response::class, 'body'))->getValue($r), (new ReflectionProperty(Response::class, 'headers'))->getValue($r)];
    };
    $snapshot = static function() use ($pdo): array {
        $rows = []; foreach (['customers', 'services', 'subscriptions', 'signup_trial_enrollments', 'jobs', 'audit_logs', 'service_events', 'invoices', 'orders', 'payments'] as $table) { $rows[$table] = $pdo->query('SELECT * FROM '.$table)->fetchAll(); } return $rows;
    };
    $save = static function(string $name, string $html): void { $dir = getenv('ADMIN_TRIAL_HTML_DIR'); if (is_string($dir) && $dir !== '') { file_put_contents($dir.'/'.$name.'.html', $html); } };
    $before = $snapshot();
    foreach ([null, 3, 4] as $denied) { $signIn($denied); test_assert_same(403, $dispatch()[0]); }
    $signIn(1);
    foreach (['customer_support_session', 'admin_customer_preview'] as $mode) { $_SESSION[$mode] = []; test_assert_same(403, $dispatch()[0]); unset($_SESSION[$mode]); }
    $signIn(2); test_assert_same(200, $dispatch()[0]);
    TrialMonitorStatement::$afterRead = static function() use ($pdo): void { $pdo->exec('DELETE FROM platform_super_admin_grants WHERE user_id=2'); };
    $revoked = $dispatch(); test_assert_same(403, $revoked[0]); test_assert_true(!str_contains($revoked[1], 'customer-136'));
    $pdo->exec('INSERT INTO platform_super_admin_grants(user_id,granted_at) VALUES(2,NOW())');
    $signIn(1); TrialMonitorStatement::$afterRead = static function(): void { $_SESSION['admin_customer_preview'] = []; };
    test_assert_same(403, $dispatch()[0]); unset($_SESSION['admin_customer_preview']);
    echo "Direct owner/delegate reads require current authority before and after the data query; ordinary/customer/switched/revoked sessions cannot receive records.\n";

    $filters = AdminTrialEnrollments::filters(null, null, null); $read = new AdminTrialEnrollments($app);
    $first = $read->read($filters); test_assert_same(25, count($first['records'])); test_assert_true(is_string($first['next']));
    parse_str((string)parse_url($first['next'], PHP_URL_QUERY), $next);
    $second = $read->read(AdminTrialEnrollments::filters($next['state'], $next['q'], $next['before']));
    test_assert_same(11, count($second['records'])); test_assert_same(null, $second['next']);
    $ids = array_merge(array_column($first['records'], 'customer_id'), array_column($second['records'], 'customer_id'));
    test_assert_same(range(136, 101), $ids); $save('all', $dispatch()[1]); $save('earlier', $dispatch($next)[1]);
    $literal = $dispatch(['q' => '100%_! Café']); test_assert_same(200, $literal[0]);
    test_assert_true(str_contains($literal[1], '&lt;script&gt;unsafe()&lt;/script&gt;'));
    test_assert_true(!str_contains($literal[1], 'Customer 136'));
    test_assert_true(str_contains($literal[1], 'href="/admin/services/'.$services[132].'"'));
    $save('search', $literal[1]);
    $attention = $read->read(AdminTrialEnrollments::filters('attention', '', null));
    test_assert_same([109,106,105,102,101], array_column($attention['records'], 'customer_id')); $save('attention', $dispatch(['state' => 'attention'])[1]);
    test_assert_true(str_contains($dispatch(['state' => 'attention'])[1], 'Subscription rate differs from the recorded accepted terms.'));
    $foreign = array_values(array_filter($attention['records'], static fn(array $r): bool => $r['customer_id'] === 105))[0];
    test_assert_same(null, $foreign['service_id']);
    $attentionBody = $dispatch(['state' => 'attention'])[1];
    foreach ([101,105] as $missing) {
        test_assert_same(1,preg_match('/aria-labelledby="trial-record-'.$missing.'">(.*?)<\/section>/s',$attentionBody,$recordCard));
        test_assert_true(!str_contains($recordCard[1], 'href="/admin/services/'));
    }

    $html = $dispatch(['state' => 'converted'])[1]; test_assert_true(str_contains($html, 'Original invoice unavailable'));
    test_assert_true(str_contains($html, 'href="/admin/customers/103#invoice-'.$invoice.'"'));
    test_assert_same(1,preg_match('/aria-labelledby="trial-record-109">(.*?)<\/section>/s',$html,$recordCard));
    test_assert_true(!str_contains($recordCard[1], '#invoice-'));
    $save('converted', $html);
    // The customer invoice directory joins customer-owned orders. A damaged
    // historical order must not turn the saved conversion into a misleading link.
    $pdo->exec('UPDATE orders SET customer_id=104 WHERE id='.$order);
    $unlinked = $dispatch(['state'=>'converted'])[1];
    test_assert_true(!str_contains($unlinked,'href="/admin/customers/103#invoice-'.$invoice.'"'));
    test_assert_true(str_contains($unlinked,'#'.$invoice.' · Paid'));
    test_assert_true(str_contains($dispatch(['state'=>'attention'])[1], 'aria-labelledby="trial-record-103"'));
    $pdo->exec('UPDATE orders SET customer_id=103 WHERE id='.$order);

    $receipt = "entity_type='service' AND entity_id=".$services[103]." AND action='billing.signup_trial_converted'";
    foreach ([
        'initial purchase' => "UPDATE orders SET order_type='initial' WHERE id=$order",
        'wrong website' => "UPDATE order_items SET service_id=".$services[104]." WHERE order_id=$order",
        'missing line' => "DELETE FROM order_items WHERE order_id=$order",
        'changed rate' => "UPDATE order_items SET unit_amount=12.71 WHERE order_id=$order",
        'missing audit' => "DELETE FROM audit_logs WHERE $receipt",
        'malformed audit' => "UPDATE audit_logs SET context_json='private_operator_note' WHERE $receipt",
        'wrong owner' => "UPDATE audit_logs SET context_json=JSON_SET(context_json, '$.customer_id',104) WHERE $receipt",
        'changed acceptance' => "UPDATE audit_logs SET context_json=JSON_SET(context_json, '$.terms_sha256',REPEAT('0',64)) WHERE $receipt",
        'ambiguous conversion' => "INSERT INTO audit_logs(action,entity_type,entity_id,context_json,created_at)
            SELECT action,entity_type,entity_id,context_json,created_at FROM audit_logs WHERE $receipt",
    ] as $case => $change) {
        $pdo->beginTransaction();
        try {
            $pdo->exec($change);
            $issues = $read->read(AdminTrialEnrollments::filters('attention', '', null));
            test_assert_same([109,106,105,103,102,101], array_column($issues['records'], 'customer_id'), $case);
            $review = $dispatch(['state'=>'attention', 'q'=>'Customer 103'])[1];
            test_assert_true(str_contains($review, 'Check the original invoice'), $case);
            test_assert_true(str_contains($review, 'href="/admin/customers/103"'), $case);
            test_assert_true(!str_contains($review, '#invoice-') && !str_contains($review,'private_operator_note'), $case);
            if ($case === 'initial purchase') { $save('conversion-review', $review); }
        } finally {
            $pdo->rollBack();
        }
    }
    test_assert_true(str_contains($dispatch(['state'=>'converted'])[1], 'href="/admin/customers/103#invoice-'.$invoice.'"'));


    $earlier = $dispatch($next)[1]; test_assert_true(str_contains($earlier, 'Accepted terms need review'));
    test_assert_true(!str_contains($earlier, 'private_operator_note')); test_assert_true(str_contains($earlier, '$12.70 USD per month'));
    test_assert_true(!str_contains($earlier, 'Changed catalog'));
    test_assert_true(str_contains($earlier, '<form method="get" action="/admin/trial-offers"'));
    echo "Stable tied-date keyset paging, literal wildcard/Unicode search and filters before LIMIT preserve original accepted prices and expose missing/foreign/inconsistent records conservatively.\n";

    foreach ([['state' => []], ['q' => []], ['q' => str_repeat('x',121)], ['before' => 'bad']] as $bad) { test_assert_same(422, $dispatch($bad)[0]); }
    $empty = $dispatch(['q' => 'No such customer']); test_assert_true(str_contains($empty[1], 'No trial records match')); $save('empty', $empty[1]);
    $pdo->exec("SET timestamp=UNIX_TIMESTAMP('2026-12-15 12:00:00')");
    $ended = $dispatch(['state' => 'ended']); test_assert_true(str_contains($ended[1], 'Trial period ended')); $save('ended', $ended[1]);
    test_assert_same($before, $snapshot());
    foreach (['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex'] as $key => $value) { test_assert_true(str_contains($ended[2][$key], $value)); }
    $pdo->exec('RENAME TABLE signup_trial_enrollments TO fixture_hidden_trials'); test_assert_same(503, $dispatch()[0]);
    $pdo->exec('RENAME TABLE fixture_hidden_trials TO signup_trial_enrollments'); test_assert_same(200, $dispatch()[0]);
    echo "Invalid filters recover privately, exact database UTC expiry is observed, missing storage returns503, public trial flag stays off, and all business rows remain unchanged.\n";
} finally {
    TrialMonitorStatement::$afterRead = null; $_SESSION = $prior; $server->exec('DROP DATABASE `'.$database.'`');
}
