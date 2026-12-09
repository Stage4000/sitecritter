<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Search visibility is revision metadata, never an authorization decision.
 * @psalm-api Invoked by the public Builder renderer and the checked-release sitemap.
 */
final class BuilderPageSearchVisibility
{
    public static function excluded(mixed $schema): bool
    {
        return is_string($schema) ? self::setting(json_decode($schema, true)) : self::setting($schema);
    }

    private static function setting(mixed $schema): bool
    {
        return is_array($schema) && ($schema['exclude_from_search'] ?? null) === true;
    }
}
