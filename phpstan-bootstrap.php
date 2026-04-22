<?php

declare(strict_types=1);

$rootPath = __DIR__;

require_once $rootPath . '/src/Support/helpers.php';

spl_autoload_register(static function (string $class) use ($rootPath): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = $rootPath . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});
