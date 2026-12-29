<?php

declare(strict_types=1);

use App\Services\BuilderFooterRenderer;
use App\Services\BuilderPalette;
use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderSiteStyles;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Custom colors require both text roles on both light surfaces without rounding up' => static function (): void {
        $valid = ['paper' => '#ffffff', 'tint' => '#ffffff', 'ink' => '#181014', 'muted' => '#767676'];
        test_assert_same($valid, BuilderPalette::custom(array_reverse($valid)));
        test_assert_same(null, BuilderPalette::custom(['ink' => '#777777'] + $valid));
        test_assert_same(null, BuilderPalette::custom(['muted' => '#777777'] + $valid));
        test_assert_same('#fefefe', BuilderPalette::custom(['tint' => '#fefefe'] + $valid)['tint'] ?? null);
        test_assert_same(null, BuilderPalette::custom(['tint' => '#fdfdfd'] + $valid));
        test_assert_same(null, BuilderPalette::custom(['paper' => '#fdfdfd'] + $valid));
        test_assert_same(BuilderPalette::luminance('#aa11bb'), BuilderPalette::luminance('#a1b'));
        foreach (BuilderSiteStyles::PALETTES as [$paper, $tint, $ink, $muted]) {
            $preset = compact('paper', 'tint', 'ink', 'muted');
            test_assert_same($preset, BuilderPalette::custom($preset));
        }
    },
    'Untrusted palette data cannot enter a preview, save or stylesheet' => static function (): void {
        $base = BuilderSiteStyles::forEditor([]);
        $valid = ['paper' => '#fffbfb', 'tint' => '#fae1e7', 'ink' => '#3b1229', 'muted' => '#6b3546'];
        foreach ([
            null, [], array_values($valid), 'custom', ['paper' => null] + $valid, ['tint' => ['#ffeeff']] + $valid,
            array_slice($valid, 1), ['background' => '#fff'] + $valid, ['muted' => '#000000;display:none'] + $valid,
            ['ink' => '#123456' . "\n"] + $valid, ['tint' => '#fff'] + $valid, ['paper' => 'var(--pink)'] + $valid,
            ['paper' => '#000000', 'tint' => '#000000', 'ink' => '#ffffff', 'muted' => '#ffffff'],
        ] as $palette) {
            $draft = ['palette' => $palette] + $base;
            test_assert_throws(static fn () => BuilderSiteStyles::fromRequest(json_encode($draft, JSON_THROW_ON_ERROR)),
                InvalidArgumentException::class);
            unset($draft['font'], $draft['color']);
            test_assert_same(null, BuilderSiteStyles::stored($draft));
            test_assert_same('', BuilderSiteStyles::css(['site_styles' => $draft]));
        }
    },
    'Custom palette, business links and a site icon share an exact release and leave the previous release intact' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $fixture->publish();
            $prior = $fixture->publication->selectedDelivery(1, 10);
            $editor = new BuilderSiteDesignEditor($app);
            $read = static fn () => $editor->read(1, 1, 10, '1:1:10:20', 'styles');
            $save = static fn ($version, $design) => $editor->save(1, 1, 10, '1:1:10:20', $version,
                BuilderSiteStyles::fromRequest(json_encode($design, JSON_THROW_ON_ERROR)), static function (): void {});
            $first = $read();
            $colors = ['paper' => '#fffbfb', 'tint' => '#fae1e7', 'ink' => '#3b1229', 'muted' => '#6b3546'];
            $icon = ['type' => 'initials', 'value' => 'AB', 'shape' => 'soft', 'color' => 'accent'];
            $design = ['palette' => ['tint' => '#FAE1E7'] + $colors, 'icon' => $icon,
                'source' => 'site', 'color' => '#ffefb2'] + $first['design'];
            $saved = $save($first['version'], $design);
            test_assert_same(false, $saved['conflict']);
            test_assert_same($saved, $save($first['version'], $design));
            test_assert_true($save($first['version'], ['palette' => 'coast'] + $design)['conflict']);
            $app->builder()->updateWebsiteSettings(1, 10, [
                'website_name' => 'Summer studio', 'business_email' => 'hello+events@studio.invalid',
                'business_phone' => '+1 (555) 010-1212', 'social_links' => 'News|https://studio.invalid/news',
            ], 1);
            test_assert_same($colors, $read()['design']['palette']);
            test_assert_same($icon, $read()['design']['icon']);
            test_assert_same($saved['snapshot']['version'], $read()['version']);
            test_assert_same($prior, $fixture->publication->selectedDelivery(1, 10));
            $fixture->publish();
            $files = $fixture->publication->selectedDelivery(1, 10)['artifact']['files'];
            foreach (['index.html', 'contact/index.html'] as $page) {
                foreach (['--bg: #fffbfb', '--ink: #3b1229', '--muted: #6b3546', 'background-color: #fae1e7',
                    'href="tel:+15550101212"', 'href="mailto:hello%2Bevents@studio.invalid"',
                    'href="https://studio.invalid/news"', '--accent-text: #000'] as $value) {
                    test_assert_true(str_contains($files[$page], $value), $value);
                }
            }
            test_assert_same(false, $save($read()['version'], $first['design'])['conflict']);
            test_assert_same($first['design'], $read()['design']);
            test_assert_same($files, $fixture->publication->selectedDelivery(1, 10)['artifact']['files']);
        } finally {
            $fixture->cleanup();
        }
    },
    'Catalog preview keeps the fictional email visible without a delivery action' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $html = $fixture->app->builder()->templatePreview([
                'id' => 12, 'name' => 'Dawn studio', 'category' => 'portfolio', 'theme' => ['accent' => '#ffefb2'],
                'pages' => [['id' => 33, 'title' => 'Visit us', 'is_homepage' => true, 'content' => []]],
            ], 33) ?? '';
            test_assert_true(str_contains($html, 'hello@example.invalid'));
            test_assert_true(!str_contains($html, 'href="mailto:') && !str_contains($html, 'href="tel:'));
        } finally {
            $fixture->cleanup();
        }
    },
    'Phone extensions and invalid email addresses never become active links' => static function (): void {
        foreach (['12', '+1234567890123456', '123 ext 32', '<999>', '123"onclick="'] as $number) {
            $label = BuilderFooterRenderer::phone($number);
            test_assert_true(!str_contains($label, 'href=') && !str_contains($label, '<999>'));
        }
        foreach (['', "a@example.invalid\n", 'mailto:a@example.invalid', 'a@example.invalid?subject=spam'] as $invalid) {
            test_assert_same(null, BuilderFooterRenderer::email($invalid));
        }
    },
];
