<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

/** Real enrollment service and database, with only authentication replaced. */
class EnrollmentControllerApplication extends Application
{
    public ?array $signedIn = ['id' => 7, 'customer_id' => 1, 'roles' => ['customer']];
    public string $destination = '';

    public function auth(): AuthService
    {
        return new class($this) extends AuthService {
            public function __construct(private readonly EnrollmentControllerApplication $fixture) {}
            public function user(): ?array { return $this->fixture->signedIn; }
        };
    }

    public function redirect(string $location, int $status = 302): Response
    {
        $this->destination = $location;
        return parent::redirect($location, $status);
    }
}

function enrollment_controller_fixture(callable $test): void
{
    $root = sys_get_temp_dir() . '/sitecritter-enrollment-route-' . bin2hex(random_bytes(8));
    mkdir($root . '/service-1/public', 0700, true);
    $previousSession = $_SESSION ?? [];
    $_SESSION = ['_csrf_token' => 'fixture-csrf'];
    try {
        $app = new EnrollmentControllerApplication([
            'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]],
            'paths' => ['sites' => $root],
        ]);
        $pdo = $app->db()->pdo();
        $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-10-20 00:00:00');
        $pdo->exec('CREATE TABLE plans (id INTEGER PRIMARY KEY, builder_enabled INTEGER);
            CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER, plan_id INTEGER, service_type TEXT, status TEXT);
            CREATE TABLE websites (id INTEGER PRIMARY KEY, service_id INTEGER, site_path TEXT, builder_enrolled INTEGER DEFAULT 0, publish_status TEXT, published_at TEXT, updated_at TEXT);
            CREATE TABLE website_pages (id INTEGER PRIMARY KEY, website_id INTEGER);
            CREATE TABLE website_assets (id INTEGER PRIMARY KEY, website_id INTEGER);
            CREATE TABLE import_jobs (id INTEGER PRIMARY KEY, website_id INTEGER, status TEXT);
            CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT, created_at TEXT);
            INSERT INTO plans VALUES (1, 1);
            INSERT INTO services VALUES (1, 1, 1, "website_hosting", "active")');
        $pdo->prepare('INSERT INTO websites (id, service_id, site_path, publish_status) VALUES (1, 1, :path, "draft")')
            ->execute(['path' => $root . '/service-1/public']);
        $app->router()->post('/services/{id}/enroll-builder', [CustomerController::class, 'enrollBuilder']);
        $test($app, $pdo, $root);
    } finally {
        foreach (scandir($root . '/service-1/public') as $entry) {
            if (!in_array($entry, ['.', '..'], true)) {
                unlink($root . '/service-1/public/' . $entry);
            }
        }
        rmdir($root . '/service-1/public');
        rmdir($root . '/service-1');
        rmdir($root);
        $_SESSION = $previousSession;
    }
}

function submit_builder_enrollment(EnrollmentControllerApplication $app, array $body): void
{
    $request = new Request('POST', '/services/1/enroll-builder', [], $body, '', []);
    $app->router()->dispatch($request, $app);
}

$tests = [];
foreach ([
    'both CSRF values absent' => [[], ['confirm_builder_enrollment' => '1']],
    'request token absent' => [['_csrf_token' => 'fixture-csrf'], ['confirm_builder_enrollment' => '1']],
    'session token absent' => [[], ['_csrf' => 'fixture-csrf', 'confirm_builder_enrollment' => '1']],
    'wrong CSRF token' => [['_csrf_token' => 'fixture-csrf'], ['_csrf' => 'wrong', 'confirm_builder_enrollment' => '1']],
    'unchecked confirmation' => [['_csrf_token' => 'fixture-csrf'], ['_csrf' => 'fixture-csrf']],
    'false confirmation' => [['_csrf_token' => 'fixture-csrf'], ['_csrf' => 'fixture-csrf', 'confirm_builder_enrollment' => '0']],
    'array confirmation' => [['_csrf_token' => 'fixture-csrf'], ['_csrf' => 'fixture-csrf', 'confirm_builder_enrollment' => ['1']]],
] as $label => [$session, $body]) {
    $tests['Enrollment POST rejects ' . $label . ' without database or file changes'] = static function () use ($session, $body, $label): void {
        enrollment_controller_fixture(static function ($app, $pdo, $root) use ($session, $body, $label): void {
            $_SESSION = $session;
            submit_builder_enrollment($app, $body);
            test_assert_same('/services/1', $app->destination);
            test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            test_assert_same(['.', '..'], scandir($root . '/service-1/public'));
            $message = $_SESSION['_flashes'][0]['message'];
            test_assert_true(str_contains($message, str_contains($label, 'confirmation') ? 'Confirm that you want' : 'session expired'));
        });
    };
}
$tests['Enrollment POST rejects another customer and unsigned or admin sessions'] = static function (): void {
    enrollment_controller_fixture(static function ($app, $pdo): void {
        $body = ['_csrf' => 'fixture-csrf', 'confirm_builder_enrollment' => '1'];
        $app->signedIn['customer_id'] = 2;
        submit_builder_enrollment($app, $body);
        test_assert_same('/services/1', $app->destination);
        test_assert_same('Website service not found.', $_SESSION['_flashes'][0]['message']);
        $app->signedIn = null;
        submit_builder_enrollment($app, $body);
        test_assert_same('/login', $app->destination);
        $app->signedIn = ['id' => 7, 'customer_id' => 1, 'roles' => ['admin']];
        submit_builder_enrollment($app, $body);
        test_assert_same('/admin', $app->destination);
        test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    });
};
$tests['Enrollment POST is registered and explicitly enrolls an owned empty site only once'] = static function (): void {
    $bootstrap = file_get_contents(dirname(__DIR__, 2) . '/bootstrap/app.php');
    test_assert_true(str_contains($bootstrap, "->post('/services/{id}/enroll-builder', [App\\Controllers\\CustomerController::class, 'enrollBuilder'])"));
    test_assert_true(!str_contains($bootstrap, "->get('/services/{id}/enroll-builder'"));
    enrollment_controller_fixture(static function ($app, $pdo, $root): void {
        $body = ['_csrf' => 'fixture-csrf', 'confirm_builder_enrollment' => '1'];
        submit_builder_enrollment($app, $body);
        test_assert_same('/services/1', $app->destination);
        test_assert_same(1, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
        test_assert_same('success', $_SESSION['_flashes'][0]['type']);
        $audit = $pdo->query('SELECT actor_user_id, action, entity_type, entity_id FROM audit_logs')->fetchAll();
        test_assert_same([['actor_user_id' => 7, 'action' => 'builder.website_enrolled', 'entity_type' => 'website', 'entity_id' => 1]], $audit);
        test_assert_same(['.', '..'], scandir($root . '/service-1/public'));
        // Repeating the explicit request is idempotent even after building content.
        file_put_contents($root . '/service-1/public/index.html', 'Enrolled customer homepage');
        $pdo->exec("UPDATE websites SET publish_status = 'published', published_at = '2026-10-20 01:00:00'");
        submit_builder_enrollment($app, $body);
        test_assert_same('Enrolled customer homepage', file_get_contents($root . '/service-1/public/index.html'));
        test_assert_same('published', $pdo->query('SELECT publish_status FROM websites')->fetchColumn());
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    });
};
$tests['Enrollment POST preserves occupied custom sites and reports a safe refusal'] = static function (): void {
    enrollment_controller_fixture(static function ($app, $pdo, $root): void {
        file_put_contents($root . '/service-1/public/index.php', '<?php echo "Custom";');
        submit_builder_enrollment($app, ['_csrf' => 'fixture-csrf', 'confirm_builder_enrollment' => '1']);
        test_assert_same('/services/1', $app->destination);
        test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        test_assert_same('<?php echo "Custom";', file_get_contents($root . '/service-1/public/index.php'));
        test_assert_same('danger', $_SESSION['_flashes'][0]['type']);
        test_assert_true(str_contains($_SESSION['_flashes'][0]['message'], 'Existing files are never adopted'));
    });
};
return $tests;
