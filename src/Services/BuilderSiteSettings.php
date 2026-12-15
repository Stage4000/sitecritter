<?php

declare(strict_types=1);

namespace App\Services;

class BuilderSiteSettings
{
    /** @return array<string,string> Canonical language tags supported for authored Builder documents. */
    public static function documentLanguages(): array
    {
        return [
            'en'=>'English','en-GB'=>'English (United Kingdom)','es'=>'Spanish','es-MX'=>'Spanish (Mexico)',
            'fr'=>'French','fr-CA'=>'French (Canada)','de'=>'German','it'=>'Italian','nl'=>'Dutch',
            'pt'=>'Portuguese','pt-BR'=>'Portuguese (Brazil)','pl'=>'Polish','ja'=>'Japanese','ko'=>'Korean',
            'zh-Hans'=>'Chinese (Simplified)','zh-Hant'=>'Chinese (Traditional)','vi'=>'Vietnamese',
        ];
    }

    public static function documentLanguage(mixed $value): ?string
    {
        return is_string($value) && isset(self::documentLanguages()[$value]) ? $value : null;
    }

    public static function accentColor(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A#(?:[0-9a-f]{3}|[0-9a-f]{6})\z/i', $value) === 1 ? $value : null;
    }

    public static function fullAccent(mixed $value): string
    {
        $color = strtolower(self::accentColor($value) ?? '#0d6efd');
        return strlen($color) === 4
            ? '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3]
            : $color;
    }

    /**
     * @return array<mixed>
     */
    public function defaults(): array
    {
        return [
            'accent' => '#0d6efd',
            'font_pair' => 'original',
            'content_language' => 'en',
            'footer_text' => '',
            'default_seo_title' => '',
            'default_seo_description' => '',
            'business_name' => '',
            'business_phone' => '',
            'business_email' => '',
            'business_address' => '',
            'social_links' => [],
        ] + array_fill_keys(array_keys(BuilderTextTypography::settingChoices()), '');
    }

    /** Normalize a saved settings field from an untyped database or workspace row.
     * @return array<mixed>
     */
    public function hydrateStored(mixed $source): array
    {
        return $this->hydrate(is_string($source) || is_array($source) ? $source : null);
    }

    /**
     * @param string|array<mixed>|null $source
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
            if ($key === 'font_pair') {
                $normalized[$key] = BuilderTypography::normalize($settings[$key] ?? $default);
                continue;
            }
            if ($key === 'content_language') {
                $normalized[$key] = self::documentLanguage($settings[$key] ?? null) ?? 'en';
                continue;
            }
            if ($key === 'social_links') {
                $normalized[$key] = $this->normalizeSocialLinks($settings[$key] ?? $default);
                continue;
            }

            $value = $settings[$key] ?? $default;
            $value = is_string($value) ? trim($value) : $default;

            if ($value === '' && $key === 'accent') {
                $value = $default;
            }

            $normalized[$key] = $value;
        }

        foreach (BuilderTextTypography::settingChoices() as $key => $choices) {
            if (!isset($choices[$normalized[$key]])
                && (!str_ends_with($key, '_family') || BuilderTextTypography::googleId($normalized[$key]) === null)) {
                $normalized[$key] = '';
            }
        }
        $header = BuilderSiteHeader::stored($settings['site_header'] ?? null);
        if ($header !== null) {
            $normalized['site_header'] = $header->values();
        }
        $footer = BuilderSiteFooter::stored($settings['site_footer'] ?? null);
        if ($footer !== null) {
            $normalized['site_footer'] = $footer->values();
        }
        $styles = BuilderSiteStyles::stored($settings['site_styles'] ?? null);
        if ($styles !== null) {
            $normalized['site_styles'] = $styles;
        }
        return $normalized;
    }

    /**
     * @param array<mixed> $existing
     * @param array<mixed> $input
     * @param array<string,string> $installed
     * @return array<mixed>
     */
    public function fromInput(array $input, array $existing = [], array $installed = []): array
    {
        $current = $this->hydrate($existing);
        $fontPair = array_key_exists('font_pair', $input) ? $input['font_pair'] : $current['font_pair'];
        if (!BuilderTypography::valid($fontPair)) {
            throw new \RuntimeException('Choose one of the available typography styles.');
        }
        $language = self::documentLanguage(array_key_exists('content_language',$input) ? $input['content_language'] : $current['content_language']);
        if ($language === null) {
            throw new \RuntimeException('Choose one of the listed website content languages.');
        }
        $websiteName = trim((string) ($input['website_name'] ?? ''));
        $businessName = trim((string) ($input['business_name'] ?? $current['business_name']));

        $textStyles = [];
        foreach (BuilderTextTypography::settingChoices($installed) as $key => $choices) {
            $selected = array_key_exists($key, $input) ? $input[$key] : $current[$key];
            if (!is_string($selected) || (!isset($choices[$selected]) && $selected !== $current[$key])) {
                throw new \RuntimeException('Choose an available text style font and size.');
            }
            $textStyles[$key] = $selected;
        }
        return [
            'accent' => trim((string) ($input['accent_color'] ?? $current['accent'])) ?: $current['accent'],
            'font_pair' => $fontPair,
            'content_language' => $language,
            'footer_text' => trim((string) ($input['footer_text'] ?? $current['footer_text'])),
            'default_seo_title' => trim((string) ($input['default_seo_title'] ?? $current['default_seo_title'])),
            'default_seo_description' => trim((string) ($input['default_seo_description'] ?? $current['default_seo_description'])),
            'business_name' => $businessName !== '' ? $businessName : $websiteName,
            'business_phone' => trim((string) ($input['business_phone'] ?? $current['business_phone'])),
            'business_email' => trim((string) ($input['business_email'] ?? $current['business_email'])),
            'business_address' => trim((string) ($input['business_address'] ?? $current['business_address'])),
            'social_links' => array_key_exists('social_links', $input)
                ? $this->parseSocialLinks(is_string($input['social_links']) ? $input['social_links'] : '')
                : $current['social_links'],
        ] + $textStyles + array_intersect_key($current, ['site_header' => true, 'site_footer' => true, 'site_styles' => true]);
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
    /**
     * @param array<mixed> $settings
     */
    public function socialLinksToText(array $settings): string
    {
        $settings = $this->hydrate($settings);

        return implode(PHP_EOL, array_map(
            static fn (array $link): string => $link['label'] . ' | ' . $link['url'],
            $settings['social_links']
        ));
    }

    /**
     * @return list<array{label: string, url: string}>
     */
    private function normalizeSocialLinks(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $normalized = [];

        foreach ($value as $link) {
            if (!is_array($link) || !is_string($link['label'] ?? null) || !is_string($link['url'] ?? null)) {
                continue;
            }

            $label = trim($link['label']);
            $url = $this->normalizeSocialUrl($link['url']);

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

    /**
     * @return list<array{label: string, url: string}>
     */
    private function parseSocialLinks(string $value): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $value) ?: [];
        $links = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $link = $this->socialLinkFromLine($line);
            if ($link !== null) {
                $links[] = $link;
            }
        }

        return $links;
    }

    /** @return array{label:string,url:string}|null */
    public function socialLinkFromLine(string $line): ?array
    {
        [$label, $url] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');

        if ($url === '') {
            $url = $label;
            $label = $this->labelFromUrl($url);
        }

        $url = $this->normalizeSocialUrl($url);

        return $label === '' || $url === '' ? null : ['label' => $label, 'url' => $url];
    }

    private function normalizeSocialUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            return '';
        }

        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1
            || str_starts_with($url, '/') || str_starts_with($url, '#')
        ) {
            return '';
        }

        if (preg_match('/^[a-z][a-z0-9+\-.]*:/i', $url) === 1) {
            if (preg_match('#^https?://#i', $url) !== 1) {
                return '';
            }
        } else {
            $url = 'https://' . $url;
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || filter_var($url, FILTER_VALIDATE_URL) === false
        ) {
            return '';
        }

        return $url;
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
