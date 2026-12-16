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
            . 'body[data-builder-typography] .hero h1 { font-family: ' . $head . '; }'
            . self::narrowReadingStyles();
    }

    /** Give wide local fonts room at large text sizes without shrinking the text. */
    private static function narrowReadingStyles(): string
    {
        return <<<'CSS'

        body[data-builder-typography] main { container: sc-reading / inline-size; }
        @container sc-reading (max-width: 13rem) {
            [data-layout^="section-"] > .shell { padding-inline: 6px !important; }
            [data-layout^="section-"] .builder-fact-list > li { padding-inline: 5px !important; }
            [data-layout^="section-"] :is(a.button,a.builder-price-action) { padding-inline: 8px !important; }
            .builder-process[data-layout^="section-"] .builder-entry { column-gap: 8px !important; }
            body[data-builder-typography="modern"] [data-layout^="section-"] h2:not([data-text-style]) {
                font-size: clamp(1rem,11cqi,1.5rem) !important;
            }
            body[data-builder-typography="modern"] [data-layout^="section-"] h3:not([data-text-style]) {
                font-size: clamp(1rem,10.5cqi,1.25rem) !important;
            }
        }
CSS;
    }
}
