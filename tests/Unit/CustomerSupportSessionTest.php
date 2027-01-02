<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Controllers\CustomerSupportController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\CustomerSupportGrants;

$fixture = static function (callable $exercise): void {
    $app = new class(['db' => ['dsn' => 'sqlite::memory:', 'user' => null, 'pass' => null, 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]) extends Application {
        /** @var array<int,array<mixed>> */
        public array $actors = [
            1 => ['id' => 1, 'roles' => ['admin']],
            2 => ['id' => 2, 'roles' => ['admin']],
            10 => ['id' => 10, 'customer_id' => 100, 'roles' => ['customer']],
            20 => ['id' => 20, 'customer_id' => 200, 'roles' => ['customer']],
        ];
        public bool $enabled = true;
        public bool $failAudit = false;
        public int $unexpectedWrites = 0;
        /** @var list<array<int|null>> */
        public array $builderCalls = [];
        /** @var list<array<mixed>> */
        public array $purchaseCalls = [];
        public ?Closure $afterRender = null;
        /** @var array<string,mixed> */
        public array $rendered = [];
        private ?AuthService $supportTestAuth = null;
        private ?AuditService $supportTestAudit = null;
        public function config(?string $key = null, mixed $default = null): mixed
        {
            return $key === 'customer_support_enabled' ? $this->enabled : parent::config($key, $default);
        }
        public function auth(): AuthService
        {
            return $this->supportTestAuth ??= new class($this, fn (int $id): ?array => $this->actors[$id] ?? null) extends AuthService {
                /** @param Closure(int):(?array) $lookup */
                public function __construct(Application $app, private readonly Closure $lookup) { parent::__construct($app); }
                public function refreshRealUser(): ?array { return ($this->lookup)((int) ($_SESSION['auth_user_id'] ?? 0)); }
            };
        }
        public function builder(): App\Services\BuilderService
        {
            return new class($this) extends App\Services\BuilderService {
                /** @var mixed */
                private $fixture;
                public function __construct(Application $fixture) { $this->fixture = $fixture; }
                public function publishWebsite(int $customerId, int $serviceId, ?int $actorUserId): void
                {
                    if ($customerId !== 100 || $serviceId !== 7) { throw new RuntimeException('Site is not in this workspace.'); }
                    $this->fixture->builderCalls[] = [$customerId, $serviceId, $actorUserId];
                }
            };
        }

        public function billing(): App\Services\BillingService
        {
            return new class($this) extends App\Services\BillingService {
                /** @var mixed */
                private $fixture;
                public function __construct(Application $fixture) { $this->fixture = $fixture; }
                public function stripeCheckoutEnabled(): bool { return true; }
                public function createOrderFromPlan(int $customerId, int $planId, ?int $actorUserId, ?int $parentServiceId = null): int
                {
                    $this->fixture->purchaseCalls[] = ['order', $customerId, $planId, $actorUserId, $parentServiceId];
                    return 91;
                }
                public function startStripeCheckoutForCustomer(int $customerId, int $invoiceId, ?int $actorUserId, ?string $reviewedPrice = null): string
                {
                    test_assert_same($invoiceId . ':USD:9000', $reviewedPrice);
                    $this->fixture->purchaseCalls[] = ['checkout', $customerId, $invoiceId, $actorUserId];
                    if ($invoiceId !== 91 || $customerId !== 100) { throw new RuntimeException('Invoice not available.'); }
                    return 'https://checkout.example.test/fixture';
                }
            };
        }

        public function audit(): AuditService
        {
            return $this->supportTestAudit ??= new class($this, fn (): bool => $this->failAudit) extends AuditService {
                /** @param Closure():bool $fail */
                public function __construct(private readonly Application $testApp, private readonly Closure $fail) { parent::__construct($testApp); }
                public function log(?int $actorUserId, string $action, string $entityType, ?int $entityId = null, array $context = []): void
                {
                    if (($this->fail)()) {
                        throw new RuntimeException('Synthetic audit refusal');
                    }
                    $statement = $this->testApp->db()->prepare('INSERT INTO test_audit (actor, action) VALUES (?, ?)');
                    $statement->execute([$actorUserId, $action]);
                }
            };
        }
        public function render(string $template, array $data = [], int $status = 200): Response
        {
            $this->rendered = $data;
            if ($this->afterRender !== null) {
                ($this->afterRender)();
            }
            return new Response($template, $status);
        }
    };
    $app->db()->pdo()->exec(<<<'SQL'
        CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, status TEXT);
        INSERT INTO customers VALUES (100, 'First tenant', 'active'), (200,'Second tenant', 'active');
        CREATE TABLE users (id INTEGER PRIMARY KEY, customer_id INTEGER, name TEXT, is_active INTEGER);
        INSERT INTO users VALUES (1,NULL,'Agent One',1),(2,NULL,'Agent Two',1),(10,100,'Customer One',1),(20,200,'Customer Two',1);
        CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
        INSERT INTO roles VALUES (1,'admin'),(2,'customer');
        CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER);
        INSERT INTO user_roles VALUES (1,1),(2,1),(10,2),(20,2);
        CREATE TABLE customer_support_codes (digest TEXT PRIMARY KEY, customer_id INTEGER, admin_user_id INTEGER, expires_at INTEGER, used_at INTEGER);
        CREATE TABLE customer_support_grants (id INTEGER PRIMARY KEY, customer_id INTEGER, customer_user_id INTEGER, admin_user_id INTEGER,
          granted_at INTEGER, expires_at INTEGER, opened_at INTEGER, session_expires_at INTEGER, revoked_at INTEGER, ended_at INTEGER,
          access_mode TEXT NOT NULL DEFAULT 'consent');
        CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT);
        INSERT INTO products VALUES (1,'Web hosting');
        CREATE TABLE plans (id INTEGER PRIMARY KEY, name TEXT, product_id INTEGER, builder_enabled INTEGER);
        INSERT INTO plans VALUES (1,'Test plan',1,1);
        CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER, plan_id INTEGER, name TEXT, status TEXT, service_type TEXT, billing_status TEXT);
        INSERT INTO services VALUES (7,100,1,'Allowed website','active','website_hosting','paid'), (8,200,1,'Foreign website','active','website_hosting','paid');
        ALTER TABLE services ADD COLUMN parent_hold_service_id INTEGER;
        ALTER TABLE services ADD COLUMN suspension_reason TEXT;
        CREATE TABLE websites (id INTEGER PRIMARY KEY, service_id INTEGER, builder_enrolled INTEGER);
        INSERT INTO websites VALUES (70,7,1),(80,8,1);
        CREATE TABLE website_pages (id INTEGER PRIMARY KEY, website_id INTEGER, title TEXT, slug TEXT, is_homepage INTEGER,
          current_revision_id INTEGER, published_revision_id INTEGER, updated_at TEXT);
        INSERT INTO website_pages VALUES (71,70,'Allowed page','/keep',1,101,101,NULL),(81,80,'Foreign page','/',1,102,102,NULL);
        CREATE TABLE website_page_revisions (id INTEGER PRIMARY KEY, page_id INTEGER, revision_number INTEGER, content_json TEXT, created_at TEXT);
        INSERT INTO website_page_revisions VALUES
          (101,71,1,'{"theme":{"accent":"#0077ff","other":{}},"sections":[{"type":"hero","heading":"Old","body":"Keep","button":{"url":"/preserve"}},{"type":"form","enabled":true}]}',NULL),
          (102,81,1,'{"sections":[{"type":"hero","heading":"Private other customer"}]}',NULL);
        CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER, order_type TEXT);
        INSERT INTO orders VALUES (1,100,'initial'),(2,200,'initial'),(3,200,'initial');
        ALTER TABLE orders ADD COLUMN status TEXT;
        ALTER TABLE orders ADD COLUMN paid_at TEXT;
        CREATE TABLE invoices (id INTEGER PRIMARY KEY, order_id INTEGER, customer_id INTEGER);
        CREATE TABLE payments (invoice_id INTEGER NOT NULL);
        INSERT INTO invoices VALUES (91,1,100),(92,2,200),(93,3,100);
        CREATE TABLE test_audit (actor INTEGER, action TEXT);
        SQL);
    $app->router()->get('/dashboard', [CustomerController::class, 'dashboard']);
    $app->router()->get('/support/services/{id}', [CustomerSupportController::class, 'service']);
    $app->router()->get('/support/services/{id}/pages/{pageId}', [CustomerSupportController::class, 'draft']);
    $app->router()->post('/support/services/{id}/pages/{pageId}', [CustomerSupportController::class, 'draft']);
    $app->router()->post('/admin/customers/{id}/switch', [CustomerSupportController::class, 'switchAdmin']);
    $app->router()->post('/account/support/grant', [CustomerSupportController::class, 'grant']);
    $app->router()->post('/account/support/{id}/revoke', [CustomerSupportController::class, 'revoke']);
    $app->router()->post('/admin/customers/{id}/support/code', [CustomerSupportController::class, 'code']);
    $app->router()->post('/admin/customers/{id}/support/start', [CustomerSupportController::class, 'start']);
    $app->router()->post('/admin/customer-support/end', [CustomerSupportController::class, 'end']);
    $app->router()->get('/account', static function () use ($app): Response { $app->unexpectedWrites++; return new Response('private profile'); });
    $app->router()->get('/catalog', static fn (): Response => new Response('catalog fixture'));
    $app->router()->post('/orders', [CustomerController::class, 'createOrder']);
    $app->router()->post('/orders/free-website', [CustomerController::class, 'startFreeWebsite']);
    $app->router()->post('/billing/checkout', [CustomerController::class, 'startStripeCheckout']);
    $app->router()->get('/services/{id}', static fn (): Response => new Response('service fixture'));
    $app->router()->get('/services/{id}/builder', static fn (): Response => new Response('builder fixture'));
    $app->router()->post('/services/{id}/builder/publish', [App\Controllers\BuilderController::class, 'publish']);
    $prior = $_SESSION ?? [];
    try {
        $_SESSION = [];
        $exercise($app);
    } finally {
        $_SESSION = $prior;
    }
};

$actor = static function (int $id): void { $_SESSION = ['auth_user_id' => $id, '_csrf_token' => 'support-test-token']; };
$request = static function (Application $app, string $method, string $path, array $body = []): Response {
    return $app->router()->dispatch(new Request($method, $path, [], $body, '', []), $app);
};
$part = static fn (Response $response, string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);
$csrf = ['_csrf' => 'support-test-token'];

return [
    'support sessions use opaque one-use customer consent and preserve the true actor while allowing only scoped reads' =>
    static function () use ($fixture, $actor, $request, $part, $csrf): void {
        $fixture(static function ($app) use ($actor, $request, $part, $csrf): void {
            $actor(1);
            $issued = $request($app, 'POST', '/admin/customers/100/support/code', $csrf);
            test_assert_same(200, $part($issued, 'status'));
            $code = $app->rendered['code'];
            test_assert_true(is_string($code) && strlen($code) === 40);
            $digest = $app->db()->pdo()->query('SELECT digest FROM customer_support_codes')->fetchColumn();
            test_assert_same(hash('sha256', $code), $digest);
            $actor(20);
            $payload = $csrf + ['support_code' => $code, 'confirm_read_only' => 'yes'];
            test_assert_same(403, $part($request($app, 'POST', '/account/support/grant', $payload), 'status'));
            $actor(10);
            test_assert_same(303, $part($request($app, 'POST', '/account/support/grant', $payload), 'status'));
            test_assert_same(403, $part($request($app, 'POST', '/account/support/grant', $payload), 'status'));
            $actor(2);
            $start = $csrf + ['grant_id' => '1'];
            test_assert_same(403, $part($request($app, 'POST', '/admin/customers/100/support/start', $start), 'status'));
            $actor(1);
            test_assert_same(403, $part($request($app, 'POST', '/admin/customers/200/support/start', $start), 'status'));
            test_assert_same('/dashboard', $part($request($app, 'POST', '/admin/customers/100/support/start', $start), 'headers')['Location']);
            test_assert_same(1, $_SESSION['auth_user_id']);
            $app->db()->pdo()->exec("UPDATE services SET suspension_reason = 'internal record only' WHERE id = 7");
            $dashboard = $app->router()->dispatch(new Request('GET', '/dashboard', [
                'service_search' => 'Other', 'website_status' => 'active',
            ], [], '', []), $app);
            test_assert_same(200, $part($dashboard, 'status'));
            test_assert_same('', $app->rendered['serviceSearch']);
            test_assert_same('', $app->rendered['websiteStatus']);
            test_assert_same('private, no-store, max-age=0', $part($dashboard, 'headers')['Cache-Control']);
            test_assert_same(true, $app->rendered['inCustomerSupport']);
            test_assert_same(['Allowed website'], array_column($app->rendered['services'], 'name'));
            $site = $app->rendered['services'][0];
            test_assert_same(1, (int) $site['recorded_website_hold']);
            test_assert_same('on_hold', (new App\Services\SiteHealthChecklist())->displayStatus($site));
            test_assert_same('active', $site['status']);
            test_assert_true(!array_key_exists('suspension_reason', $site) && !array_key_exists('parent_hold_service_id', $site));
            test_assert_same([], $app->rendered['invoices']);
            test_assert_same(false, $app->auth()->inCustomerSupport());
            test_assert_same(200, $part($request($app, 'GET', '/support/services/7'), 'status'));
            test_assert_same(403, $part($request($app, 'GET', '/support/services/7/pages/71'), 'status'));
            test_assert_same(404, $part($request($app, 'GET', '/support/services/8'), 'status'));
            test_assert_same(403, $part($request($app, 'GET', '/account'), 'status'));
            test_assert_same(403, $part($request($app, 'POST', '/orders/free-website', $csrf + ['plan_id'=>'3']), 'status'));
            test_assert_same(403, $part($request($app, 'POST', '/billing/checkout', $csrf), 'status'));
            test_assert_same(0, $app->unexpectedWrites);
            test_assert_same(403, $part($request($app, 'POST', '/admin/customer-support/end'), 'status'));
            test_assert_true(isset($_SESSION[CustomerSupportGrants::SESSION_KEY]));
            test_assert_same('/admin/customers/100', $part($request($app, 'POST', '/admin/customer-support/end', $csrf), 'headers')['Location']);
            test_assert_same(1, $_SESSION['auth_user_id']);
            test_assert_true(!isset($_SESSION[CustomerSupportGrants::SESSION_KEY]));
            test_assert_same(403, $part($request($app, 'POST', '/admin/customers/100/support/start', $start), 'status'));
            $audit = $app->db()->pdo()->query('SELECT actor, action FROM test_audit ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
            test_assert_same([1, 10, 1, 1], array_map('intval', array_column($audit, 'actor')));
            test_assert_same(['customer.support_code_issued','customer.support_granted','customer.support_started','customer.support_ended'], array_column($audit, 'action'));
        });
    },
    'support sessions fail closed for revocation, expiry, role changes, disabled configuration, or unverified audit' =>
    static function () use ($fixture, $actor, $request, $part, $csrf): void {
        $fixture(static function ($app) use ($actor, $request, $part, $csrf): void {
            $grants = new CustomerSupportGrants($app);
            $app->enabled = false;
            $actor(1);
            test_assert_same(404, $part($request($app, 'POST', '/admin/customers/100/support/code', $csrf), 'status'));
            $app->enabled = true;
            $app->failAudit = true;
            test_assert_same(503, $part($request($app, 'POST', '/admin/customers/100/support/code', $csrf), 'status'));
            test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM customer_support_codes')->fetchColumn());
            $app->failAudit = false;
            $create = static function (int $id) use ($grants, $actor): void {
                $grants->grant(10, 100, $grants->issueCode(1, 100));
                $actor(1);
                $_SESSION[CustomerSupportGrants::SESSION_KEY] = $grants->start($id, 1, 100);
            };
            $create(1);
            $adminSession = $_SESSION;
            $actor(20);
            test_assert_same(403, $part($request($app, 'POST', '/account/support/1/revoke', $csrf), 'status'));
            $actor(10);
            test_assert_same(303, $part($request($app, 'POST', '/account/support/1/revoke', $csrf), 'status'));
            $_SESSION = $adminSession;
            test_assert_same(403, $part($request($app, 'POST', '/billing/checkout', $csrf), 'status'));
            test_assert_true(!isset($_SESSION[CustomerSupportGrants::SESSION_KEY]));
            test_assert_same(0, $app->unexpectedWrites);
            $create(2);
            $app->db()->pdo()->exec('UPDATE customer_support_grants SET session_expires_at = 1 WHERE id = 2');
            test_assert_same(303, $part($request($app, 'GET', '/dashboard'), 'status'));
            $expired = \App\Support\FlashMessages::consume();
            test_assert_same('warning', $expired[0]['type']);
            test_assert_true(str_contains($expired[0]['message'], 'Customer access has ended.'));
            test_assert_same([], \App\Support\FlashMessages::consume());
            $create(3);
            $app->db()->pdo()->exec('DELETE FROM user_roles WHERE user_id = 10');
            test_assert_same(303, $part($request($app, 'GET', '/dashboard'), 'status'));
            test_assert_true(!isset($_SESSION[CustomerSupportGrants::SESSION_KEY]));
            $app->db()->pdo()->exec('INSERT INTO user_roles VALUES (10,2)');
            $create(4);
            // A consent change during the page read must suppress the staged response.
            $app->afterRender = static function () use ($app): void {
                $app->db()->pdo()->exec('UPDATE customer_support_grants SET revoked_at = 1 WHERE id = 4');
            };
            $lostDuringRender = $request($app, 'GET', '/dashboard');
            test_assert_same(303, $part($lostDuringRender, 'status'));
            test_assert_same('', $part($lostDuringRender, 'body'));
            test_assert_same($expired, \App\Support\FlashMessages::consume());
            test_assert_true(!isset($_SESSION[CustomerSupportGrants::SESSION_KEY]));
            $app->afterRender = null;
            $create(5);
            unset($app->actors[1]);
            test_assert_same(403, $part($request($app, 'GET', '/dashboard'), 'status'));
        });
    },
    'admin switch needs no code and only makes audited text-only writes to an owned existing Builder draft' =>
    static function () use ($fixture, $actor, $request, $part, $csrf): void {
        $fixture(static function ($app) use ($actor, $request, $part, $csrf): void {
            $switch = '/admin/customers/100/switch';
            $payload = $csrf + ['target_user_id' => '10'];
            $actor(10);
            test_assert_same(403, $part($request($app, 'POST', $switch, $payload), 'status'));
            $actor(1);
            test_assert_same(403, $part($request($app, 'POST', $switch, ['target_user_id' => '10']), 'status'));
            foreach (['1', '20'] as $wrong) {
                test_assert_same(403, $part($request($app, 'POST', $switch, $csrf + ['target_user_id' => $wrong]), 'status'));
            }
            $app->failAudit = true;
            test_assert_same(503, $part($request($app, 'POST', $switch, $payload), 'status'));
            test_assert_true(!isset($_SESSION[CustomerSupportGrants::SESSION_KEY]));
            $app->failAudit = false;
            test_assert_same('/dashboard', $part($request($app, 'POST', $switch, $payload), 'headers')['Location']);
            test_assert_same(1, $_SESSION['auth_user_id']);
            $owned = '/support/services/7/pages/71';
            test_assert_same(200, $part($request($app, 'GET', '/support/services/7'), 'status'));
            test_assert_same(['Allowed page'], array_column($app->rendered['pages'], 'title'));
            test_assert_same('private, no-store, max-age=0', $part($request($app, 'GET', $owned), 'headers')['Cache-Control']);
            test_assert_same('Old', $app->rendered['editor']['fields']['hero_heading']['value']);
            foreach (['/support/services/7/pages/81', '/support/services/8/pages/81'] as $foreign) {
                test_assert_same(404, $part($request($app, 'GET', $foreign), 'status'));
                test_assert_same(404, $part($request($app, 'POST', $foreign, $csrf + ['revision_id' => '102', 'text' => ['hero_heading' => 'Refused']]), 'status'));
            }
            test_assert_same(403, $part($request($app, 'POST', '/services/7/builder/assets', $csrf), 'status'));
            test_assert_same(0, $app->unexpectedWrites);
            test_assert_same(403, $part($request($app, 'POST', $owned, $csrf + ['revision_id' => '101', 'text' => ['slug' => '/changed']]), 'status'));
            test_assert_same(403, $part($request($app, 'POST', $owned, ['revision_id' => '101', 'text' => ['hero_heading' => 'Refused']]), 'status'));
            foreach ([str_repeat('界', 301), str_repeat('😀', 151), "\xff"] as $invalid) {
                test_assert_same(303,$part($request($app,'POST',$owned,$csrf+['revision_id'=>'101','text'=>['hero_heading'=>$invalid]]),'status'));
                test_assert_same(101,(int)$app->db()->pdo()->query('SELECT current_revision_id FROM website_pages WHERE id=71')->fetchColumn());
            }
            $heading = str_repeat('界', 150) . str_repeat('😀', 75);
            $write = $csrf + ['revision_id' => '101', 'text' => ['hero_heading' => $heading]];
            $app->failAudit = true;
            test_assert_same(503, $part($request($app, 'POST', $owned, $write), 'status'));
            test_assert_same(101, (int) $app->db()->pdo()->query('SELECT current_revision_id FROM website_pages WHERE id = 71')->fetchColumn());
            $app->failAudit = false;
            test_assert_same(303, $part($request($app, 'POST', $owned, $write), 'status'));
            $db = $app->db()->pdo();
            $page = $db->query('SELECT * FROM website_pages WHERE id = 71')->fetch(PDO::FETCH_ASSOC);
            test_assert_same('/keep', $page['slug']);
            test_assert_same(101, (int) $page['published_revision_id']);
            test_assert_same(103, (int) $page['current_revision_id']);
            $changed = json_decode((string) $db->query('SELECT content_json FROM website_page_revisions WHERE id = 103')->fetchColumn(), true, 32, JSON_THROW_ON_ERROR);
            test_assert_same($heading, $changed['sections'][0]['heading']);
            test_assert_same('/preserve', $changed['sections'][0]['button']['url']);
            test_assert_same(true, $changed['sections'][1]['enabled']);
            test_assert_same(303, $part($request($app, 'POST', $owned, $write), 'status'));
            test_assert_same(3, (int) $db->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
            test_assert_same('/admin/customers/100', $part($request($app, 'POST', '/admin/customer-support/end', $csrf), 'headers')['Location']);
            $events = $db->query('SELECT actor, action FROM test_audit ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
            test_assert_same([1, 1, 1], array_map('intval', array_column($events, 'actor')));
            test_assert_same(['customer.support_switch_started', 'customer.support_draft_write', 'customer.support_switch_ended'], array_column($events, 'action'));
        });
    },

    'active customer without a login gets a tenant-scoped audited workspace without creating an account' =>
    static function () use ($fixture, $actor, $request, $part, $csrf): void {
        $fixture(static function ($app) use ($actor, $request, $part, $csrf): void {
            $db = $app->db()->pdo();
            $db->exec('DELETE FROM user_roles WHERE user_id = 10');
            $db->exec('DELETE FROM users WHERE id = 10');
            $switch = '/admin/customers/100/switch';
            $workspace = $csrf + ['customer_workspace' => '1'];
            $actor(20);
            test_assert_same(403, $part($request($app, 'POST', $switch, $workspace), 'status'));
            $actor(1);
            test_assert_same(403, $part($request($app, 'POST', $switch, ['customer_workspace' => '1']), 'status'));
            test_assert_same(404, $part($request($app, 'POST', $switch, $csrf), 'status'));
            test_assert_same(404, $part($request($app, 'POST', $switch, $workspace + ['target_user_id' => []]), 'status'));
            $app->failAudit = true;
            test_assert_same(503, $part($request($app, 'POST', $switch, $workspace), 'status'));
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM customer_support_grants')->fetchColumn());
            $app->failAudit = false;
            test_assert_same('/dashboard', $part($request($app, 'POST', $switch, $workspace), 'headers')['Location']);
            test_assert_same(1, $_SESSION['auth_user_id']);
            $session = CustomerSupportGrants::session();
            $delegated = (new CustomerSupportGrants($app))->admit($session, 1);
            test_assert_same(null, $delegated['id']);
            test_assert_same((int) $db->query('SELECT MIN(expires_at, session_expires_at) FROM customer_support_grants')->fetchColumn(), $delegated['support_ends_at']);
            $db->exec('UPDATE customer_support_grants SET expires_at = session_expires_at - 10');
            test_assert_same((int) $db->query('SELECT expires_at FROM customer_support_grants')->fetchColumn(),
                (new CustomerSupportGrants($app))->admit($session, 1)['support_ends_at']);
            $deniedInSupport = false;
            $app->afterRender = static function () use ($app, &$deniedInSupport): void {
                $deniedInSupport = $app->auth()->inCustomerSupport();
            };
            $blocked = $request($app, 'GET', '/services/7/forms');
            $app->afterRender = null;
            test_assert_same(403, $part($blocked, 'status'));
            test_assert_true($deniedInSupport && !$app->auth()->inCustomerSupport());
            test_assert_same('private, no-store, max-age=0', $part($blocked, 'headers')['Cache-Control']);
            test_assert_same(['canEnd' => true], $app->rendered);
            test_assert_same(100, (int) $delegated['customer_id']);
            test_assert_same(null, $db->query('SELECT customer_user_id FROM customer_support_grants')->fetchColumn());
            test_assert_same(200, $part($request($app, 'GET', '/support/services/7'), 'status'));
            test_assert_same(404, $part($request($app, 'GET', '/support/services/8'), 'status'));
            test_assert_same(403, $part($request($app, 'GET', '/account'), 'status'));
            $draft = '/support/services/7/pages/71';
            test_assert_same(200, $part($request($app, 'GET', $draft), 'status'));
            test_assert_same(303, $part($request($app, 'POST', $draft, $csrf + ['revision_id' => '101', 'text' => ['hero_heading' => 'Workspace draft only']]), 'status'));
            test_assert_same(101, (int) $db->query('SELECT published_revision_id FROM website_pages WHERE id = 71')->fetchColumn());
            test_assert_same(103, (int) $db->query('SELECT current_revision_id FROM website_pages WHERE id = 71')->fetchColumn());
            \App\Support\FlashMessages::consume();
            test_assert_same('/admin/customers/100', $part($request($app, 'POST', '/admin/customer-support/end', $csrf), 'headers')['Location']);
            $ended = \App\Support\FlashMessages::consume();
            test_assert_same('success', $ended[0]['type']);
            test_assert_true(str_contains($ended[0]['message'], 'Support session ended.'));
            test_assert_same(1, $_SESSION['auth_user_id']);
            test_assert_same(null, CustomerSupportGrants::session());
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM users WHERE customer_id = 100')->fetchColumn());
            test_assert_same([1, 1, 1], array_map('intval', $db->query('SELECT actor FROM test_audit ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN)));
            test_assert_same('/dashboard', $part($request($app, 'POST', $switch, $workspace), 'headers')['Location']);
            $db->exec("UPDATE customers SET status = 'inactive' WHERE id = 100");
            test_assert_same(303, $part($request($app, 'GET', '/dashboard'), 'status'));
            test_assert_same(null, CustomerSupportGrants::session());
            test_assert_same(403, $part($request($app, 'POST', $switch, $workspace), 'status'));
        });
    },
    'customer details offers direct sign-in instead of preview without checking for a linked login' =>
    static function (): void {
        $customer = ['id' => 100, 'name' => 'Workspace', 'billing_email' => 'fixture@example.test', 'status' => 'active',
            'services' => [], 'invoices' => [], 'subscriptions' => [], 'domains' => []];
        $supportEnabled = true;
        ob_start();
        require dirname(__DIR__, 2) . '/views/admin/customer-detail.php';
        $html = (string) ob_get_clean();
        test_assert_true(str_contains($html, 'Sign in as customer'));
        test_assert_true(str_contains($html, 'action="/admin/customers/100/switch"'));
        test_assert_true(str_contains($html, 'name="customer_workspace" value="1"'));
        test_assert_true(!str_contains($html, '/admin/customers/100/preview'));
    },

    'direct support without a login can order and open only that customer’s checkout as the real admin' =>
    static function () use ($fixture, $actor, $request, $part, $csrf): void {
        $fixture(static function ($app) use ($actor, $request, $part, $csrf): void {
            $db = $app->db()->pdo();
            $db->exec('DELETE FROM users WHERE customer_id=100');
            $actor(1);
            $switch = '/admin/customers/100/switch';
            test_assert_same('/dashboard', $part($request($app, 'POST', $switch, $csrf + ['customer_workspace'=>'1']), 'headers')['Location']);
            test_assert_same(200, $part($request($app, 'GET', '/dashboard'), 'status'));
            test_assert_true($app->rendered['support_ordering_enabled']);
            $query = ['service_search' => ' #7 ', 'website_status' => 'active'];
            $filtered = $app->router()->dispatch(new Request('GET', '/dashboard', $query, [], '', []), $app);
            test_assert_same(200, $part($filtered, 'status'));
            test_assert_same('#7', $app->rendered['serviceSearch']);
            test_assert_same('active', $app->rendered['websiteStatus']);
            test_assert_same(['Allowed website'], array_column($app->rendered['services'], 'name'));
            test_assert_same([91], array_map('intval', array_column($app->rendered['invoices'], 'id')));
            test_assert_true(!array_key_exists('billed_service_id', $app->rendered['invoices'][0]));
            test_assert_true(!array_key_exists('billed_service_name', $app->rendered['invoices'][0]));
            test_assert_same(200, $part($request($app, 'GET', '/catalog'), 'status'));
            test_assert_same('/catalog', $part($request($app, 'POST', '/orders', ['plan_id'=>'3']), 'headers')['Location']);
            test_assert_same(403, $part($request($app, 'POST', '/orders/free-website', ['plan_id'=>'3']), 'status'));
            test_assert_same('/catalog', $part($request($app, 'POST', '/orders/free-website', $csrf + ['plan_id'=>'3']), 'headers')['Location']);
            test_assert_same([], $app->purchaseCalls);
            test_assert_same('/dashboard#invoice-91', $part($request($app, 'POST', '/orders', $csrf + ['plan_id'=>'3', 'parent_service_id'=>'7']), 'headers')['Location']);
            test_assert_same('/dashboard', $part($request($app, 'POST', '/billing/checkout', $csrf + ['invoice_id'=>'92', 'invoice_review'=>'92:USD:9000']), 'headers')['Location']);
            test_assert_same('https://checkout.example.test/fixture', $part($request($app, 'POST', '/billing/checkout', $csrf + ['invoice_id'=>'91', 'invoice_review'=>'91:USD:9000']), 'headers')['Location']);
            test_assert_same([['order', 100, 3, 1, 7], ['checkout', 100, 92, 1], ['checkout', 100, 91, 1]], $app->purchaseCalls);
            test_assert_same(403, $part($request($app, 'GET', '/account'), 'status'));
            test_assert_same(403, $part($request($app, 'GET', '/admin'), 'status'));
            test_assert_same(1, $_SESSION['auth_user_id']);
        });
    },

    'direct switch opens the normal site tools and publishes only as the real admin' =>
    static function () use ($fixture, $actor, $request, $part, $csrf): void {
        $fixture(static function ($app) use ($actor, $request, $part, $csrf): void {
            $actor(1);
            $switch = '/admin/customers/100/switch';
            test_assert_same('/dashboard', $part($request($app, 'POST', $switch, $csrf + ['customer_workspace'=>'1']), 'headers')['Location']);
            test_assert_same(200, $part($request($app, 'GET', '/services/7'), 'status'));
            test_assert_same(200, $part($request($app, 'GET', '/services/7/builder'), 'status'));
            test_assert_same(302, $part($request($app, 'POST', '/services/7/builder/publish'), 'status'));
            test_assert_same([], $app->builderCalls);
            test_assert_same(302, $part($request($app, 'POST', '/services/8/builder/publish', $csrf), 'status'));
            test_assert_same([], $app->builderCalls);
            test_assert_same(302, $part($request($app, 'POST', '/services/7/builder/publish', $csrf), 'status'));
            test_assert_same([[100, 7, 1]], $app->builderCalls);
            test_assert_same(403, $part($request($app, 'POST', '/services/7/domains/register', $csrf), 'status'));
            test_assert_same(1, $_SESSION['auth_user_id']);
        });
    },
];
