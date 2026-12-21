<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderDesignStyle;
use App\Services\BuilderPageDesigns;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Every preset produces ordinary editable blocks on every starting design' => static function (): void {
        test_assert_same(BuilderDesignStyle::PRESETS, array_unique(BuilderDesignStyle::PRESETS));
        foreach (BuilderPageDesigns::directory() as $key => $design) {
            $original = BuilderPageDesigns::page($key)['content'];
            foreach (BuilderDesignStyle::PRESETS as $preset) {
                test_assert_true(BuilderDesignStyle::valid($preset));
                [$ink, , , $spacing] = explode('.', $preset);
                $page = BuilderPageDesigns::page($key, null, $preset);
                test_assert_same(BuilderDesignStyle::ACCENTS[$ink], $page['content']['theme']['accent']);
                $blocks = $page['content']['sections'];
                test_assert_same($blocks, BuilderBlockStack::parse(json_encode($blocks, JSON_THROW_ON_ERROR), [], ''));
                foreach ($blocks as $i => $block) {
                    if ($spacing !== 'base') {
                        test_assert_same($spacing, $block['style']['spacing']);
                    }
                    $expected = $original['sections'][$i];
                    foreach (['tone', 'spacing'] as $field) {
                        unset($block['style'][$field], $expected['style'][$field]);
                    }
                    $fonts = (array) ($block['text_styles'] ?? []);
                    $originalFonts = (array) ($expected['text_styles'] ?? []);
                    unset($fonts['heading'], $originalFonts['heading'], $block['text_styles'], $expected['text_styles']);
                    test_assert_same($originalFonts, $fonts);
                    test_assert_same($expected, $block);
                }
            }
            test_assert_same($original, BuilderPageDesigns::page($key)['content']);
            $custom = BuilderPageDesigns::page($key, null, 'base.base.feature.base')['content'];
            test_assert_same($design['accent'], $custom['theme']['accent']);
            test_assert_same('display', $custom['sections'][0]['text_styles']['heading']);
            test_assert_same(array_slice($original['sections'], 1), array_slice($custom['sections'], 1));
        }
    },
    'Style and section choices survive first save and checked publication without saving the preset' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $db = $fixture->app->db()->pdo();
            $db->exec('DELETE FROM website_page_revisions; DELETE FROM website_pages');
            $builder = $fixture->app->builder();
            $theme = static fn () => $db->query('SELECT theme_json FROM websites WHERE id = 20')->fetchColumn();
            $before = $theme();
            $selection = 'rooms.hero,surf.pricing,flowers.content,studio.form';
            $style = 'cobalt.frame.editorial.roomy';
            $public = $builder->publicDesignPreview('rooms', $selection, $style);
            $private = $builder->previewPageDesign(1, 10, 'rooms', $selection, $style);
            $draft = $builder->createPageDraftForCustomerService(1, 10, null, 'rooms', $selection, $style);
            $stack = $draft['block_stack'];
            test_assert_same('#234fbb', $draft['editor']['accent_color']);
            test_assert_same(['dark', 'light', 'tint', 'dark'], array_column(array_column($stack, 'style'), 'tone'));
            test_assert_same(['display', 'heading', 'heading', 'heading'], array_column(array_column($stack, 'text_styles'), 'heading'));
            foreach ([$public, $private] as $html) {
                test_assert_true(str_contains($html, 'data-design-style="' . $style . '"'));
                test_assert_same(0, substr_count($html, '<form '));
                test_assert_same(4, substr_count($html, ' data-spacing="roomy"'));
                test_assert_same(1, substr_count($html, ' data-text-style="display"'));
                test_assert_same(3, substr_count($html, ' data-text-style="heading"'));
                test_assert_true(str_contains($html, '--accent: #234fbb;'));
            }
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            test_assert_same(null, $fixture->publication->selected(1, 10));

            $stack[1]['style']['spacing'] = 'compact';
            $stack[0]['heading'] = 'A harbor weekend';
            $pageId = $builder->createPage(1, 10, [
                'title' => 'Harbor', 'slug' => '/', 'is_homepage' => 1,
                'accent_color' => $draft['editor']['accent_color'], 'content_mode' => 'blocks',
                'block_stack_json' => json_encode($stack, JSON_THROW_ON_ERROR),
            ], 1);
            test_assert_same($stack, $builder->pageForCustomerService(1, 10, $pageId)['block_stack']);
            $fixture->publish();
            $html = $fixture->publication->selected(1, 10)['files']['index.html'];
            test_assert_true(str_contains($html, 'A harbor weekend'));
            test_assert_true(str_contains($html, '--accent: #234fbb;'));
            test_assert_same(1, substr_count($html, ' data-spacing="compact"'));
            test_assert_same(3, substr_count($html, ' data-spacing="roomy"'));
            test_assert_same(1, substr_count($html, ' data-text-style="display"'));
            test_assert_same(3, substr_count($html, ' data-text-style="heading"'));
            test_assert_same(1, substr_count($html, '<form '));
            test_assert_same(false, str_contains($html, $style));
            test_assert_same(false, str_contains($html, 'data-design-style'));
            test_assert_same($before, $theme());
        } finally {
            $fixture->cleanup();
        }
    },
    'Site colors remain authoritative and style choices cannot modify another starting point or website' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $db = $fixture->app->db()->pdo();
            $builder = $fixture->app->builder();
            $db->prepare('UPDATE websites SET theme_json = ? WHERE id = 20')->execute([json_encode([
                'accent' => '#174b3b',
                'site_styles' => ['palette' => 'linen', 'buttons' => 'soft', 'width' => 'wide', 'source' => 'site'],
            ], JSON_THROW_ON_ERROR)]);
            $before = $builder->websiteForCustomerService(1, 10)['website'];
            $style = 'ochre.bands.quiet.compact';
            $draft = $builder->createPageDraftForCustomerService(1, 10, null, 'stay', null, $style);
            test_assert_same('#8c580e', $draft['editor']['accent_color']);
            $html = $builder->previewPageDesign(1, 10, 'stay', null, $style);
            test_assert_true(str_contains($html, 'data-site-accent="#174b3b"'));
            test_assert_true(str_contains($html, '--accent: #174b3b;'));
            test_assert_same(5, substr_count($html, ' data-text-style="heading"'));
            test_assert_same(2, substr_count($html, ' data-tone="tint"'));
            test_assert_same(3, substr_count($html, ' data-tone="light"'));
            test_assert_throws(fn () => $builder->previewPageDesign(2, 10, 'stay', null, $style), RuntimeException::class);
            test_assert_throws(fn () => $builder->previewPageDesign(1, 10, 'stay', null, 'anything'), RuntimeException::class);
            foreach ([null, 1] as $source) {
                test_assert_throws(fn () => $builder->createPageDraftForCustomerService(
                    1, 10, $source, null, null, $style
                ), RuntimeException::class);
            }
            test_assert_same($before, $builder->websiteForCustomerService(1, 10)['website']);
        } finally {
            $fixture->cleanup();
        }
    },
];
