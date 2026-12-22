<?php

declare(strict_types=1);

use App\Installer\BuilderStarterLibrary;
use App\Services\BuilderBlockStack;
use App\Services\BuilderPageDesigns;
use App\Services\BuilderSiteDesignEditor;
use Tests\Support\BuilderPublicationFixture;
use Tests\Support\BuilderStarterSchema;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderStarterSchema.php';

return [
    'Canvas previews read the selected active template in the right site and never apply its other pages' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $db = $app->db()->pdo();
            BuilderStarterSchema::prepare($db);
            BuilderStarterLibrary::install($app);
            $builder = $app->builder();
            $revision = $fixture->publish();
            $before = $builder->websiteForCustomerService(1, 10)['website'];
            $choices = $before['template_page_options'];
            test_assert_count(57, $choices);
            $seen = [];
            foreach ($choices as $choice) {
                $id = (int) $choice['page_id'];
                $draft = $builder->createPageDraftForCustomerService(1, 10, $id);
                $preview = $builder->previewTemplatePage(1, 10, $id);
                test_assert_true(str_contains(html_entity_decode($preview, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    $draft['editor']['hero_heading']));
                test_assert_true(str_contains($preview, 'data-builder-block'));
                test_assert_true(!str_contains($preview, '<form '));
                test_assert_true(!str_contains($preview, 'data-canvas-block='));
                foreach ($draft['block_stack'] ?? [] as $block) {
                    test_assert_true(str_contains($preview, 'data-layout="' . $block['style']['layout'] . '"'));
                }
                $seen[$id] = $choice['template_id'];
            }
            test_assert_count(19, array_unique($seen));
            $id = array_key_first($seen);
            test_assert_throws(fn () => $builder->previewTemplatePage(2, 10, $id), RuntimeException::class);
            test_assert_throws(fn () => $builder->previewTemplatePage(1, 10, 0), RuntimeException::class);
            test_assert_throws(fn () => $builder->previewTemplatePage(1, 10, 9999), RuntimeException::class);
            $db->prepare('UPDATE templates SET is_active = 0 WHERE id = ?')->execute([$seen[$id]]);
            test_assert_throws(fn () => $builder->previewTemplatePage(1, 10, $id), RuntimeException::class);
            test_assert_same($before['pages'], $builder->websiteForCustomerService(1, 10)['website']['pages']);
            test_assert_same($revision, $fixture->publication->selected(1, 10)['id']);
        } finally {
            $fixture->cleanup();
        }
    },
    'Each design is an editable, self-contained homepage through checked release' => static function (): void {
        $seen = [];
        foreach (BuilderPageDesigns::directory() as $key => $design) {
            $fixture = new BuilderPublicationFixture();
            try {
                $db = $fixture->app->db()->pdo();
                $db->exec('DELETE FROM website_page_revisions; DELETE FROM website_pages');
                $builder = $fixture->app->builder();
                $preview = $builder->previewPageDesign(1, 10, $key);
                $draft = $builder->createPageDraftForCustomerService(1, 10, null, $key);
                test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
                test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
                test_assert_same(null, $fixture->publication->selected(1, 10));
                test_assert_same('/', $draft['page']['slug']);
                test_assert_same(1, $draft['page']['is_homepage']);
                test_assert_same($design['accent'], $draft['editor']['accent_color']);
                test_assert_same($design['title'], $draft['page']['title']);
                $stack = $draft['block_stack'];
                test_assert_same($stack, BuilderBlockStack::parse(json_encode($stack, JSON_THROW_ON_ERROR), [], ''));
                test_assert_same('#contact', $stack[0]['button']['url']);
                test_assert_same(1, substr_count($preview, 'id="contact"'));
                test_assert_same(false, str_contains($preview, '<form '));
                test_assert_true(str_contains($preview, 'Sending is off in preview.'));
                foreach ($stack as $block) {
                    $layout = $block['style']['layout'];
                    test_assert_true(!in_array($layout, ['stacked', 'split'], true));
                    test_assert_true(!in_array($layout, $seen, true));
                    $seen[] = $layout;
                    test_assert_true(str_contains($preview, 'data-layout="' . $layout . '"'));
                }
                $still = dirname(__DIR__, 2) . '/public/assets/builder-demos/start-' . $key . '.webp';
                test_assert_same([800, 500, IMAGETYPE_WEBP], array_slice(getimagesize($still), 0, 3));
                $stack[0]['heading'] = 'An edited heading for ' . $key;
                $pageId = $builder->createPage(1, 10, [
                    'title' => $design['title'], 'slug' => '/', 'is_homepage' => 1,
                    'accent_color' => $design['accent'], 'content_mode' => 'blocks',
                    'block_stack_json' => json_encode($stack, JSON_THROW_ON_ERROR),
                ], 1);
                test_assert_same($stack, $builder->pageForCustomerService(1, 10, $pageId)['block_stack']);
                $review = $builder->reviewSavedLinks($builder->websiteForCustomerService(1, 10), '');
                test_assert_same(true, $review['complete']);
                test_assert_same([], $review['errors']);
                test_assert_same([], $review['issues']);
                test_assert_same(null, $fixture->publication->selected(1, 10));
                $revision = $fixture->publish();
                $selected = $fixture->publication->selected(1, 10);
                test_assert_same($revision, $selected['id']);
                $files = $selected['files'];
                $html = $files['index.html'];
                test_assert_true(str_contains($html, $stack[0]['heading']));
                $menu = (new BuilderSiteDesignEditor($fixture->app))->read(1, 1, 10, '1:1:10:20');
                test_assert_same([(string) $pageId], array_column($menu['design']['items'], 'id'));
                test_assert_same(count($stack) - 1, count($menu['sections']));
                foreach ($menu['sections'] as $link) {
                    $name = substr($link['path'], 2);
                    test_assert_same($pageId . '#' . $name, $link['id']);
                    test_assert_same(1, substr_count($preview, 'id="' . $name . '"'));
                    test_assert_same(1, substr_count($html, 'id="' . $name . '"'));
                }
                test_assert_true(str_contains($html, 'href="#contact"'));
                test_assert_true(str_contains($html, '/forms/submit/20/' . $pageId . '"'));
                test_assert_same(1, substr_count($html, '<form '));
                test_assert_same(false, str_contains($html, '/assets/builder-demos/'));
                foreach ($stack as $block) {
                    test_assert_true(str_contains($html, 'data-layout="' . $block['style']['layout'] . '"'));
                    if (isset($block['image_url'])) {
                        $bytes = file_get_contents(dirname(__DIR__, 2) . '/public' . $block['image_url']);
                        $media = 'media/' . hash('sha256', $bytes) . '.webp';
                        test_assert_same($bytes, $files[$media] ?? null);
                        test_assert_true(str_contains($html, $media));
                    }
                }
            } finally {
                $fixture->cleanup();
            }
        }
        test_assert_same(92, count($seen));
        test_assert_same(count($seen), count(BuilderPageDesigns::choices()));
    },
    'A customized starting point uses only the selected blocks in the current site and writes no draft' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->rename('/stay');
            $fixture->publish();
            $builder = $fixture->app->builder();
            $before = $builder->websiteForCustomerService(1, 10)['website']['pages'];
            $selection = 'rooms.hero,stay.content,rooms.pricing,materials.facts,flowers.form';
            $draft = $builder->createPageDraftForCustomerService(1, 10, null, 'stay', $selection);
            test_assert_same('/stay-2', $draft['page']['slug']);
            test_assert_same(0, $draft['page']['is_homepage']);
            test_assert_same('Woodland stays', $draft['page']['title']);
            test_assert_same(BuilderPageDesigns::directory()['stay']['accent'], $draft['editor']['accent_color']);
            $expected = [];
            foreach (explode(',', $selection) as $id) {
                [$source, $type] = explode('.', $id);
                $blocks = BuilderPageDesigns::page($source)['content']['sections'];
                $expected[] = array_column($blocks, null, 'type')[$type];
            }
            test_assert_same($expected, $draft['block_stack']);
            $preview = $builder->previewPageDesign(1, 10, 'stay', $selection);
            preg_match_all('/<section data-builder-block data-layout="([^"]+)"/', $preview, $layouts);
            test_assert_same(array_column(array_column($expected, 'style'), 'layout'), $layouts[1]);
            test_assert_true(!str_contains($preview, '<form'));
            test_assert_throws(fn () => $builder->createPageDraftForCustomerService(1, 10, 5, null, $selection), RuntimeException::class);
            test_assert_throws(fn () => $builder->createPageDraftForCustomerService(1, 10, null, null, $selection), RuntimeException::class);
            test_assert_throws(fn () => $builder->createPageDraftForCustomerService(2, 10, null, 'stay', $selection), RuntimeException::class);
            test_assert_throws(fn () => $builder->previewPageDesign(2, 10, 'stay', $selection), RuntimeException::class);
            test_assert_throws(fn () => $builder->previewPageDesign(1, 10, 'stay', 'rooms.hero'), RuntimeException::class);
            test_assert_same($before, $builder->websiteForCustomerService(1, 10)['website']['pages']);
        } finally {
            $fixture->cleanup();
        }
    },
    'An existing website keeps its homepage, access boundary and releases when exploring designs' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->rename('/studio');
            $revision = $fixture->publish();
            $builder = $fixture->app->builder();
            $before = $builder->websiteForCustomerService(1, 10)['website']['pages'];
            $draft = $builder->createPageDraftForCustomerService(1, 10, null, 'studio');
            test_assert_same(0, $draft['page']['is_homepage']);
            test_assert_same('/studio-2', $draft['page']['slug']);
            test_assert_throws(fn () => $builder->previewPageDesign(2, 10, 'studio'), RuntimeException::class);
            test_assert_throws(fn () => $builder->createPageDraftForCustomerService(2, 10, null, 'studio'), RuntimeException::class);
            test_assert_throws(fn () => $builder->createPageDraftForCustomerService(1, 10, 1, 'studio'), RuntimeException::class);
            foreach (['', '../studio', 'Studio', 'studio/', 'missing'] as $key) {
                test_assert_throws(fn () => $builder->previewPageDesign(1, 10, $key), RuntimeException::class);
                test_assert_throws(fn () => $builder->createPageDraftForCustomerService(1, 10, null, $key), RuntimeException::class);
            }
            test_assert_same($before, $builder->websiteForCustomerService(1, 10)['website']['pages']);
            test_assert_same($revision, $fixture->publication->selected(1, 10)['id']);
        } finally {
            $fixture->cleanup();
        }
    },
];
