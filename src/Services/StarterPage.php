<?php

declare(strict_types=1);

namespace App\Services;

/** Compile catalog copy through the same typed block parser as a customer save. */
final class StarterPage
{
    /**
     * @param list<array<string,mixed>> $sections
     * @return array<string,mixed>
     */
    public static function make(string $title, string $slug, string $accent, string $description, array $sections): array
    {
        $blocks = BuilderBlockStack::parse(json_encode($sections, JSON_THROW_ON_ERROR), [], '');
        return [
            'title' => $title, 'slug' => $slug, 'is_homepage' => $slug === '/',
            'seo_title' => $blocks[0]['heading'], 'seo_description' => $description,
            'content' => ['version' => BuilderBlockStack::VERSION, 'theme' => ['accent' => $accent], 'sections' => $blocks],
        ];
    }

    /** @return array<string,mixed> */
    public static function hero(
        string $layout,
        string $heading,
        string $subheading,
        string $body,
        string $label,
        string $url,
        bool $illustrated = false,
        string $tone = 'light',
        string $spacing = 'roomy',
    ): array {
        return [
            'type' => 'hero', 'style' => ['layout' => $layout, 'tone' => $tone, 'spacing' => $spacing, 'illustrated' => $illustrated],
            'heading' => $heading, 'subheading' => $subheading, 'body' => $body,
            'button' => ['label' => $label, 'url' => $url],
        ];
    }

    /** @return array{image_url:string,image_alt:string} */
    public static function artwork(string $path): array
    {
        return ['image_url' => $path, 'image_alt' => BuilderLibraryMedia::alternative($path)];
    }

    /** @return array<string,mixed> */
    public static function inquiry(string $heading, string $intro, string $label, string $receipt): array
    {
        return [
            'type' => 'form', 'enabled' => true, 'collect_phone' => false,
            'style' => ['layout' => 'inquiry-sheet', 'tone' => 'tint'],
            'heading' => $heading, 'intro' => $intro, 'submit_label' => $label, 'success_message' => $receipt,
        ];
    }
}
