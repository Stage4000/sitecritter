<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Menu visibility is revision metadata, not an access or publication rule.
 * @psalm-api Invoked by the customer Builder editor and publication render paths.
 */
final class BuilderPageNavigation
{
    public static function hidden(mixed $schema): bool
    {
        return self::schemaHidden(is_string($schema) ? json_decode($schema, true) : $schema);
    }

    private static function schemaHidden(mixed $schema): bool
    {
        return is_array($schema) && ($schema['hide_from_navigation'] ?? null) === true;
    }

    /** Return only saved page paths approved for a site-local menu. */
    public static function href(mixed $slug): ?string
    {
        // Validate the canonical form without changing the emitted trailing
        // slash that the checked release renderer chooses for nested pages.
        return is_string($slug) && BuilderLinkReview::pagePath($slug) !== null ? $slug : null;
    }

    /** @param array<mixed> $page */
    public static function visible(array $page): bool
    {
        if (($page['slug'] ?? null) === '/' || in_array($page['is_homepage'] ?? null, [1, '1', true], true)) {
            return true;
        }

        // Legacy rebuilds pass the published revision; previews and checked
        // release candidates pass the exact current revision they are rendering.
        return !self::hidden($page['published_content'] ?? $page['current_content_json'] ?? null);
    }
}
