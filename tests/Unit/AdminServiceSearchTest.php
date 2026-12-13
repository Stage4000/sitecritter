<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AdminController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AdminWebsiteLaunch;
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
            name TEXT NOT NULL, status TEXT NOT NULL, billing_status TEXT NOT NULL, updated_at TEXT NOT NULL, service_type TEXT NOT NULL DEFAULT 'website_hosting', suspension_reason TEXT);
        INSERT INTO customers VALUES (1, 'Alpha Group'), (2, 'Beta Shop');
        INSERT INTO products VALUES (1, 'Hosting');
        INSERT INTO plans VALUES (1, 1, 'Standard');
        INSERT INTO services(id,customer_id,plan_id,name,status,billing_status,updated_at) VALUES (12, 1, 1, 'Customer <site> _%! pages', 'active', 'current', '2026-01-01'),
            (112, 2, 1, 'Ordinary pages', 'suspended', 'overdue', '2026-01-01'),
            (2, 1, 1, 'Second website', 'active', 'current', '2026-01-01');");
    return [$app, $identity];
}

function admin_services_launch_seed(Application $app): void
{
    $app->db()->pdo()->exec("INSERT INTO services(id, customer_id, plan_id, name, status, billing_status, updated_at, service_type) VALUES
        (40, 1, 1, 'Held website', 'runtime_ready', 'paid', '2026-01-01', 'website_hosting'),
        (41, 1, 1, 'Unexpected mail state', 'runtime_ready', 'paid', '2026-01-01', 'email_service'),
        (42, 2, 1, 'Held website', 'runtime_ready', 'paid', '2026-01-01', 'website_hosting'),
        (43, 1, 1, 'Website unpaid', 'awaiting_payment', 'due', '2026-01-01', 'website_hosting'),
        (44, 1, 1, 'Website queued', 'queued', 'paid', '2026-01-01', 'website_hosting'),
        (45, 1, 1, 'Website failure', 'activation_failed', 'paid', '2026-01-01', 'website_hosting')");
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
    'launch summary counts match the website queues including failures outside recent work' => static function (): void {
        [$app] = admin_services_search_fixture();
        $pdo = $app->db()->pdo();
        test_assert_same(['payment'=>0, 'preparing'=>0, 'verification'=>0, 'failed'=>0], AdminWebsiteLaunch::counts($pdo));
        admin_services_launch_seed($app);
        $pdo->exec("INSERT INTO services(id,customer_id,plan_id,name,status,billing_status,updated_at) VALUES
            (46, 1, 1, 'Older failure', 'failed', 'paid', '2025-10-01'),
            (47, 1, 1, 'Older setup failure', 'provisioning_failed', 'paid', '2025-10-02'),
            (48, 1, 1, 'Setting up', 'provisioning', 'paid', '2026-01-01'),
            (49, 1, 1, 'Restoring service', 'reactivating', 'paid', '2026-01-01');
            PRAGMA query_only=ON");
        $counts = AdminWebsiteLaunch::counts($pdo);
        test_assert_same(['payment'=>1, 'preparing'=>3, 'verification'=>2, 'failed'=>3], $counts);
        foreach ($counts as $stage => $total) {
            $response = admin_services_search_request($app, ['launch_stage' => $stage]);
            $ids = admin_services_search_ids(admin_services_search_result($response, 'body'));
            test_assert_same($total, count($ids));
        }
        test_assert_same(null, AdminWebsiteLaunch::counts(new PDO('sqlite::memory:')));
    },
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
    'staff launch queue is website-only and combines its stage with every search match' => static function (): void {
        [$app] = admin_services_search_fixture();
        $_SESSION = [];
        admin_services_launch_seed($app);
        foreach ([
            [['launch_stage'=>'verification'], ['42','40']],
            [['launch_stage'=>'verification','q'=>'Alpha'], ['40']],
            [['launch_stage'=>'verification','q'=>'41'], []],
            [['launch_stage'=>'verification','q'=>'43'], []],
            [['launch_stage'=>'payment'], ['43']],
            [['launch_stage'=>'preparing'], ['44']],
            [['launch_stage'=>'failed'], ['45']],
        ] as [$query, $ids]) {
            $response = admin_services_search_request($app, $query);
            test_assert_same(200, admin_services_search_result($response,'status'));
            $body = admin_services_search_result($response,'body');
            test_assert_same($ids, admin_services_search_ids($body));
            test_assert_true(str_contains($body, 'value="' . $query['launch_stage'] . '" selected'));
        }
        foreach ([['verification'], 'Runtime Ready', "' OR 1=1 --"] as $invalid) {
            $response = admin_services_search_request($app, ['launch_stage'=>$invalid,'q'=>'Alpha']);
            test_assert_same(422, admin_services_search_result($response,'status'));
            $body = admin_services_search_result($response,'body');
            test_assert_same([], admin_services_search_ids($body));
            test_assert_true(str_contains($body, 'Choose a valid website launch stage'));
        }
    },
    'staff launch queue pages by descending service ID without losing filters or repeating services' => static function (): void {
        [$app] = admin_services_search_fixture();
        $_SESSION = [];
        $pdo = $app->db()->pdo();
        $insert = $pdo->prepare("INSERT INTO services(id, customer_id, plan_id, name, status, billing_status, updated_at, service_type)
            VALUES (?, ?, 1, 'Test website', ?, 'paid', '2026-01-01', ?)");
        for ($id = 200; $id <= 301; ++$id) {
            $insert->execute([$id, 1, 'runtime_ready', 'website_hosting']);
        }
        $insert->execute([1000, 2, 'runtime_ready', 'website_hosting']);
        $insert->execute([1001, 1, 'runtime_ready', 'email_service']);
        $insert->execute([1002, 1, 'queued', 'website_hosting']);
        $query = ['q'=>'Alpha Group','launch_stage'=>'verification'];
        $html = admin_services_search_result(admin_services_search_request($app, $query), 'body');
        test_assert_same(array_map('strval', range(301, 252)), admin_services_search_ids($html));
        test_assert_true(str_contains($html, '/admin/services?q=Alpha%20Group&amp;launch_stage=verification&amp;before=252'));
        test_assert_true(str_contains($html, 'Showing 50 services on this page'));
        $insert->execute([1003, 1, 'runtime_ready', 'website_hosting']);
        $pdo->exec('DELETE FROM services WHERE id = 252');
        $older = admin_services_search_result(admin_services_search_request($app, $query + ['before'=>'252']), 'body');
        test_assert_same(array_map('strval', range(251, 202)), admin_services_search_ids($older));
        test_assert_true(str_contains($older, '/admin/services?q=Alpha%20Group&amp;launch_stage=verification">Newest results'));
        $last = admin_services_search_result(admin_services_search_request($app, $query + ['before'=>'202']), 'body');
        test_assert_same(['201', '200'], admin_services_search_ids($last));
        test_assert_true(!str_contains($last, 'Older results'));
        $empty = admin_services_search_result(admin_services_search_request($app, $query + ['before'=>'200']), 'body');
        test_assert_true(str_contains($empty, 'No older services match this view.'));
        test_assert_true(str_contains($empty, 'Newest results'));
        $exact = admin_services_search_result(admin_services_search_request($app, ['q'=>'1003']), 'body');
        test_assert_same(['1003'], admin_services_search_ids($exact));
    },
    'staff billing filters combine with the exact launch stage, search and cursor' => static function (): void {
        [$app] = admin_services_search_fixture();
        $_SESSION = [];
        admin_services_launch_seed($app);
        $pdo = $app->db()->pdo();
        $pdo->exec("UPDATE services SET billing_status='trialing' WHERE id IN (40,41)");
        $pdo->exec("UPDATE services SET billing_status='trial_canceled' WHERE id=45");
        $pdo->exec("UPDATE services SET billing_status='not_required' WHERE id=44");
        foreach ([
            ['current', ['12', '2']], ['overdue', ['112']], ['due', ['43']], ['paid', ['42']],
            ['trialing', ['41', '40']], ['trial_canceled', ['45']], ['unpaid', []], ['not_required', ['44']],
        ] as [$billing, $ids]) {
            $response = admin_services_search_request($app, ['billing_status' => $billing]);
            $html = admin_services_search_result($response, 'body');
            test_assert_same(200, admin_services_search_result($response, 'status'));
            test_assert_same($ids, admin_services_search_ids($html));
            test_assert_true(str_contains($html, 'value="' . $billing . '" selected'));
        }
        $insert = $pdo->prepare("INSERT INTO services(id,customer_id,plan_id,name,status,billing_status,updated_at,service_type)
            VALUES (?,1,1,'Studio site','runtime_ready','trialing','2026-01-01','website_hosting')");
        for ($id = 200; $id < 251; ++$id) {
            $insert->execute([$id]);
        }
        $query = ['q' => 'Alpha Group', 'launch_stage' => 'verification', 'billing_status' => 'trialing'];
        $first = admin_services_search_result(admin_services_search_request($app, $query), 'body');
        test_assert_same(array_map('strval', range(250, 201)), admin_services_search_ids($first));
        $link = '/admin/services?q=Alpha%20Group&amp;launch_stage=verification&amp;billing_status=trialing';
        test_assert_true(str_contains($first, $link . '&amp;before=201'));
        $last = admin_services_search_result(admin_services_search_request($app, $query + ['before' => '201']), 'body');
        test_assert_same(['200', '40'], admin_services_search_ids($last));
        test_assert_true(str_contains($last, $link . '">Newest results'));
        test_assert_true(str_contains($last, 'href="/admin/customers/1"'));
    },
    'invalid billing filters keep valid criteria without revealing a wider result set' => static function (): void {
        [$app] = admin_services_search_fixture();
        $_SESSION = [];
        foreach (['unknown', ['current'], ' overdue', 'TRIALING', "due\n", '<b>paid</b>'] as $invalid) {
            $response = admin_services_search_request($app, ['q' => 'Alpha', 'billing_status' => $invalid]);
            $html = admin_services_search_result($response, 'body');
            test_assert_same(422, admin_services_search_result($response, 'status'));
            test_assert_same([], admin_services_search_ids($html));
            test_assert_true(str_contains($html, 'value="Alpha"'));
            test_assert_true(str_contains($html, 'aria-describedby="service-billing-error"'));
            test_assert_true(!str_contains($html, '<b>paid</b>'));
        }
    },
    'invalid staff pagination does not show any services' => static function (): void {
        [$app] = admin_services_search_fixture();
        $_SESSION = [];
        foreach ([['200'], '0', '0200', '-1', '1e3', '999999999999999999999999'] as $cursor) {
            $response = admin_services_search_request($app, ['before'=>$cursor]);
            test_assert_same(422, admin_services_search_result($response, 'status'));
            $html = admin_services_search_result($response, 'body');
            test_assert_same([], admin_services_search_ids($html));
            test_assert_true(!str_contains($html, 'Older results'));
            test_assert_true(str_contains($html, 'This page link is invalid.'));
        }
    },
    'staff service lookup retains admin-only access' => static function (): void {
        [$app, $identity] = admin_services_search_fixture();
        $_SESSION = [];
        foreach ([[null, '/login'], [['id'=>10, 'roles'=>['customer']], '/dashboard']] as [$actor,$redirect]) {
            $identity->actor = $actor;
            $response = admin_services_search_request($app, ['q'=>'12', 'launch_stage'=>'verification']);
            test_assert_same($redirect, admin_services_search_result($response,'headers')['Location']);
            test_assert_same('', admin_services_search_result($response,'body'));
        }
    },
];
