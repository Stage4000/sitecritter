<?php

declare(strict_types=1);

use App\Application;
use App\Services\AdminPaymentHistory;
use App\Services\AuthService;

return [
    'payment history reads only classified, audited USD Stripe payments for a direct Super admin' => static function (): void {
        $auth = new class extends AuthService {
            public int $actor = 1;
            public function __construct() {}
            public function refreshUser(): ?array { return ['id' => $this->actor, 'roles' => ['admin']]; }
        };
        $app = new class($auth) extends Application {
            public function __construct(private readonly AuthService $identity)
            {
                parent::__construct(['db' => ['dsn' => 'sqlite::memory:', 'user' => null, 'pass' => null,
                    'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]);
            }
            public function auth(): AuthService { return $this->identity; }
        };
        $prior = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $db = $app->db()->pdo();
            $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, is_active INTEGER);
                CREATE TABLE platform_owner (singleton INTEGER PRIMARY KEY, user_id INTEGER);
                CREATE TABLE platform_super_admin_grants (user_id INTEGER PRIMARY KEY);
                CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER);
                CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
                INSERT INTO users VALUES (1,1),(2,1),(3,1);
                INSERT INTO platform_owner VALUES (1,1);
                INSERT INTO platform_super_admin_grants VALUES (2);
                INSERT INTO roles VALUES (1,'admin');
                INSERT INTO user_roles VALUES (1,1),(2,1),(3,1);");
            $history = new AdminPaymentHistory($app);
            $auth->actor = 3;
            test_assert_same(null, $history->recent());
            $auth->actor = 2;
            $_SESSION['customer_support_session'] = ['customer_id' => 1];
            test_assert_same(null, $history->recent());
            unset($_SESSION['customer_support_session']);
            test_assert_same(['available' => false, 'rows' => []], $history->recent());

            $db->exec("CREATE TABLE invoices (id INTEGER PRIMARY KEY, currency TEXT, status TEXT, total_amount NUMERIC, paid_at TEXT);
                CREATE TABLE payments (invoice_id INTEGER, amount NUMERIC, gateway TEXT, reference TEXT, paid_at TEXT);
                CREATE TABLE audit_logs (entity_id INTEGER, entity_type TEXT, action TEXT);
                INSERT INTO invoices VALUES
                    (1,'USD','paid',10.05,'2026-01-01'),(2,'USD','paid',24.13,'2026-01-01'),
                    (3,'CAD','paid',45.20,'2026-01-01'),(4,'USD','paid',51,'2026-01-01'),
                    (5,'USD','paid',57,'2026-01-01'),(6,'USD','paid',44,'2026-01-01'),
                    (7,'USD','paid',-1,'2026-01-01'),(8,'USD','paid',7.99,'2026-01-01'),
                    (9,'USD','paid',31,'2026-01-01'),(10,'USD','paid',25,'2026-01-01'),
                    (11,'USD','overdue',61,'2026-01-01'),(12,'USD','paid',71,'2026-01-01'),
                    (13,'USD','paid',80,'2026-01-01'),(14,'USD','paid',91,NULL);
                INSERT INTO audit_logs VALUES
                    (1,'invoice','billing.invoice_paid'),(1,'invoice','billing.invoice_paid'),
                    (2,'invoice','billing.invoice_paid'),(3,'invoice','billing.invoice_paid'),
                    (4,'invoice','billing.invoice_paid'),(5,'order','billing.invoice_paid'),(6,'invoice','billing.invoice_paid'),
                    (7,'invoice','billing.invoice_paid'),(8,'invoice','billing.invoice_paid'),
                    (9,'invoice','billing.invoice_paid'),(10,'invoice','billing.invoice_paid'),
                    (11,'invoice','billing.invoice_paid'),(12,'invoice','billing.invoice_paid'),
                    (13,'invoice','billing.invoice_paid'),(14,'invoice','billing.invoice_paid');");
            $empty = $history->recent();
            test_assert_count(6, $empty['rows']);
            test_assert_same(0, array_sum(array_column($empty['rows'], 'amount_cents')));

            $now = new DateTimeImmutable((string) $db->query('SELECT CURRENT_TIMESTAMP')->fetchColumn(), new DateTimeZone('UTC'));
            $month = $now->modify('first day of this month')->setTime(0, 0);
            $recent = $month->modify('-1 month')->format('Y-m-d H:i:s');
            $begin = $month->modify('-5 months')->format('Y-m-d H:i:s');
            $insert = $db->prepare('INSERT INTO payments VALUES (?, ?, ?, ?, ?)');
            foreach ([
                [1,'10.05','stripe','cs_live_one',$recent],
                [2,'24.13','stripe','cs_live_two',$recent],
                [3,'45.20','stripe','cs_live_foreign',$recent],
                [4,'51.00','stripe','cs_test_ignore',$recent],
                [5,'57.00','stripe','cs_live_not_audited_invoice',$recent],
                [6,'44.00','manual','cs_live_not_stripe',$recent],
                [7,'-1.00','stripe','cs_live_negative_amount',$recent],
                [8,'7.99','stripe','cs_live_oldest',$begin],
                [9,'31.00','stripe','cs_live_outside_range',$month->modify('-6 months')->format('Y-m-d H:i:s')],
                [10,'25.00','stripe','cs_live_future',$now->modify('+1 day')->format('Y-m-d H:i:s')],
                [11,'61.00','stripe','cs_live_overdue',$recent],
                [12,'70.99','stripe','cs_live_wrong_amount',$recent],
                [13,'80.00','stripe','cs_live_first_unclear',$recent],
                [13,'80.00','stripe','cs_live_second_unclear',$recent],
                [14,'91.00','stripe','cs_live_unsaved_invoice_date',$recent],
            ] as $payment) { $insert->execute($payment); }

            $result = $history->recent();
            test_assert_same(true, $result['available']);
            test_assert_same(0, $result['rows'][0]['amount_cents']);
            test_assert_same($month->modify('-1 month')->format('Y-m'), $result['rows'][1]['month']);
            test_assert_same(3418, $result['rows'][1]['amount_cents']);
            test_assert_same(2, $result['rows'][1]['payment_count']);
            test_assert_same(799, $result['rows'][5]['amount_cents']);

            // Render the exact dashboard template without accessing a real billing ledger.
            $render = static function (?array $paymentHistory): string {
                $metrics = array_fill_keys(['customers','services','unpaid_invoices','overdue_invoices','queued_jobs','mailboxes',
                    'subscriptions','pending_domains','expiring_registered_domains','failed_mailboxes','queued_notifications',
                    'failed_notifications','unconfirmed_notifications','expiring_certificates','incomplete_certificate_dates','open_operator_alerts'], 0);
                $alerts = $jobs = [];
                ob_start();
                require dirname(__DIR__, 2) . '/views/admin/dashboard.php';
                return (string) ob_get_clean();
            };
            $html = $render($result);
            test_assert_true(str_contains($html, 'Recorded Stripe payments (USD)'));
            test_assert_true(str_contains($html, '34.18') && str_contains($html, 'value="3418"'));
            test_assert_true(str_contains($html, 'not account for refunds') && !str_contains($html, 'cs_live_one'));
            test_assert_true(str_contains($render($empty), 'No eligible payments were recorded'));
            test_assert_true(str_contains($render(['available' => false, 'rows' => []]), 'temporarily unavailable'));
            $db->exec('DELETE FROM platform_super_admin_grants WHERE user_id = 2');
            test_assert_same(null, $history->recent());
            test_assert_true(!str_contains($render(null), 'Recorded Stripe payments (USD)'));
        } finally {
            $_SESSION = $prior;
        }
    },
];
