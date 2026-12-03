<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
require_once dirname(__DIR__) . '/Support/FormsDeliveryFixture.php';
require_once dirname(__DIR__) . '/Support/WorkspaceNavigationSchema.php';

function with_workspace_navigation(callable $test): void
{
    [$fixture, $source, $pdo] = forms_delivery_fixture(false);
    $session = $_SESSION ?? [];
    try {
        $app = builder_draft_controller_application($fixture);
        $pdo->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER;
            ALTER TABLE users ADD COLUMN is_active INTEGER DEFAULT 1;
            CREATE TABLE roles (id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER,PRIMARY KEY(user_id,role_id));
            INSERT INTO users(id,name,customer_id) VALUES(7,'Synthetic owner',1);
            INSERT INTO roles VALUES(1,'customer'); INSERT INTO user_roles VALUES(7,1)");
        workspace_navigation_schema($pdo, $fixture);
        $_SESSION = ['_csrf_token' => 'synthetic-browser-token'];
        $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
        $send = static fn (string $path, array $form = [], string $method = 'GET'): array => builder_draft_response(
            $router->dispatch(new App\Http\Request($method, $path, [], $form, '', []), $app));
        $test($app, $pdo, $send, $fixture);
    } finally { $_SESSION = $session; $fixture->cleanup(); }
}

return [
    'Statistics success validation and error pages retain one main landmark and skip target' => static function (): void {
        with_workspace_navigation(static function ($app, $pdo, $send): void {
            $assertLandmark = static function (array $response, int $status, string $region): void {
                test_assert_same($status, $response['status']);
                $document = new DOMDocument();
                @$document->loadHTML($response['body']);
                $xpath = new DOMXPath($document);
                test_assert_same(1, $xpath->query('//main | //*[@role="main"]')->length, 'Only the application layout owns the main landmark');
                test_assert_same(1, $xpath->query('//main[@id="sitecritter-app-main"]')->length);
                test_assert_same(1, $xpath->query('//a[@href="#sitecritter-app-main"]')->length, 'Skip link retains its actual main target');
                test_assert_same(1, $xpath->query('//main//*[@id="' . $region . '"]')->length, 'Statistics content remains inside the layout main');
            };
            $assertLandmark($send('/services/10/statistics'), 200, 'statistics');
            $invalid = (new App\Controllers\StatisticsController($app))->index(new App\Http\Request(
                'GET', '/services/10/statistics', ['timezone' => ['invalid']], [], '', [], [], ['id' => 10]
            ));
            $assertLandmark(builder_draft_response($invalid), 422, 'statistics');
            $missing = $send('/services/999/statistics');
            $assertLandmark($missing, 404, 'statistics-error');
            test_assert_true(!str_contains($missing['body'], 'aria-label="Website navigation"'), 'Denied pages do not project a site menu');
            $pdo->exec('DROP TABLE websites');
            $unavailable = $send('/services/10/statistics');
            $assertLandmark($unavailable, 503, 'statistics-error');
            test_assert_true(!str_contains($unavailable['body'], 'aria-label="Website navigation"'));
        });
    },
    'All module routes offer same-site entry and return links without writes' => static function (): void {
        with_workspace_navigation(static function ($app, $pdo, $send, $fixture): void {
            $paths = ['', '/builder', '/media', '/forms', '/forms/email-settings', '/statistics', '/articles', '/forum', '/store/products', '/paid-access', '/builder/releases'];
            $before = $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            foreach ([10, 11] as $site) {
                foreach ($paths as $path) {
                    $response = $send('/services/' . $site . $path);
                    test_assert_same(200, $response['status'], $path);
                    test_assert_same(1, preg_match('/<nav class="site-navigation"[^>]*>(.*?)<\/nav>/s', $response['body'], $nav), $path);
                    foreach ($paths as $destination) {
                        test_assert_true(str_contains($nav[1], 'href="/services/' . $site . $destination . '"'), $path . ' -> ' . $destination);
                    }
                    test_assert_true(!str_contains($nav[1], '/services/' . ($site === 10 ? 11 : 10)), 'No stale selected-site links');
                }
            }
            test_assert_same($before, $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            test_assert_same(['.', '..'], scandir($fixture->root . '/published'));
        });
    },
    'Workspace destinations retain tenant actor and enrollment fences' => static function (): void {
        with_workspace_navigation(static function ($app, $pdo, $send): void {
            $paths = ['', '/builder', '/media', '/forms', '/forms/email-settings', '/statistics', '/articles', '/forum', '/store/products', '/paid-access', '/builder/releases'];
            foreach ($paths as $path) {
                foreach ([null, ['id'=>7,'customer_id'=>2,'roles'=>['customer'],'name'=>'Synthetic owner'], ['id'=>7,'customer_id'=>1,'roles'=>['admin'],'name'=>'Synthetic owner']] as $user) {
                    $app->signedIn = $user;
                    $response = $send('/services/10' . $path);
                    test_assert_true($response['status'] >= 300, $path);
                    test_assert_true(!str_contains($response['body'], 'aria-label="Website navigation"'), $path);
                }
            }
            $app->signedIn = ['id'=>7,'customer_id'=>1,'roles'=>['customer'],'name'=>'Synthetic owner'];
            $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE service_id=10');
            foreach (['', '/forms', '/statistics'] as $path) {
                $response = $send('/services/10' . $path);
                test_assert_same(200, $response['status']);
                preg_match('/<nav class="site-navigation"[^>]*>(.*?)<\/nav>/s', $response['body'], $nav);
                test_assert_true(str_contains($nav[1], '/services/10/statistics'));
                foreach (['/media', '/builder', '/articles', '/forum', '/store/products', '/paid-access'] as $restricted) {
                    test_assert_true(!str_contains($nav[1], 'href="/services/10' . $restricted . '"'));
                }
            }
            $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE service_id=10');
            $app->signedIn['roles'] = ['support'];
            $response = $send('/services/10/store/products');
            test_assert_same(200, $response['status'], 'Existing customer-scoped catalog reads remain unchanged');
            preg_match('/<nav class="site-navigation"[^>]*>(.*?)<\/nav>/s', $response['body'], $nav);
            foreach (['/media','/statistics','/articles','/forum','/paid-access','/builder/releases'] as $restricted) {
                test_assert_true(!str_contains($nav[1], 'href="/services/10' . $restricted . '"'));
                test_assert_true($send('/services/10' . $restricted)['status'] >= 300);
            }
        });
    },
    'Secondary failed-save views retain controls and advertise unsaved recovery' => static function (): void {
        with_workspace_navigation(static function ($app, $pdo, $send): void {
            $response = $send('/services/10/store/products/1/quote', ['_csrf'=>'synthetic-browser-token', 'quantity'=>'invalid', 'operation_key'=>str_repeat('a',64), 'product_revision'=>'1'], 'POST');
            test_assert_true($response['status'] >= 400);
            test_assert_true(str_contains($response['body'], 'data-workspace-unsaved="true"'));
            test_assert_true(str_contains($response['body'], 'value="invalid"'));
            $response = $send('/services/10/builder/blog-layout', ['_csrf'=>'synthetic-browser-token','layout_identity'=>'7:1:10:20','revision'=>'0','layout'=>'invalid'], 'POST');
            test_assert_same(422,$response['status']);
            test_assert_true(str_contains($response['body'], 'data-workspace-unsaved="true"'));
        });
    },
];
