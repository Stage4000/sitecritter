<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AdminRawHostingAccessController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\RawHostingAccess;

return [
    'raw hosting customer details separate approval, offer configuration and account status' => static function (): void {
        $render = static function (?bool $rawHostingAccess, string $rawHostingOfferState, string $status): string {
            $customer = ['id' => 101, 'name' => 'Pilot fixture', 'billing_email' => 'pilot@example.invalid', 'status' => $status,
                'services' => [], 'invoices' => [], 'subscriptions' => [], 'domains' => []];
            $rawHostingApprovalReceipt = str_repeat('a', 64);
            ob_start();
            require dirname(__DIR__, 2) . '/views/admin/customer-detail.php';
            return (string) ob_get_clean();
        };
        $paused = $render(false, 'paused', 'active');
        test_assert_true(str_contains($paused, 'Pilot sales are paused.') && str_contains($paused, 'Record raw hosting approval'));
        $configured = $render(true, 'configured', 'active');
        test_assert_true(str_contains($configured, 'This does not verify that hosting is ready.'));
        test_assert_true(str_contains($configured, 'action="/admin/customers/101/raw-hosting-access"') && str_contains($configured, 'value="revoke"'));
        test_assert_true(str_contains($configured, 'name="approval_receipt" value="' . str_repeat('a', 64) . '"'));
        test_assert_true(str_contains($configured, 'platform owner agrees to manage it'));
        test_assert_true(str_contains($configured, 'does not give the customer direct file or database access'));
        test_assert_true(str_contains($configured, 'Removing it does not cancel existing orders or invoices'));
        $suspended = $render(true, 'configured', 'suspended');
        test_assert_true(str_contains($suspended, 'This account is not active and cannot place new orders'));
        test_assert_true(!str_contains($render(false, 'paused', 'suspended'), 'raw-hosting-access-heading'));
        test_assert_true(!str_contains($render(null, 'configured', 'active'), 'raw-hosting-access-heading'));
        test_assert_true(str_contains($render(true, 'unknown', 'active'), 'Offer availability could not be verified.'));
        foreach ([
            'plan_inactive_or_missing'=>'selected plan or its product is missing or inactive',
            'plan_not_eligible'=>'not a paid custom hosting pilot plan without Builder',
            'unsupported_price'=>'price or billing terms cannot be used',
            'runtime_recovery_unavailable'=>'File or database recovery is not available',
            'runtime_operations_unavailable'=>'cannot yet provision, suspend and reactivate',
        ] as $blocker=>$expected) {
            $blocked = $render(true, $blocker, 'active');
            test_assert_true(str_contains($blocked, $expected));
            test_assert_true(!str_contains($blocked, $blocker));
            test_assert_true(!str_contains($blocked, 'The pilot offer is configured.'));
        }
    },
    'Raw hosting approvals default off, commute with retries, respect direct admin scope and do not affect services' => static function (): void {
        $savedSession = $_SESSION ?? [];
        $_SESSION = ['_csrf_token' => 'raw-test-token'];
        try {
            $app = new class(['db' => ['dsn' => 'sqlite::memory:', 'user' => null, 'pass' => null, 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]) extends Application {
                /** @var array<mixed>|null */
                public ?array $actor = ['id' => 9, 'roles' => ['admin']];
                public function auth(): AuthService
                {
                    return new class($this) extends AuthService {
                        public function __construct(private readonly Application $fixture) { parent::__construct($fixture); }
                        public function user(): ?array { return $this->refreshUser(); }
                        public function refreshUser(): ?array
                        {
                            /** @var mixed $fixture */
                            $fixture = $this->fixture;
                            return $fixture->actor;
                        }
                    };
                }
            };
            $pdo = $app->db()->pdo();
            $clock = static fn (): string => '2026-12-04 00:00:00';
            if ($pdo instanceof \Pdo\Sqlite) {
                $pdo->createFunction('NOW', $clock, 0);
            } else {
                $pdo->sqliteCreateFunction('NOW', $clock, 0);
            }
            $pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, status TEXT, raw_hosting_approval_revision INTEGER NOT NULL DEFAULT 0);
                INSERT INTO customers (id,status) VALUES (1, 'active'), (2, 'active'), (3, 'suspended');
                CREATE TABLE customer_raw_hosting_access (customer_id INTEGER PRIMARY KEY, approved_by INTEGER, approved_at TEXT);
                CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER, status TEXT, builder_enrolled INTEGER);
                INSERT INTO services VALUES (111, 1, 'active', 0), (222, 2, 'active', 1);
                CREATE TABLE audit_logs (actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT, created_at TEXT)");
            $status = new ReflectionProperty(Response::class, 'status');
            $controller = new AdminRawHostingAccessController($app);
            $policy = new RawHostingAccess($app);
            $app->router()->post('/admin/customers/{id}/raw-hosting-access', [AdminRawHostingAccessController::class, 'update']);
            $app->actor = null;
            $routeResponse = $app->router()->dispatch(new Request('POST', '/admin/customers/1/raw-hosting-access', [],
                ['access' => 'grant'], '', []), $app);
            test_assert_same(403, (int) $status->getValue($routeResponse), 'The registered POST route must resolve before its admin guard.');
            $app->actor = ['id' => 9, 'roles' => ['admin']];
            $run = static function (int $id, mixed $action, string $csrf = 'raw-test-token', ?string $receipt = null) use ($controller, $status, $policy): int {
                $path = '/admin/customers/' . $id . '/raw-hosting-access';
                $receipt ??= $policy->review($id)['receipt'] ?? '';
                return (int) $status->getValue($controller->update(new Request('POST', $path, [],
                    ['access' => $action, '_csrf' => $csrf, 'approval_receipt' => $receipt], '', [], [], ['id' => (string) $id])));
            };
            $check = static function (bool $predicate, string $message): void {
                if (!$predicate) { throw new RuntimeException($message); }
            };
            $services = $pdo->query('SELECT * FROM services ORDER BY id')->fetchAll();
            $check(!$policy->approved(1) && !$policy->approved(2), 'Approvals are opt-in and tenant-specific.');
            $check($run(1, 'grant', 'invalid') === 403 && !$policy->approved(1), 'Invalid token did not grant access.');
            $check($run(1, ['grant']) === 422 && !$policy->approved(1), 'Malformed actions are refused.');
            $check($run(1, 'grant', receipt: '') === 422 && !$policy->approved(1), 'Old forms without receipts are refused.');
            $oldGrant = $policy->review(1)['receipt'];
            $check($run(2, 'grant', receipt: $oldGrant) === 303 && !$policy->approved(2), 'Receipts cannot be reused for another customer.');
            $app->actor = ['id' => 8, 'roles' => ['customer']];
            $check($run(1, 'grant') === 403 && !$policy->approved(1), 'A customer cannot grant access.');
            $app->actor = ['id' => 9, 'roles' => ['admin']];
            foreach (['customer_support_session', 'admin_customer_preview'] as $mode) {
                $_SESSION[$mode] = ['id' => 1];
                $check($run(1, 'grant') === 403 && !$policy->approved(1), 'Switched and preview sessions cannot grant access.');
                unset($_SESSION[$mode]);
            }
            $check($run(3, 'grant') === 303 && !$policy->approved(3), 'A suspended customer cannot be newly approved.');
            $check($run(1, 'grant') === 303 && $policy->approved(1) && !$policy->approved(2), 'Only the selected active account was approved.');
            $oldRevoke = $policy->review(1)['receipt'];
            $check($run(1, 'grant', receipt: $oldGrant) === 303 && (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() === 1, 'A replay does not duplicate the audit event.');
            $beforeRollback = $policy->review(2);
            $pdo->exec("CREATE TRIGGER deny_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'fixture audit unavailable'); END");
            $check($run(2, 'grant') === 303 && $policy->review(2) === $beforeRollback, 'Audit failure must roll back approval and its receipt.');
            $pdo->exec('DROP TRIGGER deny_audit');
            $check($run(1, 'revoke') === 303 && !$policy->approved(1), 'The administrator can revoke approval.');
            $check($run(1, 'grant', receipt: $oldGrant) === 303 && !$policy->approved(1), 'An old grant cannot undo a later revoke even when the label is the same.');
            $check($pdo->query('SELECT * FROM services ORDER BY id')->fetchAll() === $services, 'Existing and Builder services must remain unchanged.');
            $audit = $pdo->query('SELECT actor_user_id, action, entity_id FROM audit_logs ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
            $check(count($audit) === 2 && array_column($audit, 'action') === ['hosting.raw_access_granted','hosting.raw_access_revoked']
                && (int) $audit[0]['actor_user_id'] === 9 && (int) $audit[0]['entity_id'] === 1, 'Audit links the real administrator and selected customer.');
            $check($run(1, 'grant') === 303 && $policy->approved(1), 'A newly reviewed grant succeeds.');
            $check($run(1, 'revoke', receipt: $oldRevoke) === 303 && $policy->approved(1), 'An old revoke cannot remove a newer approval.');
            $check((int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() === 3, 'Only fresh actions changed audit history.');
        } finally {
            $_SESSION = $savedSession;
        }
    },
];
