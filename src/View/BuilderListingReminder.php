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
    /**
     * @param array<mixed> $website
     * @return array{heading:string,details:string}|null
     */
    public static function forPage(array $website, int $pageId, int $revision): ?array
    {
        if ($revision < 1 || !is_array($website['pages'] ?? null)) {
            return null;
        }
        foreach ($website['pages'] as $page) {
            if (!is_array($page) || (int) ($page['id'] ?? 0) !== $pageId) {
                continue;
            }
            if ((int) ($page['current_revision_id'] ?? 0) !== $revision) {
                return null;
            }
            try {
                $schema = BuilderPageAccess::publicSchema($page['current_content_json'] ?? null);
            } catch (RuntimeException | \TypeError) {
                return null;
            }
            $blocks = BuilderBlockStack::stored($schema);
            if ($blocks === null || $blocks === []) {
                return null;
            }

            return self::reminder($blocks);
        }
        return null;
    }

    /**
     * Match typed fields against this design's own examples. One reused
     * layout on a custom page does not identify a starter. Never guess from
     * the page name, a generic heading, or a number in free text.
     *
     * @param list<array<string,mixed>> $blocks
     * @return array{heading:string,details:string}|null
     */
    private static function reminder(array $blocks): ?array
    {
        $examples = BuilderPageDesigns::choices();
        $fields = [];
        foreach (array_keys(BuilderPageDesigns::directory()) as $key) {
            $layouts = [];
            $checks = [];
            foreach ($blocks as $block) {
                if (!is_string($block['type'] ?? null)) {
                    continue;
                }
                $type = $block['type'];
                $example = $examples[$key . '.' . $type] ?? null;
                if ($example === null || ($block['style']['layout'] ?? null) !== $example['style']['layout']) {
                    continue;
                }
                $layouts[$type] = true;
                $field = self::exampleField($key, $block, $example);
                if ($field !== null) {
                    $checks[$field] = true;
                }
            }
            if (count($layouts) < 2) {
                continue;
            }
            if (isset($checks['listing'])) {
                return [
                    'heading' => 'Check the listing examples.',
                    'details' => 'Some Courtyard text is unchanged. Verify the location, price, property facts, viewing hours and form confirmation.',
                ];
            }
            $fields += $checks;
        }
        if ($fields === []) { return null; }
        $names = array_keys($fields);
        $last = array_pop($names);
        $items = $names === [] ? $last : implode(', ', $names) . ' and ' . $last;
        return ['heading' => 'Check the starter examples.', 'details' => 'Review the example ' . $items . ' before publishing.'];
    }

    /**
     * @param array<string,mixed> $block
     * @param array<mixed> $example
     */
    private static function exampleField(string $key, array $block, array $example): ?string
    {
        if ($key === 'courtyard') {
            return self::hasExample($block, $example) ? 'listing' : null;
        }

        return match ($example['type']) {
            'pricing' => self::overlap(
                array_column((array) ($block['plans'] ?? []), 'price'),
                array_column((array) ($example['plans'] ?? []), 'price')
            ) ? 'prices' : null,
            'facts' => self::overlap(
                array_column((array) ($block['facts'] ?? []), 'value'),
                array_column((array) ($example['facts'] ?? []), 'value')
            ) ? 'key facts' : null,
            'form' => ($block['enabled'] ?? true) && !empty($example['success_message'])
                && ($block['success_message'] ?? null) === $example['success_message']
                ? 'form confirmation' : null,
            default => null,
        };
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
            'facts' => is_array($example['facts'] ?? null) && self::overlap(
                array_column((array) ($block['facts'] ?? []), 'value'),
                array_column(array_slice($example['facts'], 0, 2), 'value')
            ),
            'features' => ($block['heading'] ?? null) === $example['heading']
                || self::overlap((array) ($block['items'] ?? []), (array) ($example['items'] ?? [])),
            'form' => ($block['enabled'] ?? true) && (
                ($block['intro'] ?? null) === $example['intro']
                || ($block['success_message'] ?? null) === $example['success_message']
                || (is_array($example['choice'] ?? null) && is_array($example['choice']['options'] ?? null)
                    && isset($example['choice']['options'][0])
                    && in_array($example['choice']['options'][0], (array) ($block['choice']['options'] ?? []), true))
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
        return array_filter($examples, static fn (mixed $value): bool =>
            is_string($value) && in_array($value, $actual, true)
        ) !== [];
    }
}
