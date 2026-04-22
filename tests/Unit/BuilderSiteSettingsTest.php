<?php

declare(strict_types=1);

use App\Services\BuilderSiteSettings;

return [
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
];
