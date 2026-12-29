<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use stdClass;

/**
 * Page accents and individual block settings stay in their revisions. Only the
 * switches below belong to site_styles. The accent and font pair are the same
 * fields that Website settings edits.
 *
 * @phpstan-import-type Icon from BuilderSiteIcon
 * @phpstan-import-type Colors from BuilderPalette
 * @phpstan-type Options array{palette:string|Colors,buttons:string,width:string,source:string,icon?:Icon}
 * @phpstan-type Design array{palette:string|Colors,buttons:string,width:string,source:string,font:string,color:string,icon?:Icon}
 */
final class BuilderSiteStyles
{
    private const DEFAULTS = ['palette' => 'original', 'buttons' => 'original', 'width' => 'standard', 'source' => 'page'];
    private const RADII = ['original' => '', 'square' => '0', 'soft' => '10px', 'pill' => '999px'];
    private const WIDTHS = ['narrow' => '920px', 'standard' => '', 'wide' => '1280px'];

    /** Paper, tint, ink and secondary text. Dark blocks use paper on ink. */
    public const PALETTES = [
        'original' => ['#ffffff', '#edf5fa', '#152a36', '#40596b'],
        'linen'    => ['#fffcf7', '#f4eadb', '#34271e', '#685743'],
        'grove'    => ['#fcfdf7', '#e4efdf', '#183b31', '#476353'],
        'coast'    => ['#fbfdff', '#e0f0fb', '#112e54', '#405a71'],
        'clay'     => ['#fffaf7', '#fce5dc', '#482328', '#704747'],
        'iris'     => ['#fdfbff', '#eee8ff', '#302249', '#615078'],
        'slate'    => ['#ffffff', '#e9ebee', '#20232a', '#51575e'],
    ];

    /** @param Design $design */
    private function __construct(private readonly array $design) {}

    /** @return Options|null */
    public static function stored(mixed $value): ?array
    {
        if (!is_array($value) || count($value) !== count(self::DEFAULTS) + (int) array_key_exists('icon', $value)
            || !is_string($value['buttons'] ?? null) || !isset(self::RADII[$value['buttons']])
            || !is_string($value['width'] ?? null) || !isset(self::WIDTHS[$value['width']])
            || !is_string($value['source'] ?? null) || !in_array($value['source'], ['page', 'site'], true)) {
            return null;
        }
        $palette = $value['palette'] ?? null;
        if (!is_string($palette) || !isset(self::PALETTES[$palette])) {
            $palette = BuilderPalette::custom($palette);
            if ($palette === null) {
                return null;
            }
        }
        $options = ['palette' => $palette, 'buttons' => $value['buttons'],
            'width' => $value['width'], 'source' => $value['source']];
        if (array_key_exists('icon', $value)) {
            $icon = BuilderSiteIcon::stored($value['icon']);
            if ($icon === null) {
                return null;
            }
            $options['icon'] = $icon;
        }
        return $options;
    }

    /** @param array<mixed> $theme
     *  @return Design
     */
    public static function forEditor(array $theme): array
    {
        return (self::stored($theme['site_styles'] ?? null) ?? self::DEFAULTS) + [
            'font' => BuilderTypography::normalize($theme['font_pair'] ?? null),
            'color' => BuilderSiteSettings::fullAccent($theme['accent'] ?? null),
        ];
    }

    public static function fromRequest(mixed $json): self
    {
        // Only a square of pixels needs more space. JSON can escape every slash.
        if (!is_string($json) || strlen($json) > 1024 + 2 * BuilderSiteIcon::ENCODED_SIZE) {
            throw new InvalidArgumentException('Check your site styles and icon.');
        }
        /** @var mixed $input */
        $input = json_decode($json, true, 4);
        if (is_array($input) && is_string($input['font'] ?? null) && BuilderTypography::valid($input['font'])
            && is_string($input['color'] ?? null) && preg_match('/\A#[a-f0-9]{6}\z/i', $input['color'])) {
            $options = self::stored(array_diff_key($input, ['font' => true, 'color' => true]));
            if ($options !== null && (strlen($json) <= 1024 || ($options['icon']['type'] ?? null) === 'picture')) {
                return new self($options + ['font' => $input['font'], 'color' => strtolower($input['color'])]);
            }
        }
        throw new InvalidArgumentException('Choose an available palette, font, color, button shape, width and site icon.');
    }

    public function apply(stdClass $theme): void
    {
        $options = array_intersect_key($this->design, self::DEFAULTS + ['icon' => true]);
        if ($options === self::DEFAULTS) {
            unset($theme->site_styles);
        } else {
            $theme->site_styles = $options;
        }
        $theme->font_pair = $this->design['font'];
        $theme->accent = $this->design['color'];
    }

    /** @param array<mixed> $theme */
    public static function css(array $theme): string
    {
        $styles = self::stored($theme['site_styles'] ?? null);
        if ($styles === null) {
            return '';
        }
        $css = '';
        if ($styles['palette'] !== 'original') {
            $palette = $styles['palette'];
            if (is_string($palette)) {
                [$paper, $tint, $ink, $muted] = self::PALETTES[$palette];
            } else {
                ['paper' => $paper, 'tint' => $tint, 'ink' => $ink, 'muted' => $muted] = $palette;
            }
            $css .= <<<CSS

        :root { --bg: {$paper}; --ink: {$ink}; --muted: {$muted}; }
        [data-builder-block][data-tone="light"] { background-color: {$paper}; }
        [data-builder-block][data-tone="tint"] { background-color: {$tint}; }
        [data-builder-block]:is([data-tone="light"],[data-tone="tint"]) { color: {$ink}; --builder-ink: {$ink}; --muted: {$muted}; }
        [data-builder-block][data-tone="dark"] { background-color: {$ink}; color: {$paper}; --builder-ink: {$paper}; --muted: {$tint}; }
CSS;
        }
        // These two explicit choices take precedence over layout-specific
        // defaults, including authored heroes and custom contact forms.
        $radius = self::RADII[$styles['buttons']];
        if ($radius !== '') {
            $css .= "\n        main section :is(a.button,a.builder-price-action,.contact-form button) { border-radius: {$radius} !important; }";
        }
        $width = self::WIDTHS[$styles['width']];
        if ($width !== '') {
            // The panoramic hero deliberately extends the photo beyond the copy.
            $css .= <<<CSS

        main section:not([data-layout="hero-product-stage"]) > .shell,
        main [data-layout="hero-product-stage"] > .shell > .builder-block-copy { max-width: {$width} !important; }
CSS;
        }
        return $css;
    }
}
