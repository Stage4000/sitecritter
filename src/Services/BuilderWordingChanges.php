<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Compare the editor's searchable wording, without returning either raw draft.
 * Section positions are navigation targets within a revision, not stable IDs.
 *
 * @phpstan-type Field array{label:string,text:string}
 * @phpstan-type Block array{kind:string,fields:array<string,Field>}
 * @phpstan-type Change array{kind:string,heading:string,published:?int,saved:?int,
 *     fields:list<array{path:string,label:string,published:?string,saved:?string}>}
 */
final class BuilderWordingChanges
{
    // A pricing section can hold two introductory fields and six packages
    // with six labels and twelve features each. Bound malformed older data too.
    private const MAX_FIELDS = BuilderBlockStack::MAX_BLOCKS * (2 + 6 * (6 + 12));

    /**
     * @return list<Change>
     * @throws BuilderPageValidationException
     */
    public static function compare(string $published, string $saved): array
    {
        $before = self::blocks($published);
        $after = self::blocks($saved);

        // Consume exact matches once, even if another block was inserted or
        // moved. An unchanged duplicate must not mask an edit to its sibling.
        foreach ($after as $position => $block) {
            if (($before[$position] ?? null) === $block) {
                unset($before[$position], $after[$position]);
            }
        }
        foreach ($after as $position => $block) {
            $original = array_search($block, $before, true);
            if ($original !== false) {
                unset($before[$original], $after[$position]);
            }
        }

        // Prefer a matching heading over a coincidental position. Leave
        // unrelated kinds separate and show both positions when they differ.
        $previous = $before;
        $pairs = [];
        foreach ($after as $position => $block) {
            $heading = $block['fields']['heading']['text'] ?? null;
            if ($heading === null) {
                continue;
            }
            foreach ($before as $original => $old) {
                if ($old['kind'] === $block['kind'] && ($old['fields']['heading']['text'] ?? null) === $heading) {
                    $pairs[$position] = $original;
                    unset($before[$original]);
                    break;
                }
            }
        }

        $changes = [];
        foreach ($after as $position => $block) {
            $original = $pairs[$position] ?? null;
            if ($original === null && ($before[$position]['kind'] ?? null) === $block['kind']) {
                $original = $position;
                unset($before[$position]);
            }
            $changes[] = self::change($original, $original === null ? [] : $previous[$original]['fields'], $position, $block);
        }
        foreach ($before as $original => $old) {
            $changes[] = self::change($original, $old['fields'], null, ['kind' => $old['kind'], 'fields' => []]);
        }
        return $changes;
    }

    /** @return array<int,Block> */
    private static function blocks(string $json): array
    {
        $blocks = [];
        $count = 0;
        foreach (BuilderBlockText::fields($json) as $field) {
            if (++$count > self::MAX_FIELDS) {
                throw new BuilderPageValidationException(['revision' => 'Too many fields to compare.']);
            }
            $position = $field['block'];
            $blocks[$position] ??= ['kind' => $field['kind'], 'fields' => []];
            $blocks[$position]['fields'][$field['path']] = ['label' => $field['label'], 'text' => $field['text']];
        }
        ksort($blocks);
        return $blocks;
    }

    /**
     * @param array<string,Field> $before
     * @param Block $block
     * @return Change
     */
    private static function change(?int $original, array $before, ?int $position, array $block): array
    {
        $after = $block['fields'];
        $fields = [];
        foreach ($after + $before as $path => $field) {
            $old = $before[$path]['text'] ?? null;
            $new = $after[$path]['text'] ?? null;
            if ($old !== $new) {
                $fields[] = ['path' => $path, 'label' => $field['label'], 'published' => $old, 'saved' => $new];
            }
        }
        return [
            'kind' => $block['kind'],
            'heading' => $after['heading']['text'] ?? $before['heading']['text'] ?? '',
            'published' => $original, 'saved' => $position, 'fields' => $fields,
        ];
    }
}
