<?php
declare(strict_types=1);

namespace App\Services;

/** Fixed, local font stacks for Builder pages. No user CSS or remote font requests. */
final class BuilderTypography
{
    /** @return array<string,string> */
    public static function choices(): array
    {
        return [
            'original' => 'Template default',
            'modern' => 'Modern — system sans',
            'editorial' => 'Editorial — serif headings, sans body',
            'humanist' => 'Humanist — friendly sans',
        ];
    }

    public static function valid(mixed $value): bool
    {
        return is_string($value) && array_key_exists($value, self::choices());
    }

    public static function normalize(mixed $value): string
    {
        return self::valid($value) ? $value : 'original';
    }

    public static function styles(mixed $value): string
    {
        $pair = self::normalize($value);
        if ($pair === 'original') return '';
        $sans = 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
        $body = $pair === 'humanist' ? '"Trebuchet MS", Verdana, Arial, sans-serif' : $sans;
        $head = $pair === 'editorial' ? 'Georgia, "Times New Roman", serif' : $body;
        return 'body[data-builder-typography] { font-family: ' . $body . '; overflow-wrap: anywhere; }'
            . 'body[data-builder-typography] :is(input, button, textarea, select) { font-family: inherit; }'
            . 'body[data-builder-typography] :is(h1,h2,h3,h4,h5,h6,.brand), '
            . 'body[data-builder-typography] .hero h1 { font-family: ' . $head . '; }';
    }
}
