<?php

declare(strict_types=1);

namespace App\Services;

class BuilderSiteSettings
{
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
            'social_links' => [],
        ];
    }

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
            if ($key === 'social_links') {
                $normalized[$key] = $this->normalizeSocialLinks($settings[$key] ?? $default);
                continue;
            }

            $value = $settings[$key] ?? $default;
            $value = is_string($value) ? trim($value) : $default;

            if ($value === '' && in_array($key, ['accent', 'footer_text'], true)) {
                $value = $default;
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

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
            'social_links' => array_key_exists('social_links', $input)
                ? $this->parseSocialLinks((string) $input['social_links'])
                : $current['social_links'],
        ];
    }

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

    public function socialLinksToText(array $settings): string
    {
        $settings = $this->hydrate($settings);

        return implode(PHP_EOL, array_map(
            static fn (array $link): string => $link['label'] . ' | ' . $link['url'],
            $settings['social_links']
        ));
    }

    private function normalizeSocialLinks(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $normalized = [];

        foreach ($value as $link) {
            if (!is_array($link)) {
                continue;
            }

            $label = trim((string) ($link['label'] ?? ''));
            $url = $this->normalizeSocialUrl((string) ($link['url'] ?? ''));

            if ($label === '' || $url === '') {
                continue;
            }

            $normalized[] = [
                'label' => $label,
                'url' => $url,
            ];
        }

        return $normalized;
    }

    private function parseSocialLinks(string $value): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $value) ?: [];
        $links = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            [$label, $url] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');

            if ($url === '') {
                $url = $label;
                $label = $this->labelFromUrl($url);
            }

            $url = $this->normalizeSocialUrl($url);

            if ($label === '' || $url === '') {
                continue;
            }

            $links[] = [
                'label' => $label,
                'url' => $url,
            ];
        }

        return $links;
    }

    private function normalizeSocialUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            return '';
        }

        if (!preg_match('#^[a-z][a-z0-9+\-.]*://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $url : '';
    }

    private function labelFromUrl(string $url): string
    {
        $normalized = $this->normalizeSocialUrl($url);

        if ($normalized === '') {
            return '';
        }

        $host = strtolower((string) parse_url($normalized, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        return match ($host) {
            'facebook.com' => 'Facebook',
            'instagram.com' => 'Instagram',
            'linkedin.com' => 'LinkedIn',
            'youtube.com', 'youtu.be' => 'YouTube',
            'x.com', 'twitter.com' => 'X',
            'tiktok.com' => 'TikTok',
            default => ucfirst(($host !== '' ? explode('.', $host)[0] : $host) ?: $host),
        };
    }
}
