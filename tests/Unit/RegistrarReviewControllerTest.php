<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Services\AuthService;
use App\Services\RegistrarOperationLedger;

require_once dirname(__DIR__) . '/Support/RegistrarLedgerFixture.php';

/** Route through the production registration, with a disposable ledger and controlled session refresh. */
function with_registrar_review_route(callable $test): void
{
    $previousSession = $_SESSION ?? [];
    $_SESSION = ['_csrf_token' => 'fixture-review-csrf'];
    try {
        [$queueApp, $pdo] = registrar_ledger_fixture();
        $ledger = new RegistrarOperationLedger($pdo);
        $job = registrar_ledger_claim($queueApp);
        $operation = $ledger->hold($job);
        $second = registrar_ledger_claim($queueApp, registrar_ledger_payload(name: 'another-review.invalid', service: 2));
        $secondOperation = $ledger->hold($second);
        $pdo->exec("UPDATE jobs SET status='failed'; UPDATE job_attempts SET status='failed'");

        $auth = new class($pdo) extends AuthService {
            private ?array $identity = ['id' => 10, 'roles' => ['admin']];
            public int $refreshCount = 0;
            public ?Closure $afterRefresh = null;

            public function __construct(private readonly PDO $fixture) {}

            public function user(): ?array { return $this->identity; }

            public function refreshUser(): ?array
            {
                $this->refreshCount++;
                $active = (int) $this->fixture->query('SELECT is_active FROM users WHERE id=10')->fetchColumn();
                $roles = $this->fixture->query('SELECT r.name FROM roles r INNER JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=10')->fetchAll(PDO::FETCH_COLUMN);
                $this->identity = $active === 1 ? ['id' => 10, 'roles' => $roles] : null;
                if ($this->afterRefresh !== null) {
                    ($this->afterRefresh)();
                }
                return $this->identity;
            }
        };
        $app = new class($auth, new RegistrarLedgerDatabase($pdo)) extends Application {
            public int $databaseRequests = 0;

            public function __construct(private readonly AuthService $fixtureAuth, private readonly Database $fixtureDatabase)
            {
                parent::__construct([]);
            }

            public function auth(): AuthService { return $this->fixtureAuth; }

            public function db(): Database
            {
                $this->databaseRequests++;
                return $this->fixtureDatabase;
            }

            public function render(string $template, array $data = [], int $status = 200): Response
            {
                return new Response($template, $status);
            }
        };
        /** @var Application $routeSource */
        $routeSource = (static fn (): Application => require dirname(__DIR__, 2) . '/bootstrap/app.php')();
        $test($routeSource->router(), $app, $pdo, $auth, $job, $operation, $secondOperation);
        test_assert_same([], $queueApp->messages->notifications);
    } finally {
        $_SESSION = $previousSession;
    }
}

function registrar_review_route(Router $router, Application $app, int $job, array $body, array $query = [], string $method = 'POST'): array
{
    $response = $router->dispatch(new Request($method, '/admin/jobs/' . $job . '/registrar-review', $query, $body, '', []), $app);
    $property = static fn (string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);
    return ['status' => $property('status'), 'location' => $property('headers')['Location'] ?? null];
}

function registrar_review_form(array $operation, string $action = 'quarantine'): array
{
    return ['_csrf' => 'fixture-review-csrf', 'operation_id' => (string) $operation['operation_id'],
        'revision' => (string) $operation['revision'], 'action' => $action, 'evidence_sha256' => str_repeat('b', 64)];
}

function registrar_review_route_snapshot(PDO $pdo): array
{
    $result = [];
    foreach (['domains', 'jobs', 'job_attempts', 'domain_registrar_operations', 'domain_registrar_operation_attempts', 'domain_registrar_operation_reviews'] as $table) {
        $result[$table] = $pdo->query('SELECT * FROM ' . $table)->fetchAll(PDO::FETCH_ASSOC);
    }
    return $result;
}

return [
    'Admin registrar review quarantines or cancels an exact held intent and records the acting admin' => static function (): void {
        foreach (['quarantine' => 'uncertain', 'cancel-unexecuted' => 'cancelled'] as $action => $state) {
            with_registrar_review_route(static function (Router $router, Application $app, PDO $pdo, AuthService $auth, array $job, array $operation) use ($action, $state): void {
                $id = (int) $job['id'];
                $before = registrar_review_route_snapshot($pdo);
                $response = registrar_review_route($router, $app, $id, registrar_review_form($operation, $action));
                test_assert_same(['status' => 303, 'location' => '/admin/jobs/' . $id], $response);
                test_assert_same(1, $auth->refreshCount);
                test_assert_same([['type' => 'success', 'message' => 'Local registrar review recorded.']], consume_flashes());

                $after = registrar_review_route_snapshot($pdo);
                foreach (['domains', 'jobs', 'job_attempts', 'domain_registrar_operation_attempts'] as $table) {
                    test_assert_same($before[$table], $after[$table]);
                }
                test_assert_same($state, $after['domain_registrar_operations'][0]['state']);
                test_assert_same(2, (int) $after['domain_registrar_operations'][0]['revision']);
                test_assert_same($state === 'uncertain' ? 'synthetic-example.invalid' : null, $after['domain_registrar_operations'][0]['active_domain']);
                test_assert_same($before['domain_registrar_operations'][1], $after['domain_registrar_operations'][1]);
                test_assert_count(1, $after['domain_registrar_operation_reviews']);
                $review = $after['domain_registrar_operation_reviews'][0];
                test_assert_same((int) $operation['operation_id'], (int) $review['operation_id']);
                test_assert_same(10, (int) $review['actor_user_id']);
                test_assert_same(2, (int) $review['revision']);
                test_assert_same($action, $review['action']);
                test_assert_same(str_repeat('b', 64), $review['evidence_sha256']);
                test_assert_same(false, $pdo->inTransaction());
            });
        }
    },
    'Admin registrar review rejects GET, query-only input, CSRF errors and malformed form data' => static function (): void {
        with_registrar_review_route(static function (Router $router, Application $app, PDO $pdo, AuthService $auth, array $job, array $operation): void {
            $id = (int) $job['id'];
            $before = registrar_review_route_snapshot($pdo);
            $valid = registrar_review_form($operation);
            test_assert_same(404, registrar_review_route($router, $app, $id, $valid, [], 'GET')['status']);
            $invalid = [
                [[], $valid],
                [array_replace($valid, ['_csrf' => 'wrong']), []],
                [array_replace($valid, ['_csrf' => ['fixture-review-csrf']]), []],
                [array_replace($valid, ['operation_id' => ['1']]), []],
                [array_replace($valid, ['evidence_sha256' => str_repeat('B', 64)]), []],
                [array_replace($valid, ['action' => 'dispatch']), []],
                [array_replace($valid, ['revision' => '1e0']), []],
            ];
            foreach ($invalid as [$body, $query]) {
                test_assert_same(['status' => 303, 'location' => '/admin/jobs/' . $id], registrar_review_route($router, $app, $id, $body, $query));
                test_assert_true(consume_flashes()[0]['type'] !== 'success');
                test_assert_same($before, registrar_review_route_snapshot($pdo));
            }
            test_assert_same(false, $pdo->inTransaction());
        });
    },
    'Admin registrar review refuses a cross-job operation, changed payload, expired revision and revoked admin' => static function (): void {
        with_registrar_review_route(static function (Router $router, Application $app, PDO $pdo, AuthService $auth, array $job, array $operation, array $secondOperation): void {
            $id = (int) $job['id'];
            $before = registrar_review_route_snapshot($pdo);
            foreach ([registrar_review_form($secondOperation), array_replace(registrar_review_form($operation), ['revision' => '2'])] as $wrong) {
                test_assert_same(['status' => 303, 'location' => '/admin/jobs/' . $id], registrar_review_route($router, $app, $id, $wrong));
                test_assert_true(consume_flashes()[0]['type'] !== 'success');
                test_assert_same($before, registrar_review_route_snapshot($pdo));
            }

            $changeJob = $pdo->prepare('UPDATE jobs SET payload_json=:payload WHERE id=:id');
            $changeJob->execute(['payload' => '{"expected_provider":"simulated"}', 'id' => $id]);
            $changed = registrar_review_route_snapshot($pdo);
            test_assert_same(['status' => 303, 'location' => '/admin/jobs/' . $id], registrar_review_route($router, $app, $id, registrar_review_form($operation)));
            test_assert_true(consume_flashes()[0]['type'] !== 'success');
            test_assert_same($changed, registrar_review_route_snapshot($pdo));
            $changeJob->execute(['payload' => $job['payload_json'], 'id' => $id]);
            test_assert_same($before, registrar_review_route_snapshot($pdo));

            $pdo->exec('DELETE FROM user_roles WHERE user_id=10');
            $databaseRequests = $app->databaseRequests;
            $response = registrar_review_route($router, $app, $id, registrar_review_form($operation));
            test_assert_true($response['location'] !== '/admin/jobs/' . $id);
            test_assert_same($databaseRequests, $app->databaseRequests, 'Refresh must deny the revoked role before the controller accesses the ledger.');
            test_assert_same($before, registrar_review_route_snapshot($pdo));
            consume_flashes();

            $pdo->exec('INSERT INTO user_roles VALUES(10,1)');
            $auth->afterRefresh = static fn () => $pdo->exec('UPDATE users SET is_active=0 WHERE id=10');
            $response = registrar_review_route($router, $app, $id, registrar_review_form($operation));
            test_assert_same(['status' => 303, 'location' => '/admin/jobs/' . $id], $response);
            test_assert_same('The registrar review could not be confirmed. Reload the job and check its current state.', consume_flashes()[0]['message']);
            test_assert_same($before, registrar_review_route_snapshot($pdo));
            test_assert_same(false, $pdo->inTransaction());
        });
    },
    'Admin registrar review never releases a quarantined hold with a fresh cancellation form' => static function (): void {
        with_registrar_review_route(static function (Router $router, Application $app, PDO $pdo, AuthService $auth, array $job, array $operation): void {
            $id = (int) $job['id'];
            registrar_review_route($router, $app, $id, registrar_review_form($operation));
            test_assert_same('success', consume_flashes()[0]['type']);
            $before = registrar_review_route_snapshot($pdo);
            $operation['revision'] = 2;
            $response = registrar_review_route($router, $app, $id, registrar_review_form($operation, 'cancel-unexecuted'));
            test_assert_same(['status' => 303, 'location' => '/admin/jobs/' . $id], $response);
            test_assert_true(consume_flashes()[0]['type'] !== 'success');
            test_assert_same('synthetic-example.invalid', $before['domain_registrar_operations'][0]['active_domain']);
            test_assert_same($before, registrar_review_route_snapshot($pdo));
        });
    },
];
