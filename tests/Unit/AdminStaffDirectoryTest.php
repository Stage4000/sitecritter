<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AdminStaffController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

require_once dirname(__DIR__) . '/Support/StaffDirectoryFixture.php';

return [
    'staff route checks fresh administrator role before reading accounts' => static function (): void {
        $identity = new class extends AuthService {
            public ?array $fresh = null;
            public function __construct() {}
            public function user(): ?array { return ['id' => 10, 'roles' => ['admin']]; }
            public function refreshUser(): ?array { return $this->fresh; }
        };
        $app = new class($identity) extends Application {
            public function __construct(private readonly AuthService $identity) { parent::__construct([]); }
            public function auth(): AuthService { return $this->identity; }
        };
        $app->router()->get('/admin/staff', [AdminStaffController::class, 'index']);
        $dispatch = fn (): Response => $app->router()->dispatch(new Request('GET', '/admin/staff', [], [], '', []), $app);
        $headers = static fn (Response $response): array => (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
        test_assert_same('/login', $headers($dispatch())['Location']);
        $identity->fresh = ['id' => 10, 'roles' => ['customer']];
        test_assert_same('/dashboard', $headers($dispatch())['Location']);
    },
    'staff directory renders only admin role holders with bounded private pages' => static function (): void {
        $identity = new class extends AuthService {
            public function __construct() {}
            public function user(): ?array { return ['id' => 1, 'name' => 'Test operator', 'roles' => ['admin']]; }
            public function refreshUser(): ?array { return $this->user(); }
        };
        $app = new class($identity) extends Application {
            public function __construct(private readonly AuthService $identity) {
                parent::__construct([
                    'name' => 'Synthetic SiteCritter',
                    'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
                    'db' => ['dsn' => 'sqlite::memory:', 'user' => null, 'pass' => null,
                        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
                ]);
            }
            public function auth(): AuthService { return $this->identity; }
        };
        $app->router()->get('/admin/staff', [AdminStaffController::class, 'index']);
        $pdo = $app->db()->pdo();
        $pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, is_active INTEGER);
            CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER);
            INSERT INTO roles VALUES (1,'admin'), (2,'customer');
            INSERT INTO users VALUES (1,'Only Customer','customer@example.test',1);
            INSERT INTO user_roles VALUES (1,2)");
        $user = $pdo->prepare('INSERT INTO users VALUES (?, ?, ?, ?)');
        $role = $pdo->prepare('INSERT INTO user_roles VALUES (?, 1)');
        for ($id = 2; $id <= 52; ++$id) {
            $user->execute([$id, $id === 2 ? '<Staff & witness>' : "Staff $id", "staff$id@example.test", $id === 2 ? 0 : 1]);
            $role->execute([$id]);
        }
        $prior = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $dispatch = fn (array $query): Response => $app->router()->dispatch(new Request('GET', '/admin/staff', $query, [], '', []), $app);
            $read = static fn (Response $response, string $field): mixed => (new ReflectionProperty(Response::class, $field))->getValue($response);
            $first = $dispatch([]);
            $html = $read($first, 'body');
            test_assert_same(200, $read($first, 'status'));
            test_assert_same('private, no-store, max-age=0', $read($first, 'headers')['Cache-Control']);
            test_assert_true(str_contains($html, '&lt;Staff &amp; witness&gt;'));
            test_assert_true(str_contains($html, 'Inactive'));
            test_assert_true(!str_contains($html, 'customer@example.test'));
            test_assert_true(!str_contains($html, 'staff52@example.test'));
            test_assert_true(str_contains($html, '/admin/staff?after=51'));
            $next = $read($dispatch(['after' => '51']), 'body');
            test_assert_true(str_contains($next, 'staff52@example.test'));
            test_assert_true(!str_contains($next, 'staff51@example.test'));
            $legacy = $read($dispatch(['q' => '#52']), 'body');
            test_assert_true(str_contains($legacy, 'staff52@example.test'));
            test_assert_true(!str_contains($legacy, 'name="role"'));
            $missing = $dispatch(['role' => 'super']);
            test_assert_same(503, $read($missing, 'status'));
            test_assert_true(!str_contains($read($missing, 'body'), 'staff52@example.test'));
            $invalid = $dispatch(['after' => ['bad']]);
            test_assert_same(303, $read($invalid, 'status'));
            test_assert_same('/admin/staff', $read($invalid, 'headers')['Location']);
        } finally {
            $_SESSION = $prior;
        }
    },
    'staff directory combines exact ID, literal name and email matches with state and role before pagination' => static function (): void {
        $fixture = staff_directory_fixture();
        $read = static function (array $query) use ($fixture): string {
            [$status, $headers, $html] = $fixture->dispatch('GET', '/admin/staff', query: $query);
            test_assert_same(200, $status);
            test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_true(!str_contains($html, 'foreign@example.invalid'));
            test_assert_true(!str_contains($html, 'support@example.invalid'));
            return $html;
        };
        $query = ['q' => ' Office ', 'role' => 'admin', 'state' => 'active', 'ignored' => 'do-not-carry'];
        $first = $read($query);
        test_assert_same(50, substr_count($first, 'class="site-staff-person"'));
        test_assert_true(str_contains($first, '/admin/staff?q=Office&amp;state=active&amp;role=admin&amp;after=60'));
        test_assert_true(!str_contains($first, 'staff61@example.invalid'));
        $last = $read($query + ['after' => '60']);
        test_assert_same(4, substr_count($last, 'class="site-staff-person"'));
        test_assert_true(str_contains($last, 'staff64@example.invalid'));
        test_assert_true(!str_contains($last, 'staff60@example.invalid'));
        test_assert_true(str_contains($last, 'href="/admin/staff?q=Office&amp;state=active&amp;role=admin"'));
        test_assert_true(str_contains($read(['q' => '#0064']), 'staff64@example.invalid'));
        test_assert_true(str_contains($read(['q' => '#64', 'state' => 'inactive']), 'No matching administrators'));
        test_assert_same(1, substr_count($read(['q' => '100%_!']), 'class="site-staff-person"'));
        test_assert_true(str_contains($read(['q' => '+review@']), 'sam+review@example.invalid'));
        test_assert_true(str_contains($read(['q' => '#5']), 'No matching administrators'));
        test_assert_true(str_contains($read(['q' => 'Tom <West>']), 'Tom &lt;West&gt;'));
        $owners = $read(['role' => 'owner']);
        test_assert_same(1, substr_count($owners, 'class="site-staff-person"'));
        test_assert_true(str_contains($owners, 'alex@example.invalid'));
        $secondary = $read(['role' => 'super', 'state' => 'inactive']);
        test_assert_same(1, substr_count($secondary, 'class="site-staff-person"'));
        test_assert_true(str_contains($secondary, 'June &amp; Team'));
        test_assert_same(2, substr_count($read(['role' => 'super']), 'class="site-staff-person"'));
        test_assert_same([], $fixture->rows('audit_logs'));
    },
    'staff directory refuses malformed filters without falling back to an unfiltered list' => static function (): void {
        $fixture = staff_directory_fixture();
        $invalid = [
            ['state' => ['active']], ['state' => 'closed'], ['q' => ['name']], ['role' => 'support'],
            ['q' => "#2\n6"], ['q' => "\xFF"], ['q' => '#0'], ['q' => '#14x'], ['q' => '#' . PHP_INT_MAX . '1'],
            ['q' => str_repeat('é', 121)], ['role' => ['super']],
        ];
        foreach ($invalid as $query) {
            [$status, $headers, $body] = $fixture->dispatch('GET', '/admin/staff', query: $query);
            test_assert_same(422, $status);
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_true(str_contains($body, 'Check your search'));
            test_assert_same(0, substr_count($body, 'class="site-staff-person"'));
        }
        foreach ([1, 5, null] as $actor) {
            $fixture->actor = $actor;
            [$status, , $body] = $fixture->dispatch('GET', '/admin/staff', query: ['q' => '#8']);
            test_assert_true(in_array($status, [302, 303, 403], true));
            test_assert_true(!str_contains($body, 'priya@example.invalid'));
        }
    },
];
