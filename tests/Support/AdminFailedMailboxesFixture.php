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


/** Seed only a disposable SQLite database used by mailbox-search tests. */
function admin_failed_mailbox_search_seed(Application $app): void
{
    $pdo = $app->db()->pdo();
    $pdo->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY, name TEXT);
        CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, name TEXT, service_type TEXT);
        CREATE TABLE mailboxes(id INTEGER PRIMARY KEY, service_id INTEGER, email_address TEXT, status TEXT, updated_at TEXT,
            password_hash TEXT, last_error TEXT);
        INSERT INTO customers VALUES (1, 'Team workshop'), (2, 'Other customer');
        INSERT INTO services VALUES (11, 1, 'Team inbox service', 'email_service'), (21, 2, 'Legacy inbox service', 'email_service'),
            (31, 2, 'Wrong service type', 'website_hosting');
        INSERT INTO mailboxes VALUES (1,21,'literal%_!@fixture.invalid','failed','2026-12-07','hidden-secret','hidden-error'),
            (99,21,'literal%_!active@fixture.invalid','active','2026-12-07','hidden-secret','hidden-error'),
            (100,31,'literal%_!wrong@fixture.invalid','failed','2026-12-07','hidden-secret','hidden-error');");
    $seed = $pdo->prepare("INSERT INTO mailboxes VALUES (?,11,?,'failed','2026-12-07','hidden-secret','hidden-error')");
    for ($id = 2; $id <= 36; $id++) { $seed->execute([$id, "team$id@fixture.invalid"]); }
}
