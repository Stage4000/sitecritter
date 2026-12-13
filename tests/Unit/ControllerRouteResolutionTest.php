<?php

declare(strict_types=1);

use App\Application;

return [
    'every declared controller route resolves to its callable action' => static function (): void {
        $routes = file_get_contents(dirname(__DIR__, 2) . '/bootstrap/app.php');
        test_assert_true(is_string($routes), 'Route declarations must be readable.');
        preg_match_all('/\[App\\\\Controllers\\\\([A-Za-z][A-Za-z0-9]*)::class,\s*\'([A-Za-z][A-Za-z0-9]*)\'\]/',
            $routes, $matches, PREG_SET_ORDER);
        test_assert_true(count($matches) >= 300, 'The check must cover the full controller route table.');
        $app = new Application([]);
        foreach ($matches as $match) {
            $class = 'App\\Controllers\\' . $match[1];
            $controller = $app->resolve($class);
            test_assert_true($controller instanceof $class && is_callable([$controller, $match[2]]),
                $class . '::' . $match[2] . ' must resolve before dispatch.');
        }
    },
];
