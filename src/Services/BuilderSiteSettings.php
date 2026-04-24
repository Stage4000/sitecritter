<?php

declare(strict_types=1);

namespace App\Services;

class BuilderSiteSettings
{
    /**
     * @return array<mixed>
     */
    public function defaults(): array
    {
        return [
            'accent' => '#0d6efd',
            'footer_text' => 'Published from the unified hosting platform.',
            'default_seo_title' => '',
            'default_seo_description' => '',
            'business_name' => '',
            'business_phone' => '',
            'business_email' => '',
            'business_address' => '',
        ];
    }

    /**
     * @param array<mixed> $source
     * @return array<mixed>
     */
    public function hydrate(string|array|null $source): array
    {
        $settings = [];

        if (is_string($source) && trim($source) !== '') {
            $decoded = json_decode($source, true);
            $settings = is_array($decoded) ? $decoded : [];
        } elseif (is_array($source)) {
            $settings = $source;
        }

        $normalized = [];

        foreach ($this->defaults() as $key => $default) {
            $value = $settings[$key] ?? $default;
            $value = is_string($value) ? trim($value) : $default;

            if ($value === '' && in_array($key, ['accent', 'footer_text'], true)) {
                $value = $default;
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

    /**
     * @param array<mixed> $existing
     * @param array<mixed> $input
     * @return array<mixed>
     */
    public function fromInput(array $input, array $existing = []): array
    {
        $current = $this->hydrate($existing);
        $websiteName = trim((string) ($input['website_name'] ?? ''));
        $businessName = trim((string) ($input['business_name'] ?? ''));

        return [
            'accent' => trim((string) ($input['accent_color'] ?? $current['accent'])) ?: $current['accent'],
            'footer_text' => trim((string) ($input['footer_text'] ?? $current['footer_text'])) ?: $current['footer_text'],
            'default_seo_title' => trim((string) ($input['default_seo_title'] ?? $current['default_seo_title'])),
            'default_seo_description' => trim((string) ($input['default_seo_description'] ?? $current['default_seo_description'])),
            'business_name' => $businessName !== '' ? $businessName : $websiteName,
            'business_phone' => trim((string) ($input['business_phone'] ?? $current['business_phone'])),
            'business_email' => trim((string) ($input['business_email'] ?? $current['business_email'])),
            'business_address' => trim((string) ($input['business_address'] ?? $current['business_address'])),
        ];
    }

    /**
     * @param array<mixed> $page
     * @param array<mixed> $settings
     * @return array<mixed>
     */
    public function pageMetadata(array $page, array $settings): array
    {
        $settings = $this->hydrate($settings);
        $pageTitle = trim((string) ($page['title'] ?? ''));
        $pageSeoTitle = trim((string) ($page['seo_title'] ?? ''));
        $defaultSeoTitle = trim((string) $settings['default_seo_title']);

        if ($pageSeoTitle !== '') {
            $title = $pageSeoTitle;
        } elseif ($defaultSeoTitle !== '' && $pageTitle !== '') {
            $title = $pageTitle . ' | ' . $defaultSeoTitle;
        } elseif ($defaultSeoTitle !== '') {
            $title = $defaultSeoTitle;
        } else {
            $title = $pageTitle;
        }

        $description = trim((string) ($page['seo_description'] ?? ''));

        if ($description === '') {
            $description = trim((string) $settings['default_seo_description']);
        }

        return [
            'title' => $title,
            'description' => $description,
        ];
    }
}
