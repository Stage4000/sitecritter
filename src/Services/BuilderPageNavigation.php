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
        if (!is_string($slug) || ($canonical = BuilderLinkReview::pagePath($slug)) === null) {
            return null;
        }
        if ($canonical === '/') {
            return '/';
        }
        // Construct a site-local reference from individually encoded path segments.
        // Preserve the slash that checked publication chooses for nested pages.
        $segments = explode('/', substr($canonical, 1));
        return '/' . implode('/', array_map(rawurlencode(...), $segments)) . (str_ends_with($slug, '/') ? '/' : '');
    }

    /** Catalog previews build destinations from their own route and numeric page IDs. */
    public static function previewHref(string $base, mixed $pageId): ?string
    {
        if (!is_int($pageId) || $pageId < 1 || preg_match('~\A/templates/[1-9][0-9]*/preview\z~D', $base) !== 1) {
            return null;
        }
        return $base . '?page=' . $pageId;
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
