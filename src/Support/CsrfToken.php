<?php

declare(strict_types=1);

namespace App\Support;

/** Issue session form tokens and verify existing ones without creating a token. */
final class CsrfToken
{
    public static function issue(): string
    {
        $token = $_SESSION['_csrf_token'] ?? null;
        if (!is_string($token) || $token === '' || $token === '0') {
            $token = bin2hex(random_bytes(32));
            $_SESSION['_csrf_token'] = $token;
        }
        return $token;
    }

    public static function input(): string
    {
        return '<input type="hidden" name="_csrf" value="'
            . htmlspecialchars(self::issue(), ENT_QUOTES, 'UTF-8') . '">';
    }

    public static function verify(?string $token): bool
    {
        return self::matches($_SESSION['_csrf_token'] ?? null, $token);
    }

    private static function matches(mixed $expected, ?string $token): bool
    {
        return is_string($token) && $token !== '' && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }
}
