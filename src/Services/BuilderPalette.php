<?php

declare(strict_types=1);

namespace App\Services;

/**
 * A light surface can carry either text color. Dark sections invert the
 * primary pair and use the tint for secondary copy. Check without rounding.
 *
 * @phpstan-type Colors array{paper:string,tint:string,ink:string,muted:string}
 */
final class BuilderPalette
{
    /** @return Colors|null */
    public static function custom(mixed $value): ?array
    {
        if (!is_array($value) || count($value) !== 4) {
            return null;
        }
        $paper = self::color($value['paper'] ?? null);
        $tint = self::color($value['tint'] ?? null);
        $ink = self::color($value['ink'] ?? null);
        $muted = self::color($value['muted'] ?? null);
        if ($paper === null || $tint === null || $ink === null || $muted === null) {
            return null;
        }
        $light = min(self::luminance($paper), self::luminance($tint));
        $dark = max(self::luminance($ink), self::luminance($muted));
        if (($light + 0.05) / ($dark + 0.05) < 4.5) {
            return null;
        }

        return compact('paper', 'tint', 'ink', 'muted');
    }

    private static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $value) === 1 ? strtolower($value) : null;
    }

    /** The legacy page accent may also be a validated three-digit hex color. */
    public static function luminance(string $hex): float
    {
        $width = strlen($hex) === 4 ? 1 : 2;
        $channel = static function (int $offset) use ($hex, $width): float {
            $digits = substr($hex, 1 + $width * $offset, $width);
            $value = (float) hexdec($width === 1 ? $digits . $digits : $digits) / 255.0;
            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return (0.2126 * $channel(0)) + (0.7152 * $channel(1)) + (0.0722 * $channel(2));
    }
}
