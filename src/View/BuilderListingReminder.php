<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageAccess;
use App\Services\BuilderPageDesigns;
use RuntimeException;

/** A hint for a first release. Never interpolate customer or example text. */
final class BuilderListingReminder
{
    /** @param array<mixed> $website */
    public static function matches(array $website, int $pageId, int $revision): bool
    {
        if ($revision < 1 || !is_array($website['pages'] ?? null)) {
            return false;
        }
        foreach ($website['pages'] as $page) {
            if (!is_array($page) || (int) ($page['id'] ?? 0) !== $pageId) {
                continue;
            }
            if ((int) ($page['current_revision_id'] ?? 0) !== $revision) {
                return false;
            }
            try {
                $schema = BuilderPageAccess::publicSchema($page['current_content_json'] ?? null);
            } catch (RuntimeException | \TypeError) {
                return false;
            }
            $blocks = BuilderBlockStack::stored($schema);
            if (!$blocks) {
                return false;
            }

            // A shared block alone doesn't identify a Courtyard composition.
            $starter = BuilderPageDesigns::page('courtyard')['content'];
            $examples = array_column($starter['sections'], null, 'type');
            $layouts = [];
            $unchanged = false;
            foreach ($blocks as $block) {
                $type = $block['type'] ?? null;
                if (!is_string($type) || !isset($examples[$type])) {
                    continue;
                }
                $example = $examples[$type];
                if (($block['style']['layout'] ?? null) !== $example['style']['layout']) {
                    continue;
                }
                $layouts[$type] = true;
                $unchanged = $unchanged || self::hasExample($block, $example);
            }
            return count($layouts) >= 2 && $unchanged;
        }
        return false;
    }

    /**
     * Match only specific claims in their typed slots. Ignore generic values
     * like a bedroom count. Reordering the price or a tour keeps the hint.
     *
     * @param array<mixed> $block
     * @param array<mixed> $example
     */
    private static function hasExample(array $block, array $example): bool
    {
        return match ($example['type']) {
            'hero' => ($block['subheading'] ?? null) === $example['subheading'],
            'facts' => self::overlap(array_column((array) ($block['facts'] ?? []), 'value'),
                array_column(array_slice($example['facts'], 0, 2), 'value')),
            'features' => ($block['heading'] ?? null) === $example['heading']
                || self::overlap((array) ($block['items'] ?? []), $example['items']),
            'form' => ($block['enabled'] ?? true) && (
                ($block['intro'] ?? null) === $example['intro']
                || ($block['success_message'] ?? null) === $example['success_message']
                || in_array($example['choice']['options'][0], (array) ($block['choice']['options'] ?? []), true)
            ),
            default => false,
        };
    }

    /**
     * @param array<mixed> $actual
     * @param array<mixed> $examples
     */
    private static function overlap(array $actual, array $examples): bool
    {
        foreach ($examples as $example) {
            if (in_array($example, $actual, true)) {
                return true;
            }
        }
        return false;
    }
}
