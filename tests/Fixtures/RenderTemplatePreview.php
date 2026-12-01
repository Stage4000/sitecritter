<?php

declare(strict_types=1);

namespace App {
    class Application
    {
        public ?array $actor = null;
        public bool $switched = false;
        public $seen = 0;
        public function auth(): self { return $this; }
        public function refreshUser(): ?array { return $this->actor; }
        public function inCustomerSupport(): bool { return $this->switched; }
        public function templates(): self { return $this; }
        public function builder(): Services\BuilderService { return new Services\BuilderService($this); }
        public function config(string $key): ?string { return $key === 'url' ? 'https://example.invalid' : null; }
        public function redirect(string $path): Http\Response { return new Http\Response('', 302, ['Location' => $path]); }
        public function render(string $view, array $data, int $status): Http\Response { return new Http\Response('', $status); }
        public function templateWithPages(int $id): ?array
        {
            ++$this->seen;
            if ($id > 2) {
                return null;
            }
            return ['id' => $id, 'is_active' => $id === 1, 'category' => 'automotive repair', 'theme' => ['accent' => '#294e62'],
                'pages' => [
                    ['id' => 71, 'title' => 'Home', 'is_homepage' => 1, 'content' => ['sections' => [
                        ['type' => 'hero', 'heading' => 'secret-original-copy', 'button' => ['url' => 'https://tracker.invalid/']],
                        ['type' => 'gallery', 'items' => ['https://tracker.invalid/img']],
                        ['type' => 'form', 'enabled' => true],
                    ]]],
                    ['id' => 72, 'title' => 'Services & repairs', 'is_homepage' => 0, 'content' => ['sections' => [
                        ['type' => 'hero'], ['type' => 'features'],
                    ]]],
                ]];
        }
    }
}
namespace App\Services {
    final class PlatformSuperAdmin
    {
        public function __construct(private readonly \App\Application $app) {}
        public static function isDirectSession(): bool { return !isset($_SESSION['admin_customer_preview']); }
        public function accessFor(?array $user): ?string { return ($user['id'] ?? 0) === 99 && self::isDirectSession() ? 'owner' : null; }
    }
    final class CustomerSupportGrants
    {
        public const SESSION_KEY = 'customer_support_session';
    }
}
namespace {
    $root = $argv[1] ?? dirname(__DIR__, 2);
    $fallback = $argv[2] ?? $root;
    require $fallback . '/src/Support/helpers.php';
    spl_autoload_register(static function (string $class) use ($root, $fallback): void {
        $relative = '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        require (is_file($root . $relative) ? $root : $fallback) . $relative;
    });
    $app = new App\Application();
    $router = new App\Http\Router();
    $router->get('/templates/{id}/preview', static fn (App\Http\Request $r, App\Application $app) =>
        (new App\Controllers\TemplatePreviewController($app))->show($r));
    $customer = ['id' => 2, 'customer_id' => 3, 'roles' => ['customer']];
    $admin = ['id' => 9, 'roles' => ['admin']];
    $super = ['id' => 99, 'roles' => ['admin']];
    $metadata = new ReflectionProperty(App\Http\Response::class, 'headers');
    $run = static function ($actor, $method, $id, $page = null) use ($app, $router): array {
        $app->actor = $actor;
        $query = $page === null ? [] : ['page' => $page];
        $response = $router->dispatch(new App\Http\Request($method, '/templates/' . $id . '/preview', $query, [], '', []), $app);
        ob_start();
        $response->send();
        return [http_response_code(), (string) ob_get_clean(), $response];
    };
    foreach ([
        [null, 'GET', '1', null, 302], [$admin, 'GET', '1', null, 403],
        [$customer, 'GET', '2', null, 404], [$super, 'GET', '2', null, 200],
        [$customer, 'GET', '1', '73', 404], [$customer, 'GET', '999', null, 404],
        [$customer, 'GET', '1x', null, 404], [$customer, 'GET', '1', [], 404],
        [$customer, 'POST', '1', null, 404],
    ] as [$actor, $method, $id, $page, $expected]) {
        if ($run($actor, $method, $id, $page)[0] !== $expected) {
            throw new RuntimeException('Unexpected preview response: ' . $expected);
        }
    }
    $switched = ['id' => 8, 'customer_id' => 3, 'roles' => ['customer']];
    $app->switched = true;
    if ($run($switched, 'GET', '1')[0] !== 200 || $run($switched, 'GET', '2')[0] !== 404) {
        throw new RuntimeException('Unexpected effective customer preview result');
    }
    $app->switched = false;
    [$code, $home, $response] = $run($customer, 'GET', '1');
    $headers = $metadata->getValue($response);
    $second = $run($customer, 'GET', '1', '72')[1];
    foreach (['Alder Street Auto (Demo)', 'Fictional sample content', '/templates/1/preview?page=72',
        'Sending is off in preview', 'href="/templates/1/preview"', '/assets/builder-demos/auto-hero.webp', '/assets/builder-demos/auto-detail.webp', 'template-demo--auto'] as $expected) {
        if (!str_contains($home, $expected)) {
            throw new RuntimeException('Missing expected preview content: ' . $expected);
        }
    }
    if ($code !== 200 || str_contains($home, 'tracker.invalid') || str_contains($home, 'secret-original-copy')
        || str_contains($home, '<form ') || !str_contains($second, 'Services &amp; repairs')
        || !str_contains($second, 'Routine maintenance') || $headers['Cache-Control'] !== 'private, no-store'
        || !str_contains($headers['Content-Security-Policy'], "form-action 'none'") || $headers['X-Robots-Tag'] !== 'noindex, nofollow') {
        throw new RuntimeException('Preview is not safely contained or sample pages did not render');
    }
    echo "Template preview routing, roles, page controls, synthetic content, and no-send checks passed.\n";
}
