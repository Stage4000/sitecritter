<?php

declare(strict_types=1);

namespace App {
    use App\Http\Response;

    // Identity-only fixture: no DB, network, credentials, or real customer data.
    final class Application
    {
        public function __construct(private readonly ?array $actor) {}
        public function auth(): self { return $this; }
        public function user(): ?array { return $this->actor; }
        public function refreshRealUser(): ?array { return $this->actor; }
        public function inCustomerSupport(): bool { return false; }
        public function config(string $key, mixed $default = null): mixed
        {
            return match ($key) { 'name' => 'SiteCritter', 'customer_support_enabled' => true, default => $default };
        }
        public function render(string $template, array $data = [], int $status = 200): Response
        {
            if ($template !== 'admin/support-inbox') {
                return new Response($template, $status);
            }
            $app = $this;
            $authUser = $this->actor;
            $flashes = [];
            $platformDisplayName = 'Synthetic SiteCritter Brand';
            extract($data, EXTR_SKIP);
            ob_start();
            require __DIR__ . '/../../views/admin/support-inbox.php';
            $content = ob_get_clean();
            ob_start();
            require __DIR__ . '/../../views/layouts/app.php';
            return new Response(ob_get_clean(), $status);
        }
        public function redirect(string $path): Response
        {
            return new Response('', 302, ['Location' => $path]);
        }
    }
}
namespace App\Services {
    final class PlatformSuperAdmin
    {
        public function __construct(\App\Application $app) {}
        public static function isDirectSession(): bool
        {
            return !isset($_SESSION['customer_support_session']) && !isset($_SESSION['admin_customer_preview']);
        }
        public function accessFor(?array $actor): ?array { return ($actor['id'] ?? 0) === 3 ? ['full'] : null; }
    }
    final class CustomerSupportGrants
    {
        public const SESSION_KEY = 'customer_support_session';
        public const CONTROL_END = '/admin/customer-support/end';
        public static function id(mixed $value): ?int { return is_int($value) ? $value : null; }
        public static function session(): array { return ['admin_id' => 1, 'customer_id' => 8]; }
        public function __construct(\App\Application $app) {}
        public function admit(array $session, int $admin): array { return ['support_mode' => 'admin_switch']; }
    }
}
namespace {
    use App\Application;
    use App\Controllers\AdminSupportInboxController;
    use App\Http\Request;
    use App\Http\Router;
    use App\Services\AdminSupportPolicy;
    function e(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    function csrf_input(): string { return '<input type="hidden" name="csrf" value="synthetic">'; }

    foreach (['Http/Request', 'Http/Response', 'Http/Router', 'Services/AdminSupportPolicy', 'Controllers/AdminSupportInboxController'] as $file) {
        require __DIR__ . '/../../src/' . $file . '.php';
    }
    $router = new Router();
    $router->get('/admin/support', static fn (Request $request, Application $app) => (new AdminSupportInboxController($app))->index());
    $scenarios = [
        ['ordinary admin', ['id' => 1, 'name' => 'Synthetic admin', 'roles' => ['admin']], 'GET', '/admin/support', false, 200],
        ['super admin', ['id' => 3, 'name' => 'Synthetic full admin', 'roles' => []], 'GET', '/admin/support', false, 200],
        ['customer', ['id' => 2, 'name' => 'Synthetic customer', 'roles' => ['customer']], 'GET', '/admin/support', false, 403],
        ['signed out', null, 'GET', '/admin/support', false, 302],
        ['legacy preview', ['id' => 1, 'name' => 'Synthetic admin', 'roles' => ['admin']], 'GET', '/admin/support', 'legacy', 403],
        ['switched', ['id' => 1, 'name' => 'Synthetic admin', 'roles' => ['admin']], 'GET', '/admin/support', true, 403],
        ['wrong method', ['id' => 1, 'name' => 'Synthetic admin', 'roles' => ['admin']], 'POST', '/admin/support', false, 404],
        ['neighbor path', ['id' => 1, 'name' => 'Synthetic admin', 'roles' => ['admin']], 'GET', '/admin/support/setup', false, 404],
    ];
    $html = '';
    foreach ($scenarios as [$label, $actor, $method, $path, $switched, $expected]) {
        $_SESSION = match ($switched) {
            'legacy' => ['admin_customer_preview' => []],
            true => ['customer_support_session' => []],
            default => [],
        };
        $response = $router->dispatch(new Request($method, $path, [], [], '', []), new Application($actor));
        ob_start();
        $response->send();
        $body = ob_get_clean();
        if (http_response_code() !== $expected || (str_contains($body, 'data-support-surface="admin-panel"') !== ($expected === 200))) {
            throw new \RuntimeException($label . ' returned incorrect status or staff markup');
        }
        $headers = (new \ReflectionProperty($response, 'headers'))->getValue($response);
        if ($expected !== 404 && !str_contains($headers['Cache-Control'] ?? '', 'no-store')) {
            throw new \RuntimeException($label . ' missing its no-store header');
        }
        if ($label === 'signed out' && ($headers['Location'] ?? '') !== '/login') {
            throw new \RuntimeException('Signed-out staff route must go to the normal login');
        }
        if ($label === 'ordinary admin') { $html = $body; }
    }
    if (!AdminSupportPolicy::allows('GET', '/admin/support', '/admin/support')
        || AdminSupportPolicy::allows('POST', '/admin/support', '/admin/support')
        || AdminSupportPolicy::allows('GET', '/admin/support', '/admin/support/setup')) {
        throw new \RuntimeException('Admin route allowlist exceeded exact GET');
    }
    echo $html;
}
