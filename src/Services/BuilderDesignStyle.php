<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Presets are shortcuts to ordinary page and section settings. Only catalog
 * keys travel with a starter. We never accept CSS, colors or block JSON here.
 *
 * @phpstan-import-type StarterSection from BuilderPageDesigns
 */
final class BuilderDesignStyle
{
    public const ACCENTS = [
        'base' => '', 'ruby' => '#b31934', 'clay' => '#a8401a', 'ochre' => '#8c580e',
        'pine' => '#10644c', 'ocean' => '#005d84', 'cobalt' => '#234fbb',
        'plum' => '#693596', 'slate' => '#29394a',
    ];
    public const SURFACES = [
        'base' => 'Design default', 'light' => 'All light', 'bands' => 'Alternating tint',
        'frame' => 'Dark start and end', 'night' => 'All dark',
    ];
    public const HEADINGS = [
        'base' => 'Design default', 'feature' => 'Display opening', 'editorial' => 'Display and heading',
        'quiet' => 'Heading throughout',
    ];
    public const SPACING = [
        'base' => 'Design default', 'compact' => 'Compact', 'roomy' => 'Roomy',
    ];
    public const PRESETS = [
        'Journal' => 'clay.light.editorial.roomy',
        'Midnight' => 'ocean.night.feature.base',
        'Studio' => 'cobalt.bands.base.compact',
        'Botanical' => 'pine.bands.editorial.roomy',
        'Gallery' => 'ruby.frame.base.roomy',
        'Letterpress' => 'plum.light.quiet.compact',
    ];

    /** @return list<list<string>> */
    public static function options(): array
    {
        return [
            array_keys(self::ACCENTS), array_keys(self::SURFACES),
            array_keys(self::HEADINGS), array_keys(self::SPACING),
        ];
    }

    public static function valid(string $style): bool
    {
        if (strlen($style) > 60 || $style === 'base.base.base.base') {
            return false;
        }
        $keys = explode('.', $style);
        $options = self::options();
        if (count($keys) !== count($options)) {
            return false;
        }
        foreach ($options as $index => $allowed) {
            if (!in_array($keys[$index], $allowed, true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Recompute tones from the final section order, including mixed layouts.
     *
     * @param list<StarterSection> $sections
     * @return array{accent:string,sections:list<StarterSection>}
     */
    public static function apply(string $style, string $accent, array $sections): array
    {
        if (!self::valid($style)) {
            throw new RuntimeException('That design style is unavailable.');
        }

        [$color, $surface, $headings, $spacing] = explode('.', $style);
        foreach ($sections as $index => $section) {
            $opening = $section['type'] === 'hero';
            $edge = $opening || $section['type'] === 'form';
            if ($surface !== 'base') {
                $section['style']['tone'] = match ($surface) {
                    'light' => 'light',
                    'night' => 'dark',
                    'frame' => $edge ? 'dark' : ($index % 2 === 0 ? 'tint' : 'light'),
                    default => $index % 2 === 0 ? 'light' : 'tint',
                };
            }
            if ($spacing !== 'base') {
                $section['style']['spacing'] = $spacing;
            }
            $role = match ($headings) {
                'feature' => $opening ? 'display' : null,
                'editorial' => $opening ? 'display' : 'heading',
                'quiet' => 'heading',
                default => null,
            };
            if ($role !== null) {
                $section['text_styles']['heading'] = $role;
            }
            $sections[$index] = $section;
        }

        return ['accent' => $color === 'base' ? $accent : self::ACCENTS[$color], 'sections' => $sections];
    }
}
