<?php
declare(strict_types=1);

namespace App\Services;

/** Reusable font-and-size styles. Fields may choose a style without changing their HTML semantics. */
final class BuilderTextTypography
{
    public const ROLES = ['display'=>'Display', 'heading'=>'Heading', 'subheading'=>'Subheading', 'body'=>'Body', 'small'=>'Small'];
    public const FAMILY_CHOICES = [''=>'Style default', 'system-sans'=>'System sans serif', 'georgia'=>'Georgia', 'system-mono'=>'System monospace'];
    public const SIZE_CHOICES = [''=>'Standard', 'compact'=>'Compact', 'generous'=>'Generous'];
    private const FAMILIES = [
        'system-sans' => 'system-ui, sans-serif',
        'georgia' => 'Georgia, "Times New Roman", serif',
        'system-mono' => 'ui-monospace, "Courier New", monospace',
    ];
    private const SIZES = [
        'display' => ['clamp(1.75rem, 4.5vw, 3.25rem)', 'clamp(2rem, 5vw, 4rem)', 'clamp(2.25rem, 6vw, 4.5rem)'],
        'heading' => ['clamp(1.3rem, 3vw, 1.75rem)', 'clamp(1.5rem, 4vw, 2.25rem)', 'clamp(1.75rem, 5vw, 2.75rem)'],
        'subheading' => ['1.05rem', '1.25rem', '1.5rem'],
        'body' => ['0.95rem', '1.05rem', '1.2rem'],
        'small' => ['0.875rem', '0.925rem', '1rem'],
    ];

    /**
     * @param array<string,string> $installed
     * @return array<string, array<string,string>>
     */
    public static function settingChoices(array $installed = []): array
    {
        $fields = [];
        foreach (self::ROLES as $key => $label) {
            $fields['text_' . $key . '_family'] = self::FAMILY_CHOICES + $installed;
            $fields['text_' . $key . '_size'] = self::SIZE_CHOICES;
        }
        return $fields;
    }

    public static function googleId(mixed $value): ?string
    {
        if (!is_string($value) || !str_starts_with($value, 'google-') || strlen($value) > 107) return null;
        $id = substr($value, 7);
        return BuilderGoogleFontCatalog::find($id) === null ? null : $id;
    }

    /** @return array<string,string> */
    public static function normalize(string $type, mixed $raw): array
    {
        if (!is_array($raw) && !$raw instanceof \stdClass) return [];
        $raw = (array) $raw;
        $fields = match ($type) {
            'hero' => ['heading', 'subheading', 'body'],
            'content', 'cta', 'pricing' => ['heading', 'body'],
            'form' => ['heading', 'intro'],
            'pricing-plan' => ['heading', 'price', 'unit', 'body', 'features', 'badge', 'button'],
            default => ['heading'],
        };
        $styles = [];
        foreach ($fields as $field) {
            $id = $raw[$field] ?? null;
            if (is_string($id) && isset(self::ROLES[$id])) $styles[$field] = $id;
        }
        return $styles;
    }

    /** @param array<mixed> $section */
    public static function attribute(array $section, string $field, bool $enabled = true): string
    {
        if (!$enabled) return '';
        $styles = self::normalize((string) ($section['type'] ?? ''), $section['text_styles'] ?? null);
        $id = $styles[$field] ?? null;
        if ($id === null) return '';
        return ' data-text-style="' . $id . '" style="' . htmlspecialchars(self::roleStyle($id), ENT_QUOTES, 'UTF-8') . '"';
    }

    /** Canonical responsive rules for published text and the inspector specimens. */
    public static function roleStyle(string $id): string
    {
        if (!isset(self::ROLES[$id])) return '';
        $family = self::FAMILIES[in_array($id, ['display', 'heading'], true) ? 'georgia' : 'system-sans'];
        return 'font-family: var(--sc-text-' . $id . '-family, ' . $family . '); font-size: var(--sc-text-' . $id . '-size, ' . self::SIZES[$id][1] . ')';
    }

    /** @param array<mixed> $theme */
    public static function siteCss(array $theme): string
    {
        $css = '';
        foreach (self::SIZES as $role => $sizes) {
            $family = $theme['text_' . $role . '_family'] ?? '';
            $size = $theme['text_' . $role . '_size'] ?? '';
            if (is_string($family) && isset(self::FAMILIES[$family])) {
                $css .= '--sc-text-' . $role . '-family:' . self::FAMILIES[$family] . ';';
            }
            if ($size === 'compact' || $size === 'generous') {
                $css .= '--sc-text-' . $role . '-size:' . $sizes[$size === 'compact' ? 0 : 2] . ';';
            }
        }
        return $css === '' ? '' : ':root{' . $css . '}';
    }
}
