<?php
declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

return [
    'Invoice recovery never distinguishes a missing record from a different customer’s invoice' => static function (): void {
        $oldSession = $_SESSION ?? [];
        $_SESSION = [];
        try {
            $app = new class([
                'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
                'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
            ]) extends Application {
                public bool $support = false;
                public function auth(): AuthService
                {
                    return new class($this->support) extends AuthService {
                        public function __construct(private readonly bool $support) {}
                        public function refreshUser(): ?array { return ['id' => 1, 'customer_id' => 8]; }
                        public function hasRole(string $role): bool { return $role === 'customer'; }
                        public function inCustomerSupport(): bool { return $this->support; }
                    };
                }
            };
            $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
            $fetch = static function (string $id, mixed $accept = 'text/html,application/xhtml+xml') use ($app, $router): array {
                $reply = $router->dispatch(new Request('GET', '/billing/invoices/' . $id, ['from' => 'private-ref'],
                    [], '', ['HTTP_ACCEPT' => $accept]), $app);
                return array_map(static fn (string $field): mixed => (new ReflectionProperty(Response::class, $field))->getValue($reply),
                    ['status', 'headers', 'body']);
            };
            // A database read error must still provide a safe exit, without depending on the dashboard layout.
            $outage = $fetch('987654');
            $db = $app->db()->pdo();
            $db->exec("CREATE TABLE invoices (id, customer_id, order_id, status, total_amount, currency, due_at, paid_at);
                CREATE TABLE orders (id, customer_id, order_type, status, paid_at);
                CREATE TABLE payments (invoice_id);
                CREATE TABLE invoice_items (id, invoice_id, description, amount);
                INSERT INTO invoices VALUES (987654, 9, 12, 'paid', '28.35', 'USD', '', '');
                INSERT INTO orders VALUES (12, 9, 'initial', 'paid', NULL);
                INSERT INTO invoice_items VALUES (21, 987654, 'Other account charge', '28.35')");
            $hidden = $fetch('987654');
            test_assert_same($hidden, $fetch('123'));
            test_assert_same($hidden, $fetch('0'));
            foreach (['', '*/*', 'application/json', 'text/html;q=0, text/plain', null, ['text/html']] as $accept) {
                test_assert_same('Invoice not found.', $fetch('987654', $accept)[2]);
            }

            $app->support = true;
            $denied = $fetch('987654');
            test_assert_same($denied, $fetch('123'));
            foreach ([403 => $denied, 404 => $hidden, 503 => $outage] as $expected => [$status, $headers, $html]) {
                test_assert_same($expected, $status);
                test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
                test_assert_same('no-referrer', $headers['Referrer-Policy']);
                test_assert_same('noindex, nofollow', $headers['X-Robots-Tag']);
                test_assert_same('nosniff', $headers['X-Content-Type-Options']);
                test_assert_same('text/html; charset=utf-8', $headers['Content-Type'] ?? null);
                test_assert_same(1, substr_count($html, '<h1'));
                test_assert_same(1, substr_count($html, '<a '));
                test_assert_true(str_contains($html, $expected === 403 ? 'href="/dashboard"' : 'href="/dashboard#invoices"'));
                foreach (['<form', 'Other account charge', '28.35', '987654', 'private-ref', 'SQLSTATE'] as $secret) {
                    test_assert_true(!str_contains($html, $secret));
                }
            }
        } finally {
            $_SESSION = $oldSession;
        }
    },
];
