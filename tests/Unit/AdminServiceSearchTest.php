<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AdminController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

/** @return array{Application, AuthService} */
function admin_services_search_fixture(): array
{
    $identity = new class extends AuthService {
        public ?array $actor = ['id' => 5, 'roles' => ['admin']];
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
            test_assert_same('admin/services', $template);
            extract($data, EXTR_SKIP);
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/admin/services.php';
                return new Response((string) ob_get_contents(), $status);
            } finally {
                ob_end_clean();
            }
        }
    };
    $app->db()->pdo()->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY, name TEXT NOT NULL);
        CREATE TABLE products(id INTEGER PRIMARY KEY, name TEXT NOT NULL);
        CREATE TABLE plans(id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL, name TEXT NOT NULL);
        CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, plan_id INTEGER NOT NULL,
            name TEXT NOT NULL, status TEXT NOT NULL, billing_status TEXT NOT NULL, updated_at TEXT NOT NULL);
        INSERT INTO customers VALUES (1, 'Alpha Group'), (2, 'Beta Shop');
        INSERT INTO products VALUES (1, 'Hosting');
        INSERT INTO plans VALUES (1, 1, 'Standard');
        INSERT INTO services VALUES (12, 1, 1, 'Customer <site> _%! pages', 'active', 'current', '2026-01-01'),
            (112, 2, 1, 'Ordinary pages', 'suspended', 'overdue', '2026-01-01'),
            (2, 1, 1, 'Second website', 'active', 'current', '2026-01-01');");
    return [$app, $identity];
}

/** @param array<mixed> $query */
function admin_services_search_request(Application $app, array $query = []): Response
{
    return $app->resolve(AdminController::class)->services(new Request('GET', '/admin/services', $query, [], '', []));
}

function admin_services_search_result(Response $response, string $property): mixed
{
    return (new ReflectionProperty(Response::class, $property))->getValue($response);
}

/** @return list<string> */
function admin_services_search_ids(string $html): array
{
    preg_match_all('#href="/admin/services/([0-9]+)">View details#', $html, $matches);
    return $matches[1];
}

return [
    'staff service lookup preserves the directory and finds exact service IDs and literal names' => static function (): void {
        [$app] = admin_services_search_fixture();
        $_SESSION = [];
        $all = admin_services_search_request($app);
        $html = admin_services_search_result($all, 'body');
        test_assert_same(200, admin_services_search_result($all, 'status'));
        test_assert_same(['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer'], admin_services_search_result($all, 'headers'));
        test_assert_same(['112','12','2'], admin_services_search_ids($html));
        test_assert_true(str_contains($html, 'action="/admin/services" method="get"'));
        test_assert_true(str_contains($html, 'Customer &lt;site&gt; _%! pages'));
        foreach ([['12',['12']], [' alpha group ',['12','2']], ['PAGES',['112','12']], ['_%!',['12']]] as [$query,$ids]) {
            $response = admin_services_search_request($app, ['q'=>$query]);
            $body = admin_services_search_result($response, 'body');
            test_assert_same($ids, admin_services_search_ids($body));
            test_assert_true(str_contains($body, 'href="/admin/services">Clear search'));
            test_assert_true(str_contains($body, 'value="' . e(trim($query)) . '"'));
        }
    },
    'staff service lookup rejects invalid input without expanding the result set and distinguishes empty states' => static function (): void {
        [$app] = admin_services_search_fixture();
        $_SESSION = [];
        foreach ([['wrong'], str_repeat('é', 121), "bad\0", "bad\xFF"] as $bad) {
            $response = admin_services_search_request($app, ['q'=>$bad]);
            $body = admin_services_search_result($response, 'body');
            test_assert_same(422, admin_services_search_result($response, 'status'));
            test_assert_true(str_contains($body, 'aria-invalid="true"'));
            test_assert_same([], admin_services_search_ids($body));
        }
        $input = '<unknown> & "missing"';
        $none = admin_services_search_result(admin_services_search_request($app, ['q'=>$input]), 'body');
        test_assert_true(str_contains($none, 'No matching services.'));
        test_assert_true(str_contains($none, 'value="' . e($input) . '"'));
        $app->db()->pdo()->exec('DELETE FROM services');
        test_assert_true(str_contains(admin_services_search_result(admin_services_search_request($app), 'body'), 'No services yet.'));
    },
    'staff service lookup retains admin-only access' => static function (): void {
        [$app, $identity] = admin_services_search_fixture();
        $_SESSION = [];
        foreach ([[null, '/login'], [['id'=>10, 'roles'=>['customer']], '/dashboard']] as [$actor,$redirect]) {
            $identity->actor = $actor;
            $response = admin_services_search_request($app, ['q'=>'12']);
            test_assert_same($redirect, admin_services_search_result($response,'headers')['Location']);
            test_assert_same('', admin_services_search_result($response,'body'));
        }
    },
];
