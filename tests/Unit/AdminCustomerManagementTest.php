<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AdminCustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

/** @return array{Application, AuthService} */
function admin_customer_management_fixture(): array
{
    $identity = new class extends AuthService {
        public ?array $actor = ['id' => 10, 'roles' => ['admin']];
        public function __construct() {}
        public function refreshUser(): ?array { return $this->actor; }
        public function user(): ?array { return $this->actor; }
    };
    $app = new class($identity) extends Application {
        public array $rendered = [];
        public function __construct(private readonly AuthService $identity)
        {
            parent::__construct(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]);
        }
        public function auth(): AuthService { return $this->identity; }
        public function render(string $template, array $data = [], int $status = 200): Response
        {
            $this->rendered = [$template, $data];

            return new Response('', $status);
        }
    };
    $pdo = $app->db()->pdo();
    $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-11-30 00:00:00', 0);
    $pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY, name TEXT, billing_email TEXT, status TEXT, created_at TEXT, updated_at TEXT);
        CREATE TABLE audit_logs(id INTEGER PRIMARY KEY, actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT, created_at TEXT)');
    return [$app, $identity];
}

function admin_customer_response(Response $response, string $property): mixed
{
    return (new ReflectionProperty(Response::class, $property))->getValue($response);
}

/** @param array<mixed> $data */
function admin_customer_create_request(string $method = 'GET', array $data = []): Request
{
    return new Request($method, $method === 'GET' ? '/admin/customers/new' : '/admin/customers', [], $data, '', []);
}

return [
    'add customer is admin-only and rejects forged forms before writing' => static function (): void {
        [$app, $identity] = admin_customer_management_fixture();
        $controller = $app->resolve(AdminCustomerController::class);
        $_SESSION = ['auth_user_id' => 10];
        $identity->actor = null;
        test_assert_same('/login', admin_customer_response($controller->create(admin_customer_create_request()), 'headers')['Location']);
        $identity->actor = ['id' => 10, 'roles' => ['customer']];
        test_assert_same('/dashboard', admin_customer_response($controller->store(admin_customer_create_request('POST')), 'headers')['Location']);
        $identity->actor = ['id' => 10, 'roles' => ['admin']];
        $controller->create(admin_customer_create_request());
        test_assert_same('/admin/customers/new', admin_customer_response($controller->store(admin_customer_create_request('POST', ['_csrf' => ['bad']])), 'headers')['Location']);
        $token = csrf_token();
        test_assert_same('/admin/customers', admin_customer_response($controller->store(admin_customer_create_request('POST', ['_csrf' => $token, 'customer_form' => 'bad'])), 'headers')['Location']);
        test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM customers')->fetchColumn());
    },
    'add customer validates fields, writes only a record and audit, and prevents replay' => static function (): void {
        [$app] = admin_customer_management_fixture();
        $controller = $app->resolve(AdminCustomerController::class);
        $_SESSION = ['auth_user_id' => 10];
        $controller->create(admin_customer_create_request());
        $data = ['_csrf' => csrf_token(), 'customer_form' => $_SESSION['admin_customer_create_nonce']['token'], 'name' => ' Fixture Customer ', 'billing_email' => 'bad'];
        test_assert_same(422, admin_customer_response($controller->store(admin_customer_create_request('POST', $data)), 'status'));
        $data['customer_form'] = $_SESSION['admin_customer_create_nonce']['token'];
        $data['billing_email'] = ' TEST@example.invalid ';
        test_assert_same('/admin/customers/1', admin_customer_response($controller->store(admin_customer_create_request('POST', $data)), 'headers')['Location']);
        test_assert_same(10, $_SESSION['auth_user_id']);
        $row = $app->db()->pdo()->query('SELECT name,billing_email,status FROM customers')->fetch(PDO::FETCH_ASSOC);
        test_assert_same(['name' => 'Fixture Customer', 'billing_email' => 'test@example.invalid', 'status' => 'active'], $row);
        $audit = $app->db()->pdo()->query('SELECT actor_user_id, action, entity_id, context_json FROM audit_logs')->fetch(PDO::FETCH_ASSOC);
        test_assert_same(['actor_user_id' => 10, 'action' => 'admin.customer_created', 'entity_id' => 1, 'context_json' => '[]'], $audit);
        test_assert_same('/admin/customers', admin_customer_response($controller->store(admin_customer_create_request('POST', $data)), 'headers')['Location']);
        test_assert_same(1, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM customers')->fetchColumn());
    },
    'add customer rolls back if the administrative event cannot be audited' => static function (): void {
        [$app] = admin_customer_management_fixture();
        $controller = $app->resolve(AdminCustomerController::class);
        $_SESSION = ['auth_user_id' => 10];
        $controller->create(admin_customer_create_request());
        $app->db()->pdo()->exec('DROP TABLE audit_logs');
        $response = $controller->store(admin_customer_create_request('POST', ['_csrf' => csrf_token(),
            'customer_form' => $_SESSION['admin_customer_create_nonce']['token'], 'name' => 'Fixture', 'billing_email' => 'test@example.invalid']));
        test_assert_same('/admin/customers', admin_customer_response($response, 'headers')['Location']);
        test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM customers')->fetchColumn());
        test_assert_same(10, $_SESSION['auth_user_id']);
    },
];
