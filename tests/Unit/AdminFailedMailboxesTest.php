<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AdminController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

/** @return array{Application, AuthService} */
function admin_failed_mailboxes_fixture(?string $role): array
{
    $identity = new class($role) extends AuthService {
        public function __construct(private readonly ?string $role) {}
        public function user(): ?array { return $this->role === null ? null : ['id' => 7, 'roles' => [$this->role]]; }
    };
    $app = new class($identity) extends Application {
        public function __construct(private readonly AuthService $identity)
        {
            parent::__construct(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
                'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]);
        }
        public function auth(): AuthService { return $this->identity; }
        public function render(string $template, array $data = [], int $status = 200): Response
        {
            test_assert_same('admin/failed-mailboxes', $template);
            extract($data, EXTR_SKIP);
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/admin/failed-mailboxes.php';
                return new Response((string) ob_get_contents(), $status);
            } finally {
                ob_end_clean();
            }
        }
    };
    return [$app, $identity];
}

/** @param array<mixed> $query */
function admin_failed_mailboxes_request(Application $app, array $query = []): Response
{
    return $app->resolve(AdminController::class)->failedMailboxes(new Request('GET', '/admin/mail/failed-mailboxes', $query, [], '', []));
}

function admin_failed_mailboxes_value(Response $response, string $property): mixed
{
    return (new ReflectionProperty(Response::class, $property))->getValue($response);
}

return [
    'staff mailbox failure queue enforces the admin guard before reading mailbox records' => static function (): void {
        foreach ([[null, '/login'], ['customer', '/dashboard']] as [$role, $redirect]) {
            $_SESSION = [];
            [$app] = admin_failed_mailboxes_fixture($role);
            $result = admin_failed_mailboxes_request($app);
            test_assert_same(302, admin_failed_mailboxes_value($result, 'status'));
            test_assert_same($redirect, admin_failed_mailboxes_value($result, 'headers')['Location']);
        }
    },
    'staff mailbox failure queue rejects malformed pagination even when mailbox storage is unavailable' => static function (): void {
        $_SESSION = [];
        [$app] = admin_failed_mailboxes_fixture('admin');
        foreach ([['25'], '0', '5e1', '999999999999999999999999999999', '-1'] as $bad) {
            $result = admin_failed_mailboxes_request($app, ['before' => $bad]);
            test_assert_same(422, admin_failed_mailboxes_value($result,'status'));
            test_assert_true(str_contains(admin_failed_mailboxes_value($result,'body'), 'This page reference is invalid'));
        }
    },
    'staff mailbox failure queue pages through exact failed inboxes without exposing credentials or raw errors' => static function (): void {
        $_SESSION = [];
        [$app] = admin_failed_mailboxes_fixture('admin');
        $pdo = $app->db()->pdo();
        $pdo->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, name TEXT, service_type TEXT);
            CREATE TABLE mailboxes(id INTEGER PRIMARY KEY, service_id INTEGER, email_address TEXT, status TEXT, updated_at TEXT,
                password_hash TEXT, last_error TEXT);
            INSERT INTO customers VALUES (1, 'Alpha <private>'), (2, 'Beta');
            INSERT INTO services VALUES (11, 1, 'First inbox service', 'email_service'), (21, 2, 'Second inbox service', 'email_service'),
                (31, 2, 'Non-mail service', 'website_hosting');
            INSERT INTO mailboxes VALUES (50, 11, 'active@fixture.invalid', 'active', '2026-12-07', 'not-rendered', 'secret-error'),
                (51, 31, 'wrong-service@fixture.invalid', 'failed', '2026-12-07', 'not-rendered', 'secret-error');");
        $seed = $pdo->prepare("INSERT INTO mailboxes VALUES (?, ?, ?, 'failed', '2026-12-07', 'not-rendered', 'secret-error')");
        for ($id = 1; $id <= 32; $id++) {
            $seed->execute([$id, $id === 32 ? 21 : 11, "box$id@fixture.invalid"]);
        }
        $r = admin_failed_mailboxes_request($app);
        $html = admin_failed_mailboxes_value($r, 'body');
        test_assert_same(200, admin_failed_mailboxes_value($r, 'status'));
        test_assert_same(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'], admin_failed_mailboxes_value($r, 'headers'));
        test_assert_same(30, substr_count($html, '#staff-mailbox-'));
        test_assert_true(str_contains($html, '/admin/services/21#staff-mailbox-32'));
        test_assert_true(str_contains($html, 'Alpha &lt;private&gt;'));
        test_assert_true(str_contains($html, '/admin/mail/failed-mailboxes?before=3'));
        foreach (['not-rendered','secret-error','active@fixture.invalid','wrong-service@fixture.invalid','box2@fixture.invalid'] as $excluded) {
            test_assert_true(!str_contains($html, $excluded), $excluded);
        }
        $older = admin_failed_mailboxes_value(admin_failed_mailboxes_request($app, ['before'=>'3']), 'body');
        test_assert_same(2, substr_count($older, '#staff-mailbox-'));
        test_assert_true(str_contains($older, '/admin/services/11#staff-mailbox-2'));
        test_assert_true(!str_contains($older, '?before='));
        $pdo->exec("UPDATE mailboxes SET status='active'");
        $empty = admin_failed_mailboxes_value(admin_failed_mailboxes_request($app), 'body');
        test_assert_true(str_contains($empty, 'No failed mailboxes are currently recorded.'));
    },
];
