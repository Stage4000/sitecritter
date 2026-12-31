<?php

declare(strict_types=1);

namespace App\View;

use App\Support\HtmlText;

/**
 * Keep complete, selectable copy. Mark the changed span between matching words.
 * @psalm-api Called from the saved page comparison template.
 */
final class BuilderWordingHighlight
{
    public static function render(string $value, ?string $other): string
    {
        $parts = self::parts($value, $other);
        if ($parts === null) {
            return HtmlText::escape($value);
        }
        return HtmlText::escape($parts[0]) . '<mark>' . HtmlText::escape($parts[1]) . '</mark>' . HtmlText::escape($parts[2]);
    }

    /** The existing editor bookmark accepts at most 240 UTF-16 code units and never carries the text. */
    public static function selection(?string $saved, ?string $published): ?string
    {
        if ($saved === null) {
            return null;
        }
        $parts = self::parts($saved, $published);
        $prefix = $parts[0] ?? '';
        $selection = $parts[1] ?? $saved;
        if (strlen($selection) > 960 || trim($selection) === '') {
            return null;
        }
        $start = self::units($prefix);
        $length = self::units($selection);
        if ($start === null || $length === null || $length === 0 || $length > 240) {
            return null;
        }
        return $start . '-' . ($start + $length);
    }

    private static function units(string $text): ?int
    {
        // DOM offsets count a supplementary character as a surrogate pair.
        $pairs = preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $text);
        return $pairs === false ? null : mb_strlen($text, 'UTF-8') + $pairs;
    }

    /** @return array{string,string,string}|null */
    private static function parts(string $value, ?string $other): ?array
    {
        if ($other === null || $other === $value || max(strlen($value), strlen($other)) > 8192) {
            return null;
        }
        $parts = preg_split('/(\s+)/u', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        $peer = preg_split('/(\s+)/u', $other, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false || $peer === false) {
            return null;
        }

        $start = 0;
        $end = count($parts);
        $last = count($peer);
        while ($start < $end && $start < $last && $parts[$start] === $peer[$start]) {
            ++$start;
        }
        while ($end > $start && $last > $start && $parts[$end - 1] === $peer[$last - 1]) {
            --$end;
            --$last;
        }
        if ($start === $end) {
            return null;
        }
        return [
            implode('', array_slice($parts, 0, $start)),
            implode('', array_slice($parts, $start, $end - $start)),
            implode('', array_slice($parts, $end)),
        ];
    }
}
