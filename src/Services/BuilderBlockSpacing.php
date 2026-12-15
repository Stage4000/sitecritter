<?php
declare(strict_types=1);

namespace App\Services;

/** A step represents the padding in pixels on a 1200px canvas at the default
 * text size. Narrow screens scale down to half that size. The form, the live
 * canvas and the published page share the same set of allowed tokens. */
final class BuilderBlockSpacing
{
    /** @return array<string,int> */
    public static function scale(): array
    {
        $steps = [];
        foreach (range(0, 160, 8) as $size) {
            $steps['s' . $size] = $size;
        }
        return $steps;
    }

    /** @param array<mixed> $raw
     * @return array{space_top?:string,space_bottom?:string} */
    public static function options(array $raw): array
    {
        $scale = self::scale();
        $options = [];
        foreach (['space_top', 'space_bottom'] as $key) {
            $value = self::token($raw[$key] ?? null);
            if ($value !== null && isset($scale[$value])) {
                $options[$key] = $value;
            }
        }
        return $options;
    }

    private static function token(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** The editor previews any step while dragging. Static pages need only
     * the steps they use. CSS values never come from the submitted strings. */
    public static function css(string $html, bool $canvas): string
    {
        $css = '';
        foreach (self::scale() as $token => $size) {
            $padding = 'clamp(' . (string) ($size / 32) . 'rem,calc(' . (string) $size . ' * 100vw / 1200),' . (string) ($size / 16) . 'rem)';
            foreach (['top', 'bottom'] as $edge) {
                $attribute = 'data-space-' . $edge . '="' . $token . '"';
                if ($canvas || str_contains($html, $attribute)) {
                    $css .= "\nsection[data-builder-block][" . $attribute . ']{padding-' . $edge . ':' . $padding . '}';
                }
            }
        }
        return $css;
    }
}
