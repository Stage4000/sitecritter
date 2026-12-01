<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;

final class AdminSupportPolicy
{
    /** @param array<mixed>|null $actor */
    public static function fullPanel(Application $app, ?array $actor): bool
    {
        return (new PlatformSuperAdmin($app))->accessFor($actor) !== null;
    }

    public static function isAdminPath(string $path): bool
    {
        return $path === '/admin' || str_starts_with($path, '/admin/');
    }

    public static function allows(string $method, string $route, string $path): bool
    {
        return match ($method . ' ' . $route) {
            'GET /admin/customers', 'GET /admin/services', 'GET /admin/customer-preview',
            'POST /admin/customer-preview/end', 'POST /admin/customer-support/end' => $route === $path,
            'GET /admin/customers/{id}', 'GET /admin/services/{id}',
            'POST /admin/customers/{id}/preview', 'POST /admin/customers/{id}/switch' => preg_match(
                '#\A' . str_replace('\{id\}', '[1-9][0-9]*', preg_quote($route, '#')) . '\z#',
                $path
            ) === 1,
            default => false,
        };
    }
}
