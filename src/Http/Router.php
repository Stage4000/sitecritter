<?php

declare(strict_types=1);

namespace App\Http;

use App\Application;

class Router
{
    /** @var array<mixed> */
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
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request, Application $app): Response
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method()) {
                continue;
            }

            if (!preg_match($route['regex'], $request->path(), $matches)) {
                continue;
            }

            $params = [];

            foreach ($matches as $key => $value) {
                if (!is_int($key)) {
                    $params[$key] = $value;
                }
            }

            $request->setRouteParams($params);

            $handler = $route['handler'];

            if (is_array($handler) && is_string($handler[0])) {
                $controller = $app->resolve($handler[0]);
                $method = $handler[1];

                return $controller->{$method}($request);
            }

            return $handler($request, $app);
        }

        return $app->render('errors/404', [], 404);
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
