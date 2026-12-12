<?php

declare(strict_types=1);

namespace App\Http;

use App\Application;
use App\Services\AdminSupportPolicy;
use App\Services\CustomerSupportGrants;
use Closure;
use InvalidArgumentException;
use UnexpectedValueException;
use Throwable;

class Router
{
    /** @var list<array{method:string,path:string,regex:string,handler:Closure(Request,Application):Response}> */
    private array $routes = [];

    public function get(string $path, mixed $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, mixed $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function add(string $method, string $path, mixed $handler): void
    {
        $normalizedPath = rtrim($path, '/') === '' ? '/' : rtrim($path, '/');

        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $normalizedPath,
            'regex' => $this->compilePathToRegex($normalizedPath),
            'handler' => $this->bindHandler($handler),
        ];
    }

    public function dispatch(Request $request, Application $app): Response
    {
        if (!isset($_SESSION[CustomerSupportGrants::SESSION_KEY])) {
            return $this->dispatchRoute($request, $app);
        }
        $headers = ['Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer'];
        $session = CustomerSupportGrants::session();
        try {
            $real = $app->auth()->refreshRealUser();
            $admin = CustomerSupportGrants::id($real['id'] ?? null);
            if ($app->config('customer_support_enabled', false) !== true || $session === null || $admin === null
                || !self::hasAdminRole($real) || $session['admin_id'] !== $admin) {
                unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);
                return new Response('Customer support is no longer authorized. Open the admin panel again.', 403, $headers);
            }
            if ($request->path() === CustomerSupportGrants::CONTROL_END && $request->method() === 'POST') {
                return $this->dispatchRoute($request, $app)->withHeaders($headers);
            }
            $grants = new CustomerSupportGrants($app);
            $customer = $grants->admit($session, $admin);
            if ($customer === null) {
                unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);
                if ($request->method() !== 'GET') {
                    return new Response('Customer support ended. No action was taken.', 403, $headers);
                }
                return new Response('', 303, ['Location' => '/admin/customers/' . $session['customer_id']] + $headers);
            }
            $path = $request->path();
            $method = $request->method();
            $read = $method === 'GET' && ($path === '/dashboard'
                || preg_match('#\A/support/services/[1-9][0-9]*\z#', $path) === 1);
            $editor = ($customer['support_mode'] ?? null) === 'admin_switch' && in_array($method, ['GET', 'POST'], true)
                && preg_match('#\A/support/services/[1-9][0-9]*/pages/[1-9][0-9]*\z#', $path) === 1;
            $ordering = ($customer['support_mode'] ?? null) === 'admin_switch'
                && (($method === 'GET' && $path === '/catalog')
                    || ($method === 'POST' && in_array($path, ['/orders', '/orders/free-website', '/billing/checkout'], true)));
            $builderWork = ($customer['support_mode'] ?? null) === 'admin_switch' && (
                ($method === 'GET' && preg_match('#\A/services/[1-9][0-9]*(?:/builder(?:/pages/(?:create|[1-9][0-9]*(?:/preview)?))?|/statistics)?\z#D', $path) === 1)
                || ($method === 'POST' && preg_match('#\A/services/[1-9][0-9]*/builder(?:/(?:pages(?:/[1-9][0-9]*)?|settings|templates/apply|publish|unpublish))?\z#D', $path) === 1)
            );
            $templatePreview = ($customer['support_mode'] ?? null) === 'admin_switch'
                && $method === 'GET' && preg_match('#\A/templates/[1-9][0-9]*/preview\z#D', $path) === 1;
            if (!$read && !$editor && !$ordering && !$builderWork && !$templatePreview) {
                return $app->render('support/unavailable', ['canEnd' => true], 403)->withHeaders($headers);
            }
            $response = $app->auth()->renderInCustomerSupport($customer, fn (): Response => $this->dispatchRoute($request, $app));
            if ($method === 'GET' && $grants->admit($session, $admin) === null) {
                unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);
                return new Response('', 303, ['Location' => '/admin/customers/' . $session['customer_id']] + $headers);
            }
            return $response->withHeaders($headers);
        } catch (Throwable) {
            return new Response('Customer support access or the result could not be verified. Check the current state before retrying.', 503, $headers);
        }
    }

    private function dispatchRoute(Request $request, Application $app): Response
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method()) {
                continue;
            }

            if (!preg_match($route['regex'], $request->path(), $matches)) {
                continue;
            }

            if (AdminSupportPolicy::isAdminPath($request->path())) {
                $headers = ['Cache-Control' => 'private, no-store, max-age=0'];
                // Refresh the real actor; the existing switched-session dispatcher controls
                // access before this point and sends only its end action to /admin.
                try {
                    $actor = $app->auth()->refreshRealUser();
                } catch (Throwable) {
                    return new Response('Admin access could not be verified.', 503, $headers);
                }
                // Keep each existing controller's signed-out behavior and its own checks.
                if ($actor !== null && !AdminSupportPolicy::fullPanel($app, $actor)) {
                    $isAdmin = self::hasAdminRole($actor);
                    if ($isAdmin && $route['method'] === 'GET' && $route['path'] === '/admin'
                        && $request->path() === '/admin') {
                        return new Response('', 303, ['Location' => '/admin/customers'] + $headers);
                    }
                    if (!$isAdmin || !AdminSupportPolicy::allows($route['method'], $route['path'], $request->path())) {
                        return new Response('This admin page is not available to your account.', 403, $headers);
                    }
                }

                return $this->invokeRoute($request, $app, $route['handler'], $matches)->withHeaders($headers);
            }

            return $this->invokeRoute($request, $app, $route['handler'], $matches);
        }

        return $app->render('errors/404', [], 404);
    }

    /**
     * Normalize the two supported handler forms once while registering routes.
     * Resolve controller instances at dispatch time, as before.
     *
     * @return Closure(Request,Application):Response
     */
    private function bindHandler(mixed $handler): Closure
    {
        if (is_array($handler) && is_string($handler[0] ?? null)) {
            $class = $handler[0];
            $method = $handler[1] ?? null;
            if (!is_string($method) || $method === '') {
                throw new InvalidArgumentException('A controller route requires an action name.');
            }
            return static function (Request $request, Application $app) use ($class, $method): Response {
                $action = [$app->resolve($class), $method];
                if (!is_callable($action)) {
                    throw new UnexpectedValueException('The registered route action is not callable.');
                }
                return self::checkedResponse($action($request));
            };
        }
        if (!is_callable($handler)) {
            throw new InvalidArgumentException('A route requires a callable or controller action.');
        }
        return static fn (Request $request, Application $app): Response =>
            self::checkedResponse($handler($request, $app));
    }

    private static function checkedResponse(mixed $response): Response
    {
        if (!$response instanceof Response) {
            throw new UnexpectedValueException('The registered route did not return an HTTP response.');
        }
        return $response;
    }

    /** @param array<mixed>|null $actor */
    private static function hasAdminRole(?array $actor): bool
    {
        $roles = $actor['roles'] ?? null;
        return is_array($roles) && in_array('admin', $roles, true);
    }

    /**
     * @param Closure(Request,Application):Response $handler
     * @param array<array-key,string> $matches
     */
    private function invokeRoute(Request $request, Application $app, Closure $handler, array $matches): Response
    {
        $params = [];
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $params[$key] = $value;
            }
        }
        $request->setRouteParams($params);
        return $handler($request, $app);
    }

    private function compilePathToRegex(string $path): string
    {
        if ($path === '/') {
            return '#^/$#';
        }

        $segments = explode('/', trim($path, '/'));
        $parts = [];

        foreach ($segments as $segment) {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $segment, $matches) === 1) {
                $parts[] = '(?P<' . $matches[1] . '>[^/]+)';
                continue;
            }

            $parts[] = preg_quote($segment, '#');
        }

        return '#^/' . implode('/', $parts) . '$#';
    }
}
