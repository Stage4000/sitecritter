<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\BuilderController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use Tests\Support\BuilderSocialLinksFixture;

require_once __DIR__ . '/BuilderSocialLinksFixture.php';

/** Real router, controller, services, SQLite and rendered views; authentication alone is synthetic. */
class BuilderDraftControllerApplication extends Application
{
    public ?array $signedIn = ['id' => 7, 'customer_id' => 1, 'name' => 'Synthetic customer', 'roles' => ['customer']];

    public function auth(): AuthService
    {
        return new class($this) extends AuthService {
            public function __construct(private readonly BuilderDraftControllerApplication $fixture) {}
            public function user(): ?array { return $this->fixture->signedIn; }
        };
    }
}

function builder_draft_controller_application(BuilderSocialLinksFixture $fixture, array $overrides = []): BuilderDraftControllerApplication
{
    $app = new BuilderDraftControllerApplication(array_replace([
        'name' => 'Synthetic builder', 'url' => 'https://platform.example.test',
        'db' => ['dsn' => 'sqlite:' . $fixture->root . '/fixture.sqlite', 'user' => '', 'pass' => '', 'options' => [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]],
        'paths' => ['uploads' => $fixture->root . '/uploads', 'views' => dirname(__DIR__, 2) . '/views'],
    ], $overrides));
    $app->db()->pdo()->sqliteCreateFunction('NOW', static fn (): string => '2026-10-21 00:00:00');
    $app->router()->get('/services/{id}/builder', [BuilderController::class, 'index']);
    $app->router()->post('/services/{id}/builder/settings', [BuilderController::class, 'updateSettings']);
    $app->router()->get('/services/{id}/builder/pages/create', [BuilderController::class, 'createPage']);
    $app->router()->get('/services/{id}/builder/pages/{pageId}', [BuilderController::class, 'editPage']);
    $app->router()->post('/services/{id}/builder/pages', [BuilderController::class, 'storePage']);
    $app->router()->post('/services/{id}/builder/pages/{pageId}', [BuilderController::class, 'updatePage']);
    return $app;
}

/** @return array{status: int, body: string, headers: array} */
function builder_draft_response(Response $response): array
{
    $value = static fn (string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);
    return ['status' => $value('status'), 'body' => $value('body'), 'headers' => $value('headers')];
}

function builder_draft_request(BuilderDraftControllerApplication $app, string $path, array $body = [], string $method = 'POST'): array
{
    // Existing form-flow fixtures submit the version from a freshly opened editor.
    // Explicit versions are preserved for stale/malformed request regressions.
    if ($method === 'POST' && !array_key_exists('access_revision', $body)
        && preg_match('~\A/services/[0-9]+/builder/pages/([0-9]+)\z~D', $path, $match) === 1) {
        $statement = $app->db()->pdo()->prepare('SELECT current_revision_id FROM website_pages WHERE id = ?');
        $statement->execute([(int) $match[1]]);
        $body['access_revision'] = (string) ($statement->fetchColumn() ?: 0);
    }
    if ($method === 'POST' && preg_match('~\A/services/([0-9]+)/builder/settings\z~D', $path, $match) === 1
        && (!array_key_exists('settings_identity', $body) || !array_key_exists('settings_version', $body))) {
        try {
            $user = $app->auth()->user();
            $context = $app->builder()->websiteForCustomerService((int) ($user['customer_id'] ?? 0), (int) $match[1]);
            $snapshot = \App\Services\BuilderSettingsSnapshot::forWebsite($context['website'], (int) $match[1]);
            $body += ['settings_identity' => $user['id'] . ':' . $user['customer_id'] . ':' . $snapshot['identity'], 'settings_version' => $snapshot['version']];
        } catch (RuntimeException) { /* Unauthorized form requests stay unauthorized. */ }
    }
    return builder_draft_response($app->router()->dispatch(new Request($method, $path, [], $body, '', []), $app));
}

function with_builder_draft_controller(callable $test): void
{
    $session = $_SESSION ?? [];
    $_SESSION = ['_csrf_token' => 'synthetic-browser-token', 'unrelated_tab' => 'keep'];
    $fixture = new BuilderSocialLinksFixture();
    try {
        $test(builder_draft_controller_application($fixture), $fixture);
    } finally {
        $fixture->cleanup();
        $_SESSION = $session;
    }
}
