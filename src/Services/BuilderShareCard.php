<?php

declare(strict_types=1);

namespace App\Services;

/** An explicit page preference. The image must still be visible in the checked output. */
final class BuilderShareCard
{
    public static function setting(mixed $schema): string
    {
        if (is_string($schema)) {
            /** @var mixed $schema */
            $schema = json_decode($schema, true);
        }
        if (!is_array($schema) || array_key_exists('page_access', $schema)) {
            return '';
        }
        return is_string($schema['share_card'] ?? null) ? $schema['share_card'] : '';
    }

    public static function localPhoto(string $value, int $service): bool
    {
        return BuilderLibraryMedia::known($value)
            || preg_match('~\A/uploads/service-' . $service . '/[a-zA-Z0-9_-]+\.(?:png|jpe?g|gif|webp)\z~D', $value) === 1;
    }

    /**
     * Page submissions have already gone through the block parser and its ownership checks.
     * An older client omitting this field preserves the preference. Never transfer it to a
     * members-only revision or silently pick a replacement after a photo is removed.
     *
     * @param array<mixed> $schema
     * @param array<mixed> $input
     * @return array<mixed>
     */
    public static function apply(array $schema, array $input, int $service, mixed $previous = null): array
    {
        unset($schema['share_card']);
        if (array_key_exists('page_access', $schema)) {
            return $schema;
        }
        $choice = array_key_exists('share_card', $input) ? $input['share_card'] : self::setting($previous);
        if ($choice === '') {
            return $schema;
        }
        if (!is_string($choice) || ($choice !== 'text' && !self::localPhoto($choice, $service))) {
            throw new BuilderPageValidationException(['share_card' => 'Choose a photo on this page or use a text link preview.']);
        }
        $schema['share_card'] = $choice === 'text' || self::includesPhoto($schema, $choice) ? $choice : 'text';
        return $schema;
    }

    /** @param array<mixed> $schema */
    private static function includesPhoto(array $schema, string $choice): bool
    {
        foreach (BuilderBlockStack::stored($schema) ?? [] as $block) {
            if (!empty($block['draft_only'])) {
                continue;
            }
            if (($block['image_url'] ?? null) === $choice) {
                return true;
            }
            $type = is_string($block['type'] ?? null) ? $block['type'] : '';
            /** @var mixed $items */
            $items = $type === 'testimonials' ? ($block['quotes'] ?? []) : ($block['items'] ?? []);
            if (is_array($items) && in_array($choice, $type === 'gallery' ? $items : array_column($items, 'image_url'), true)) {
                return true;
            }
        }
        return false;
    }
}
