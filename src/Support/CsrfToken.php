<?php

declare(strict_types=1);

namespace App\Support;

/** Verify the token already issued to this browser session, without creating one. */
final class CsrfToken
{
    public static function verify(?string $token): bool
    {
        return self::matches($_SESSION['_csrf_token'] ?? null, $token);
    }

    private static function matches(mixed $expected, ?string $token): bool
    {
        return is_string($token) && $token !== '' && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }
}
