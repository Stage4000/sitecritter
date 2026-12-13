<?php

declare(strict_types=1);

use App\Services\BuilderSiteSettings;

return [
    'saved Builder site settings hydrate identically from JSON and arrays' => static function (): void {
        $settings = new App\Services\BuilderSiteSettings();
        $stored = ['accent' => '#123456', 'content_language' => 'fr-CA', 'business_name' => 'Sample studio'];
        test_assert_same($settings->hydrate($stored), $settings->hydrate(json_encode($stored, JSON_THROW_ON_ERROR)));
        test_assert_same($settings->hydrate(null), $settings->hydrate('not JSON'));
        test_assert_same($settings->hydrate(null), $settings->hydrateStored(42));
        test_assert_same($settings->hydrate($stored), $settings->hydrateStored($stored));
    },
    'footer settings use saved copy and support clearing it' => static function (): void {
        $settings = new BuilderSiteSettings();
        test_assert_same('', $settings->hydrate(null)['footer_text']);
        test_assert_same('Custom footer', $settings->fromInput([], ['footer_text' => 'Custom footer'])['footer_text']);
        test_assert_same('', $settings->fromInput(['footer_text' => ' '], ['footer_text' => 'Custom footer'])['footer_text']);
    },
    'builder site settings include seo defaults and business info fields' => static function (): void {
        test_assert_true(class_exists(BuilderSiteSettings::class), 'BuilderSiteSettings class is missing.');

        $settings = new BuilderSiteSettings();
        $normalized = $settings->fromInput([
            'website_name' => 'Bright Oak Plumbing',
            'accent_color' => '#198754',
            'footer_text' => 'Licensed and insured.',
            'default_seo_title' => 'Bright Oak Plumbing',
            'default_seo_description' => 'Residential plumbing repair and installation.',
            'business_phone' => '(555) 010-2000',
            'business_email' => 'hello@example.test',
            'business_address' => "123 Main Street\nSuite 200",
            'social_links' => "Facebook | https://facebook.com/brightoak\ninstagram.com/brightoak",
        ]);

        test_assert_same('#198754', $normalized['accent']);
        test_assert_same('Licensed and insured.', $normalized['footer_text']);
        test_assert_same('Bright Oak Plumbing', $normalized['default_seo_title']);
        test_assert_same('Residential plumbing repair and installation.', $normalized['default_seo_description']);
        test_assert_same('Bright Oak Plumbing', $normalized['business_name']);
        test_assert_same('(555) 010-2000', $normalized['business_phone']);
        test_assert_same('hello@example.test', $normalized['business_email']);
        test_assert_same("123 Main Street\nSuite 200", $normalized['business_address']);
        test_assert_same([
            ['label' => 'Facebook', 'url' => 'https://facebook.com/brightoak'],
            ['label' => 'Instagram', 'url' => 'https://instagram.com/brightoak'],
        ], $normalized['social_links']);
    },
    'builder site settings fall back to website seo defaults when a page is missing metadata' => static function (): void {
        test_assert_true(class_exists(BuilderSiteSettings::class), 'BuilderSiteSettings class is missing.');

        $settings = new BuilderSiteSettings();
        $metadata = $settings->pageMetadata([
            'title' => 'Contact',
            'seo_title' => '',
            'seo_description' => '',
        ], [
            'default_seo_title' => 'Bright Oak Plumbing',
            'default_seo_description' => 'Residential plumbing repair and installation.',
        ]);

        test_assert_same('Contact | Bright Oak Plumbing', $metadata['title']);
        test_assert_same('Residential plumbing repair and installation.', $metadata['description']);
    },
    'builder site settings keep page-specific seo values when they are present' => static function (): void {
        test_assert_true(class_exists(BuilderSiteSettings::class), 'BuilderSiteSettings class is missing.');

        $settings = new BuilderSiteSettings();
        $metadata = $settings->pageMetadata([
            'title' => 'Contact',
            'seo_title' => 'Emergency Plumber Contact',
            'seo_description' => 'Reach Bright Oak Plumbing for urgent repairs.',
        ], [
            'default_seo_title' => 'Bright Oak Plumbing',
            'default_seo_description' => 'Residential plumbing repair and installation.',
        ]);

        test_assert_same('Emergency Plumber Contact', $metadata['title']);
        test_assert_same('Reach Bright Oak Plumbing for urgent repairs.', $metadata['description']);
    },
    'builder site settings can convert social links back into textarea text' => static function (): void {
        test_assert_true(class_exists(BuilderSiteSettings::class), 'BuilderSiteSettings class is missing.');

        $settings = new BuilderSiteSettings();
        $text = $settings->socialLinksToText([
            'social_links' => [
                ['label' => 'Facebook', 'url' => 'https://facebook.com/brightoak'],
                ['label' => 'Instagram', 'url' => 'https://instagram.com/brightoak'],
            ],
        ]);

        test_assert_same(
            "Facebook | https://facebook.com/brightoak\nInstagram | https://instagram.com/brightoak",
            str_replace(PHP_EOL, "\n", $text)
        );
    },
    'social settings preserve absent input and clear explicit empty input' => static function (): void {
        $settings = new BuilderSiteSettings();
        $existing = ['social_links' => [['label' => 'Facebook', 'url' => 'https://facebook.com/example']]];
        test_assert_same($existing['social_links'], $settings->fromInput([], $existing)['social_links']);
        test_assert_same([], $settings->fromInput(['social_links' => ''], $existing)['social_links']);
        test_assert_same([], $settings->hydrate(null)['social_links']);
    },
    'social settings reject malformed shapes without warnings' => static function (): void {
        $settings = new BuilderSiteSettings();
        set_error_handler(static function (int $severity, string $message): never { throw new ErrorException($message, 0, $severity); });
        try {
            test_assert_same([], $settings->fromInput(['social_links' => []])['social_links']);
            test_assert_same([], $settings->hydrate(['social_links' => [null, 'bad', ['label' => [], 'url' => 'https://example.com'], ['label' => 'Bad', 'url' => []]]])['social_links']);
        } finally { restore_error_handler(); }
    },
    'social urls reject unsafe schemes invalid hosts and control characters' => static function (): void {
        $settings = new BuilderSiteSettings();
        foreach (['javascript:alert(1)', 'data:text/html,test', 'mailto:a@example.com', 'tel:123', 'ftp://example.com', 'https://', 'https:///broken', 'https://bad host/path', "https://example.com/\tbad", 'https://good.test@evil.test/', '/relative', '#anchor'] as $url) {
            test_assert_same([], $settings->fromInput(['social_links' => 'Bad | ' . $url])['social_links'], 'Unexpected acceptance of ' . $url);
        }
        test_assert_same([
            ['label' => 'Instagram', 'url' => 'https://instagram.com/example'],
            ['label' => 'X', 'url' => 'https://x.com/example'],
        ], $settings->fromInput(['social_links' => "instagram.com/example\nhttps://x.com/example"])['social_links']);
    },
    'social settings round trip escaped labels and URLs' => static function (): void {
        $settings = new BuilderSiteSettings();
        $links = ['social_links' => [['label' => '<Social "profile">', 'url' => 'https://example.com/?a=1&b=2']]];
        test_assert_same($links['social_links'], $settings->fromInput(['social_links' => $settings->socialLinksToText($links)])['social_links']);
    },
];
