<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AdminStaffController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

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
            $invalid = $dispatch(['after' => ['bad']]);
            test_assert_same(303, $read($invalid, 'status'));
            test_assert_same('/admin/staff', $read($invalid, 'headers')['Location']);
        } finally {
            $_SESSION = $prior;
        }
    },
];
