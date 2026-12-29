<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Only presentation choices travel with a public page. A copy has no release or access policy. */
final class BuilderPageCopy
{
    /**
     * @param array<mixed> $assets
     * @return array<mixed>
     */
    public static function schema(mixed $json, array $assets, string $platformUrl): array
    {
        // Keep the original stack, including draft-only blocks, in the editor.
        $invalid = 'Reopen the saved page and check its settings before making a copy.';
        /** @var mixed $schema */
        $schema = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($schema)) {
            throw new RuntimeException($invalid);
        }
        if (BuilderPageAccess::policy($schema) !== null) {
            throw new RuntimeException('Members-only pages cannot be copied into a new public draft.');
        }
        /** @var mixed $sections */
        $sections = ($schema['version'] ?? null) === 1
            ? ($schema['sections'] ?? null) : BuilderBlockStack::stored($schema);
        if (!is_array($sections) || !array_is_list($sections) || count($sections) > BuilderBlockStack::MAX_BLOCKS) {
            throw new RuntimeException($invalid);
        }
        /** @var mixed $section */
        foreach ($sections as $section) {
            if (!is_array($section) || !in_array($section['type'] ?? null, BuilderBlockStack::TYPES, true)
                || (array_key_exists('draft_only', $section) && !is_bool($section['draft_only']))) {
                throw new RuntimeException($invalid);
            }
            if (BuilderPrivateProjectMedia::placements($section) !== []) {
                throw new RuntimeException('This page uses private project pictures that belong to the original draft. Choose another saved page.');
            }
            if (($schema['version'] ?? null) === 1 && in_array($section['type'], ['features', 'gallery'], true)) {
                $items = $section['items'] ?? [];
                if (!is_array($items) || array_filter($items, 'is_string') !== $items) {
                    throw new RuntimeException($invalid);
                }
            }
        }
        if (($schema['version'] ?? null) === BuilderBlockStack::VERSION) {
            // Reuse the actual create-page parser and this site's assets. A
            // private picture on a different draft grants no new permissions.
            BuilderBlockStack::parse(json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $assets, $platformUrl);
        }
        if (array_key_exists('share_card', $schema) && !is_string($schema['share_card'])) {
            throw new RuntimeException($invalid);
        }
        foreach (['hide_from_navigation', 'exclude_from_search'] as $key) {
            if (array_key_exists($key, $schema) && !is_bool($schema[$key])) {
                throw new RuntimeException($invalid);
            }
        }
        return $schema;
    }

    /**
     * @param array<mixed> $schema
     * @return array{hide_from_navigation:string,exclude_from_search:string,share_card:string}
     */
    public static function settings(array $schema, int $serviceId): array
    {
        $share = BuilderShareCard::apply($schema, [], $serviceId, $schema);
        return [
            'hide_from_navigation' => BuilderPageNavigation::hidden($schema) ? '1' : '0',
            'exclude_from_search' => BuilderPageSearchVisibility::excluded($schema) ? '1' : '0',
            'share_card' => BuilderShareCard::setting($share),
        ];
    }
}
