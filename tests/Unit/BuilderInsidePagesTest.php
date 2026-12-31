<?php

declare(strict_types=1);

use App\Services\BuilderInsidePages;
use App\View\BuilderSiteExamples;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Inside pages keep existing addresses and the selected release until the owner checks and publishes each edit' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $builder = $fixture->app->builder();
            $revision = $fixture->publish();
            $before = $fixture->publication->selected(1, 10);
            $original = $builder->websiteForCustomerService(1, 10)['website']['pages'];
            $seen = [];
            $drafts = [];
            foreach (BuilderInsidePages::DESIGNS as $key => $design) {
                test_assert_same(null, $builder->publicDesignPreview($key));
                $draft = $builder->createPageDraftForCustomerService(1, 10, null, $key);
                $preview = $builder->previewPageDesign(1, 10, $key);
                test_assert_same($key === 'inside-contact' ? 'Project inquiry' : $design['title'], $draft['page']['title']);
                test_assert_same($key === 'inside-contact' ? '/contact-2' : $design['slug'], $draft['page']['slug']);
                test_assert_same(0, $draft['page']['is_homepage']);
                test_assert_same(BuilderInsidePages::page($key, ['pages' => $original, 'theme' => []])['content']['sections'], $draft['block_stack']);
                test_assert_true(!str_contains($preview, '<form'));
                test_assert_true(str_contains($preview, 'Sending is off in preview.'));
                test_assert_true(is_file(dirname(__DIR__, 2) . '/public/assets/builder-demos/cover-' . $design['cover'] . '.webp'));
                foreach ($draft['block_stack'] as $block) {
                    $layout = $block['style']['layout'];
                    test_assert_true(!isset($seen[$layout]));
                    $seen[$layout] = true;
                    test_assert_true(str_contains($preview, 'data-layout="' . $layout . '"'));
                    foreach (array_merge([$block], $block['items'] ?? []) as $item) {
                        if (is_array($item) && !empty($item['image_url'])) {
                            test_assert_true(str_starts_with($item['image_url'], '/assets/builder-demos/'));
                            test_assert_true(trim($item['image_alt']) !== '');
                        }
                    }
                }
                $edited = $draft['block_stack'];
                $edited[0]['heading'] = 'A heading written for this site';
                $sample = BuilderSiteExamples::editorSample($edited);
                test_assert_same($draft['block_stack'], $sample['blocks'] ?? null);
                test_assert_same(null, BuilderSiteExamples::editorSample([$edited[0]]));
                $drafts[$draft['page']['slug']] = $draft;
            }
            test_assert_same([
                '/about', '/services', '/project', '/contact-2',
                '/workshops', '/group-orders', '/first-visit', '/trade',
            ], array_keys($drafts));
            test_assert_same($original, $builder->websiteForCustomerService(1, 10)['website']['pages']);
            foreach ($drafts as $slug => $draft) {
                $stack = $draft['block_stack'];
                $stack[0]['heading'] = 'Personalized ' . $draft['page']['title'];
                $id = $builder->createPage(1, 10, [
                    'title' => $draft['page']['title'], 'slug' => $slug, 'is_homepage' => 0,
                    'accent_color' => $draft['editor']['accent_color'], 'content_mode' => 'blocks',
                    'block_stack_json' => json_encode($stack, JSON_THROW_ON_ERROR),
                ], 1);
                test_assert_same($stack, $builder->pageForCustomerService(1, 10, $id)['block_stack']);
            }
            test_assert_same($revision, $fixture->publication->selected(1, 10)['id']);
            $review = $builder->reviewSavedLinks($builder->websiteForCustomerService(1, 10), '');
            test_assert_same(true, $review['complete']);
            test_assert_same([], $review['issues']);
            test_assert_same([], $review['errors']);
            $fixture->publish();
            $files = $fixture->publication->selected(1, 10)['files'];
            test_assert_true(isset($before['files']['contact/index.html'], $files['contact/index.html']));
            test_assert_same(1, substr_count($files['index.html'], '>Contact</a>'));
            test_assert_true(str_contains($files['index.html'], 'href="/contact-2/">Project inquiry</a>'));
            foreach ($drafts as $slug => $draft) {
                $html = $files[ltrim($slug, '/') . '/index.html'];
                test_assert_true(str_contains($html, 'Personalized ' . $draft['page']['title']));
                test_assert_same(1, substr_count($html, 'id="contact"'));
                test_assert_true(str_contains($html, 'href="#contact"'));
                test_assert_true(str_contains($html, '<form'));
                foreach ($draft['block_stack'] as $block) {
                    test_assert_true(str_contains($html, 'data-layout="' . $block['style']['layout'] . '"'));
                }
            }
        } finally {
            $fixture->cleanup();
        }
    },

    'Inside page titles respect existing public names and custom labels and ignore hidden and member pages' => static function (): void {
        $site = ['theme' => [], 'pages' => [
            ['id' => 1, 'slug' => '/', 'title' => 'Home', 'current_content_json' => '{}'],
            ['id' => 2, 'slug' => '/keep', 'title' => 'Contact', 'current_content_json' => '{"hide_from_navigation":true}'],
            ['id' => 3, 'slug' => '/members', 'title' => 'Contact', 'current_content_json' => '{"page_access":{"type":"members"}}'],
        ]];
        $title = static fn (array $site): string => BuilderInsidePages::page('inside-contact', $site)['title'];
        test_assert_same('Contact', $title($site));
        $site['theme']['site_header'] = [
            'layout' => 'studio', 'tone' => 'color', 'color' => '#174c42', 'brand' => 'Birch & Fern',
            'mark' => 'initials', 'logo' => '', 'action' => '', 'notice' => '', 'noticePage' => '',
            'items' => [['id' => '1', 'label' => 'CONTACT'], ['id' => '2', 'label' => 'Project inquiry']],
        ];
        test_assert_same('Project inquiry', $title($site));
        $site['pages'][] = ['id' => 4, 'slug' => '/enquire', 'title' => ' Project Inquiry ', 'current_content_json' => '{}'];
        test_assert_same('Project inquiry 2', $title($site));
        $site['pages'][] = ['id' => 5, 'slug' => '/planning', 'title' => 'Project inquiry 2', 'current_content_json' => '{}'];
        test_assert_same('Project inquiry 3', $title($site));
    },

    'Inside page examples require the right website and a saved first page and refuse mixed design inputs' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $builder = $fixture->app->builder();
            foreach (array_keys(BuilderInsidePages::DESIGNS) as $key) {
                test_assert_throws(fn () => $builder->previewPageDesign(2, 10, $key), RuntimeException::class);
                test_assert_throws(fn () => $builder->createPageDraftForCustomerService(2, 10, null, $key), RuntimeException::class);
            }
            $key = 'inside-about';
            test_assert_throws(fn () => $builder->createPageDraftForCustomerService(1, 10, 5, $key), RuntimeException::class);
            foreach ([['flowers.hero,flowers.form', null], [null, 'ink']] as [$selection, $style]) {
                test_assert_throws(fn () => $builder->previewPageDesign(1, 10, $key, $selection, $style), RuntimeException::class);
                test_assert_throws(fn () => $builder->createPageDraftForCustomerService(1, 10, null, $key, $selection, $style), RuntimeException::class);
            }
            $fixture->app->db()->pdo()->exec('DELETE FROM website_page_revisions; DELETE FROM website_pages');
            test_assert_throws(fn () => $builder->previewPageDesign(1, 10, $key), RuntimeException::class);
            test_assert_throws(fn () => $builder->createPageDraftForCustomerService(1, 10, null, $key), RuntimeException::class);
            test_assert_same([], $builder->websiteForCustomerService(1, 10)['website']['pages']);
            test_assert_same(null, $fixture->publication->selected(1, 10));
        } finally {
            $fixture->cleanup();
        }
    },
];
