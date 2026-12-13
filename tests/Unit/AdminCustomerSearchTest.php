<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AdminController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

/** @return array{Application, AuthService} */
function admin_customer_search_fixture(): array
{
    $identity = new class extends AuthService {
        public ?array $actor = ['id' => 10, 'roles' => ['admin']];
        public function __construct() {}
        public function user(): ?array { return $this->actor; }
    };
    $app = new class($identity) extends Application {
        public function __construct(private readonly AuthService $identity)
        {
            parent::__construct(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]);
        }
        public function auth(): AuthService { return $this->identity; }
        public function render(string $template, array $data = [], int $status = 200): Response
        {
            test_assert_same('admin/customers', $template);
            $app = $this;
            $authUser = $this->identity->user();
            extract($data, EXTR_SKIP);
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/admin/customers.php';
                return new Response((string) ob_get_contents(), $status);
            } finally {
                ob_end_clean();
            }
        }
    };
    $pdo = $app->db()->pdo();
    $pdo->exec("CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY, user_id INTEGER);
        CREATE TABLE customers(id INTEGER PRIMARY KEY, name TEXT NOT NULL, billing_email TEXT NOT NULL, status TEXT NOT NULL);
        CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL);
        INSERT INTO customers VALUES (1, 'Ordinary Customer', 'billing@example.test', 'active'),
            (2, 'Alpha_%! Paper & Ink', 'finance_alpha@example.test', 'active'),
            (3, 'Other Shop', 'buyer@example.test', 'inactive'),
            (4, 'AlphaXYZ Studio', 'financeXalpha@example.test', 'active');
        INSERT INTO services VALUES (1, 2), (2, 2), (3, 4);");
    return [$app, $identity];
}

/** @param array<mixed> $query */
function admin_customer_search_request(Application $app, array $query = []): Response
{
    return $app->resolve(AdminController::class)->customers(new Request('GET', '/admin/customers', $query, [], '', []));
}

function admin_customer_search_result(Response $response, string $property): mixed
{
    return (new ReflectionProperty(Response::class, $property))->getValue($response);
}

return [
    'staff search is a native GET and preserves unfiltered customer order and service counts' => static function (): void {
        [$app] = admin_customer_search_fixture();
        $_SESSION = [];
        $response = admin_customer_search_request($app);
        $html = admin_customer_search_result($response, 'body');
        test_assert_same(200, admin_customer_search_result($response, 'status'));
        test_assert_same(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'], admin_customer_search_result($response, 'headers'));
        test_assert_true(str_contains($html, 'action="/admin/customers" method="get"'));
        test_assert_true(str_contains($html, 'Search by name, billing email, or account ID'));
        test_assert_true(!str_contains($html, 'Clear search'));
        preg_match_all('#href="/admin/customers/([0-9]+)"[^>]*>Open#', $html, $matches);
        test_assert_same(['4', '3', '2', '1'], $matches[1]);
        test_assert_true(preg_match('#<li class="site-customer-item">(?:(?!</li>).)*Alpha_%! Paper &amp; Ink(?:(?!</li>).)*<dt>Services</dt><dd>2</dd>(?:(?!</li>).)*href="/admin/customers/2"#s', $html) === 1);
    },
    'staff search finds names and billing emails while treating wildcard characters literally' => static function (): void {
        [$app] = admin_customer_search_fixture();
        $_SESSION = [];
        foreach ([' ALPHA_%! ', 'FINANCE_ALPHA@', '%', '_', '!', 'Paper & Ink'] as $q) {
            $response = admin_customer_search_request($app, ['q' => $q]);
            $html = admin_customer_search_result($response, 'body');
            test_assert_same(200, admin_customer_search_result($response, 'status'));
            preg_match_all('#href="/admin/customers/([0-9]+)"[^>]*>Open#', $html, $matches);
            test_assert_same(['2'], $matches[1], $q);
            test_assert_true(str_contains($html, 'value="' . e(trim($q)) . '"'));
            test_assert_true(str_contains($html, 'role="status">1 matching customer.'));
            test_assert_true(str_contains($html, 'href="/admin/customers">Clear search'));
        }
        $result = admin_customer_search_result(admin_customer_search_request($app, ['q' => 'alpha']), 'body');
        test_assert_true(str_contains($result, 'role="status">2 matching customers.'));
    },
    'staff can find one exact account ID without treating it as a name or email fragment' => static function (): void {
        [$app] = admin_customer_search_fixture();
        $_SESSION = [];
        foreach (['#2', '#0002'] as $q) {
            $response = admin_customer_search_request($app, ['q' => $q]);
            test_assert_same(200, admin_customer_search_result($response, 'status'));
            $html = admin_customer_search_result($response, 'body');
            preg_match_all('#href="/admin/customers/([0-9]+)"[^>]*>Open#', $html, $matches);
            test_assert_same(['2'], $matches[1]);
            test_assert_true(str_contains($html, 'value="' . $q . '"'));
        }
        $missing = admin_customer_search_result(admin_customer_search_request($app, ['q' => '#200']), 'body');
        test_assert_true(str_contains($missing, 'No matching customers.'));
        test_assert_true(!str_contains($missing, 'Alpha_%! Paper'));
        foreach (['#0', '#' . str_repeat('9', 80)] as $q) {
            $response = admin_customer_search_request($app, ['q' => $q]);
            test_assert_same(422, admin_customer_search_result($response, 'status'));
            test_assert_true(!str_contains(admin_customer_search_result($response, 'body'), 'finance_alpha@'));
        }
    },
    'staff search distinguishes no matching customer, invalid search and an empty directory' => static function (): void {
        [$app] = admin_customer_search_fixture();
        $_SESSION = [];
        $typed = '<tag> & "quoted"';
        $response = admin_customer_search_request($app, ['q' => $typed]);
        $body = admin_customer_search_result($response, 'body');
        test_assert_same(200, admin_customer_search_result($response, 'status'));
        test_assert_true(str_contains($body, 'No matching customers.'));
        test_assert_true(str_contains($body, 'value="' . e($typed) . '"'));
        test_assert_true(!str_contains($body, $typed));
        foreach ([['wrong'], str_repeat('é', 121), "alpha\0", "bad\xFF"] as $q) {
            $response = admin_customer_search_request($app, ['q' => $q]);
            $body = admin_customer_search_result($response, 'body');
            test_assert_same(422, admin_customer_search_result($response, 'status'));
            test_assert_true(str_contains($body, 'aria-describedby="customer-search-help customer-search-error" aria-invalid="true"'));
            test_assert_true(str_contains($body, 'That search could not be run.'));
            test_assert_true(!str_contains($body, 'No matching customers.'));
            test_assert_true(!str_contains($body, 'finance_alpha@'));
        }
        test_assert_same(4, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM customers')->fetchColumn());
        test_assert_same(3, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM services')->fetchColumn());
        $app->db()->pdo()->exec('DELETE FROM customers');
        test_assert_true(str_contains(admin_customer_search_result(admin_customer_search_request($app), 'body'), 'No customers yet.'));
    },
    'staff search does not grant customers or signed-out users access' => static function (): void {
        [$app, $identity] = admin_customer_search_fixture();
        $_SESSION = [];
        foreach ([[null, '/login'], [['id' => 20, 'roles' => ['customer']], '/dashboard']] as [$actor, $destination]) {
            $identity->actor = $actor;
            $response = admin_customer_search_request($app, ['q' => 'finance_alpha@']);
            test_assert_same($destination, admin_customer_search_result($response, 'headers')['Location']);
            test_assert_same('', admin_customer_search_result($response, 'body'));
        }
    },
];
