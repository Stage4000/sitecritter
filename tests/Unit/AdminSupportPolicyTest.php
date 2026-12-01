<?php

declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Services\AuthService;

return [
    'Admin support scope allows only enumerated tools and leaves separate support workspace checks intact' => static function (): void {
        $originalSession = $_SESSION ?? [];
        $_SESSION = [];
        try {
            $app = new class(['db' => ['dsn' => 'sqlite::memory:', 'user' => null, 'pass' => null, 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]) extends Application {
                public ?array $actor = null;
                public function auth(): AuthService
                {
                    return new class($this) extends AuthService {
                        public function __construct(private readonly Application $fixture) { parent::__construct($fixture); }

                        public function refreshRealUser(): ?array
                        {
                            /** @var mixed $fixture */
                            $fixture = $this->fixture;
                            return $fixture->actor;
                        }
                    };
                }
            };
            $pdo = $app->db()->pdo();
            $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, is_active INTEGER);
                CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
                CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER);
                CREATE TABLE platform_owner (singleton INTEGER PRIMARY KEY, user_id INTEGER);
                CREATE TABLE platform_super_admin_grants (user_id INTEGER PRIMARY KEY);
                INSERT INTO users VALUES (1, 1), (2, 1), (3, 1), (4, 1);
                INSERT INTO roles VALUES (1, \'admin\');
                INSERT INTO user_roles VALUES (1, 1), (2, 1), (3, 1);
                INSERT INTO platform_owner VALUES (1, 1);
                INSERT INTO platform_super_admin_grants VALUES (2)');
            $router = new Router();
            $calls = 0;
            $adminHandler = static function () use (&$calls, $app): Response {
                $calls++;
                return $app->actor === null ? new Response('', 302, ['Location' => '/login']) : new Response('handled', 200);
            };
            $getAllow = ['/admin/customers', '/admin/customers/{id}', '/admin/customer-preview', '/admin/services', '/admin/services/{id}'];
            $postAllow = ['/admin/customers/{id}/preview', '/admin/customers/{id}/switch', '/admin/customer-preview/end', '/admin/customer-support/end'];
            $getDeny = ['/admin/products', '/admin/templates', '/admin/staff', '/admin/jobs', '/admin/jobs/{id}', '/admin/audit',
                '/admin/platform-settings', '/admin/customers/new', '/admin/services/{id}/metadata'];
            $postDeny = ['/admin/customers', '/admin/products', '/admin/templates', '/admin/services/{id}/suspend',
                '/admin/services/{id}/reactivate', '/admin/services/{id}/backups/{backupId}/restore', '/admin/jobs/{id}/registrar-review',
                '/admin/platform-settings/super-admins', '/admin/platform-settings/pixabay-key', '/admin/dns/reconcile/run', '/admin/billing/renewals/run',
                '/admin/services/{id}', '/admin/customers/{id}'];
            foreach (array_merge(['/admin'], $getDeny, $getAllow) as $route) {
                $router->get($route, $adminHandler);
            }
            foreach (array_merge($postAllow, $postDeny) as $route) {
                $router->post($route, $adminHandler);
            }
            $router->get('/support', static fn (): Response => new Response('Workspace decides', 401));
            $router->get('/services/{id}/builder', static fn (): Response => new Response('Customer Builder decides', 202));

            $dispatch = static fn (string $method, string $route): Response => $router->dispatch(
                new Request($method, str_replace(['{id}', '{backupId}'], ['8', '9'], $route), [], [], '', []), $app
            );
            $getStatus = new ReflectionProperty(Response::class, 'status');
            $getHeaders = new ReflectionProperty(Response::class, 'headers');
            $verify = static function (int $expected, string $method, string $route) use ($dispatch, $getHeaders, $getStatus): Response {
                $result = $dispatch($method, $route);
                test_assert_same($expected, $getStatus->getValue($result), $method . ' ' . $route);
                if ($route === '/admin' || str_starts_with($route, '/admin/')) {
                    test_assert_true(str_contains($getHeaders->getValue($result)['Cache-Control'] ?? '', 'no-store'));
                }
                return $result;
            };

            $app->actor = ['id' => 3, 'roles' => ['admin', 'staff']];
            $home = $verify(303, 'GET', '/admin');
            test_assert_same('/admin/customers', $getHeaders->getValue($home)['Location']);
            foreach ($getDeny as $route) {
                $verify(403, 'GET', $route);
            }
            foreach ($postDeny as $route) {
                $verify(403, 'POST', $route);
            }
            $verify(403, 'POST', '/admin/customers/0/switch');
            $verify(403, 'GET', '/admin/services/08');
            test_assert_same(0, $calls, 'Denied routes must not run handlers.');
            foreach ($getAllow as $route) {
                $verify(200, 'GET', $route);
            }
            foreach ($postAllow as $route) {
                $verify(200, 'POST', $route);
            }
            $verify(401, 'GET', '/support');
            $verify(202, 'GET', '/services/8/builder');

            foreach ([1, 2] as $id) {
                $app->actor = ['id' => $id, 'roles' => ['admin', 'staff']];
                foreach (['/admin', ...$getDeny] as $route) {
                    $verify(200, 'GET', $route);
                }
                foreach ($postDeny as $route) {
                    // The underlying controller owns restrictions such as original-owner-only grant management.
                    $verify(200, 'POST', $route);
                }
            }
            $_SESSION['admin_customer_preview'] = ['actor' => 2];
            $verify(403, 'GET', '/admin/audit');
            $verify(200, 'POST', '/admin/customer-preview/end');
            unset($_SESSION['admin_customer_preview']);

            $pdo->exec('DELETE FROM platform_super_admin_grants WHERE user_id = 2');
            $verify(403, 'GET', '/admin/platform-settings');
            $app->actor = ['id' => 4, 'roles' => ['customer']];
            $verify(403, 'GET', '/admin/customers');
            $app->actor = null;
            $verify(302, 'GET', '/admin');
        } finally {
            $_SESSION = $originalSession;
        }
    },
];
