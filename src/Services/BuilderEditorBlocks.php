<?php

declare(strict_types=1);

namespace App\Services;

/** Shared by the page form and the single-page preview of a classic template. */
final class BuilderEditorBlocks
{
    /**
     * @param array<mixed> $editor
     * @param list<string> $order
     * @return list<array<mixed>>
     */
    public static function fromFields(array $editor, array $order): array
    {
        $blocks = [
            'hero' => [
                'type' => 'hero', 'heading' => $editor['hero_heading'] ?? '',
                'subheading' => $editor['hero_subheading'] ?? '', 'body' => $editor['hero_body'] ?? '',
                'image_url' => $editor['hero_image_url'] ?? '',
                'button' => ['label' => $editor['button_label'] ?? '', 'url' => $editor['button_url'] ?? ''],
            ],
            'content' => [
                'type' => 'content', 'heading' => $editor['content_heading'] ?? '', 'body' => $editor['content_body'] ?? '',
            ],
            'features' => [
                'type' => 'features', 'heading' => $editor['features_heading'] ?? '',
                'items' => preg_split('/\R/', (string) ($editor['features_items'] ?? '')) ?: [],
            ],
            'gallery' => [
                'type' => 'gallery', 'heading' => $editor['gallery_heading'] ?? '',
                'items' => preg_split('/\R/', (string) ($editor['gallery_images'] ?? '')) ?: [],
            ],
            'form' => [
                'type' => 'form', 'enabled' => !empty($editor['form_enabled']),
                'heading' => $editor['form_heading'] ?? '', 'intro' => $editor['form_intro'] ?? '',
                'submit_label' => $editor['form_submit_label'] ?? 'Send message',
                'success_message' => $editor['form_success_message'] ?? 'Thanks. Your submission was received.',
                'layout' => $editor['form_layout'] ?? 'split', 'collect_phone' => ($editor['form_phone'] ?? '') !== 'hidden',
            ],
        ];
        return array_map(static fn (string $type): array => $blocks[$type], $order);
    }
}
