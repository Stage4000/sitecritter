<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AdminCustomerPreviewController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\ServiceQueryService;

$fixture = static function (callable $exercise): void {
    $auth = new class extends AuthService {
        /** @var array<mixed>|null */
        public ?array $current = ['id' => 73, 'roles' => ['admin']];
        public function __construct() {}
        public function user(): ?array { return $this->current; }
    };
    $audit = new class extends AuditService {
        /** @var list<array{int|null,string,string,int|null}> */
        public array $events = [];
        public bool $fail = false;
        public function __construct() {}
        public function log(?int $actorUserId, string $action, string $entityType, ?int $entityId = null, array $context = []): void
        {
            if ($this->fail) {
                throw new RuntimeException('Synthetic audit failure');
            }
            $this->events[] = [$actorUserId, $action, $entityType, $entityId];
        }
    };
    $details = new class extends ServiceQueryService {
        /** @var list<int> */
        public array $seen = [];
        public function __construct() {}
        public function customerDetail(int $customerId): ?array
        {
            $this->seen[] = $customerId;
            return [
                'billing_email' => 'private-marker@example.test',
                'services' => [
                    ['product_name' => 'Service ' . $customerId, 'plan_name' => 'Test plan', 'status' => 'active'],
                ],
                'invoices' => [
                    ['status' => 'unpaid', 'total_amount' => '41.00', 'due_at' => '2030-01-02'],
                ],
            ];
        }
    };
    $app = new class($auth, $audit, $details) extends Application {
        public function __construct(
            private readonly AuthService $identity,
            private readonly AuditService $auditLog,
            private readonly ServiceQueryService $detailQuery
        ) {
            parent::__construct([
                'db' => ['dsn' => 'sqlite::memory:', 'user' => null, 'pass' => null,
                    'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
                'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
            ]);
        }
        public function auth(): AuthService { return $this->identity; }
        public function audit(): AuditService { return $this->auditLog; }
        public function services(): ServiceQueryService { return $this->detailQuery; }
    };
    $pdo = $app->db()->pdo();
    $pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT NOT NULL, status TEXT NOT NULL)');
    $insert = $pdo->prepare('INSERT INTO customers (id, name, status) VALUES (?, ?, ?)');
    $insert->execute([10, 'Customer <One>', 'active']);
    $insert->execute([20, 'Other customer', 'active']);
    $insert->execute([30, 'Inactive customer', 'inactive']);
    $session = $_SESSION ?? [];
    try {
        $_SESSION = ['auth_user_id' => 73, '_csrf_token' => 'preview-test-token'];
        $exercise(new AdminCustomerPreviewController($app), $auth, $audit, $details, $pdo);
    } finally {
        $_SESSION = $session;
    }
};

$request = static fn (string $method, string $path, array $body = [], array $route = [], array $query = []): Request =>
    new Request($method, $path, $query, $body, '', [], [], $route);
$part = static fn (Response $response, string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);

return [
    'customer preview starts, shows scoped escaped data without controls, and ends as the original admin' =>
    static function () use ($fixture, $request, $part): void {
        $fixture(static function ($controller, $auth, $audit, $details) use ($request, $part): void {
            $start = $controller->start($request('POST', '/admin/customers/10/preview', ['_csrf' => 'preview-test-token'], ['id' => '10']));
            test_assert_same(303, $part($start, 'status'));
            test_assert_same('/admin/customer-preview', $part($start, 'headers')['Location']);
            test_assert_same(73, $_SESSION['auth_user_id']);
            $marker = $_SESSION[AdminCustomerPreviewController::SESSION_KEY];
            test_assert_same(73, $marker['actor_id']);
            test_assert_same(10, $marker['customer_id']);
            test_assert_true($marker['expires_at'] > time() && $marker['expires_at'] <= time() + 600);

            $render = $controller->show($request('GET', '/admin/customer-preview'));
            test_assert_same(200, $part($render, 'status'));
            test_assert_same('private, no-store, max-age=0', $part($render, 'headers')['Cache-Control']);
            $body = $part($render, 'body');
            test_assert_true(str_contains($body, 'Customer &lt;One&gt;') && str_contains($body, 'Service 10'));
            test_assert_true(str_contains($body, '/admin/customer-preview/end'));
            test_assert_same(1, substr_count($body, '<form '));
            test_assert_same(1, substr_count($body, '<button '));
            test_assert_true(str_contains($body, 'Read only.') && str_contains($body, 'Services to review'));
            test_assert_true(!str_contains($body, '<a ') && !str_contains($body, '<script'));
            test_assert_true(str_contains($body, 'Test plan') && str_contains($body, '2030-01-02'));
            test_assert_true(!str_contains($body, '/billing/checkout') && !str_contains($body, 'private-marker'));
            test_assert_same([10], $details->seen);

            $end = $controller->end($request('POST', '/admin/customer-preview/end', ['_csrf' => 'preview-test-token']));
            test_assert_same(303, $part($end, 'status'));
            test_assert_same('/admin/customers/10', $part($end, 'headers')['Location']);
            test_assert_same(73, $_SESSION['auth_user_id']);
            test_assert_true(!isset($_SESSION[AdminCustomerPreviewController::SESSION_KEY]));
            test_assert_same([
                [73, 'customer.preview_started', 'customer', 10],
                [73, 'customer.preview_ended', 'customer', 10],
            ], $audit->events);
        });
    },
    'customer preview refuses invalid starts and does not follow a foreign target during active preview' =>
    static function () use ($fixture, $request, $part): void {
        $fixture(static function ($controller, $auth, $audit, $details) use ($request, $part): void {
            $start = static fn (mixed $id, array $body, array $query = []): Response =>
                $controller->start($request('POST', '/admin/customers/preview', $body, ['id' => $id], $query));
            $token = ['_csrf' => 'preview-test-token'];
            test_assert_same(403, $part($start('10', [], $token), 'status'));
            test_assert_same(403, $part($start('10', ['_csrf' => ['preview-test-token']]), 'status'));
            foreach (['0', '10x', '99', '30'] as $invalid) {
                test_assert_same(404, $part($start($invalid, $token), 'status'));
            }
            test_assert_same([], $audit->events);
            test_assert_same(303, $part($start('10', $token), 'status'));
            test_assert_same(303, $part($start('20', $token), 'status'));
            $render = $controller->show($request('GET', '/admin/customer-preview', [], ['id' => '20'], ['customer_id' => '20']));
            test_assert_true(str_contains($part($render, 'body'), 'Service 10'));
            test_assert_true(!str_contains($part($render, 'body'), 'Other customer'));
            test_assert_same([10], $details->seen);
            test_assert_same([[73, 'customer.preview_started', 'customer', 10]], $audit->events);
        });
    },
    'customer preview denies unauthenticated or revoked roles, mismatched actors and expired privileges' =>
    static function () use ($fixture, $request, $part): void {
        $fixture(static function ($controller, $auth, $audit, $details) use ($request, $part): void {
            $show = $request('GET', '/admin/customer-preview');
            $seed = static function (int $actor, int $expires): void {
                $_SESSION[AdminCustomerPreviewController::SESSION_KEY] = ['actor_id' => $actor, 'customer_id' => 10, 'expires_at' => $expires];
            };
            foreach ([null, ['id' => 73, 'roles' => ['customer']]] as $identity) {
                $auth->current = $identity;
                $seed(73, time() + 100);
                $denied = $controller->show($show);
                test_assert_same(403, $part($denied, 'status'));
                test_assert_same('private, no-store, max-age=0', $part($denied, 'headers')['Cache-Control']);
                test_assert_true(!isset($_SESSION[AdminCustomerPreviewController::SESSION_KEY]));
            }
            $auth->current = ['id' => 73, 'roles' => ['admin']];
            foreach ([[74, time() + 100], [73, time() - 1]] as [$actor, $expiry]) {
                $seed($actor, $expiry);
                test_assert_same('/admin/customers', $part($controller->show($show), 'headers')['Location']);
                test_assert_true(!isset($_SESSION[AdminCustomerPreviewController::SESSION_KEY]));
            }
            test_assert_same([], $details->seen);
            test_assert_same([], $audit->events);
        });
    },
    'customer preview fails closed on audit errors at either boundary' =>
    static function () use ($fixture, $request, $part): void {
        $fixture(static function ($controller, $auth, $audit) use ($request, $part): void {
            $token = ['_csrf' => 'preview-test-token'];
            $start = $request('POST', '/admin/customers/10/preview', $token, ['id' => '10']);
            $audit->fail = true;
            test_assert_same(503, $part($controller->start($start), 'status'));
            test_assert_true(!isset($_SESSION[AdminCustomerPreviewController::SESSION_KEY]));
            $audit->fail = false;
            test_assert_same(303, $part($controller->start($start), 'status'));
            $audit->fail = true;
            test_assert_same(503, $part($controller->end($request('POST', '/admin/customer-preview/end', $token)), 'status'));
            test_assert_true(!isset($_SESSION[AdminCustomerPreviewController::SESSION_KEY]));
        });
    },
];
