<?php

declare(strict_types=1);

use App\Installer\BuilderStarterLibrary;
use App\Services\FloralStarter;
use App\View\BuilderPublicationView;
use App\View\BuilderSiteExamples;
use Tests\Support\BuilderPublicationFixture;
use Tests\Support\BuilderStarterSchema;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderStarterSchema.php';

return [
    'every bundled site page can open its own editor samples and review search metadata' => static function (): void {
        $names = [];
        foreach (BuilderStarterLibrary::definitions() as $design) {
            $pages = json_decode($design['template_pages_json'], true, flags: JSON_THROW_ON_ERROR);
            foreach ($pages as $page) {
                $source = $design['name'] . ' · ' . $page['title'];
                $blocks = $page['content']['sections'];
                $sample = BuilderSiteExamples::editorSample($blocks);
                test_assert_same($source, $sample['title'] ?? null, $source);
                test_assert_same($blocks, $sample['blocks'] ?? null, $source);
                $row = [
                    'id' => '17', 'website_id' => '9', 'current_revision_id' => '61',
                    'current_content_json' => json_encode($page['content'], JSON_THROW_ON_ERROR),
                ] + $page;
                $hints = BuilderSiteExamples::hints(['id' => 9, 'pages' => [$row]]);
                test_assert_same(1, $hints[17]['block'], $source);
                test_assert_same('title', $hints[17]['search'], $source);
                test_assert_same(61, $hints[17]['revision']);
                test_assert_true(count($hints[17]['topics']) >= 2, $source);
                $names[] = $source;
            }
        }
        test_assert_true(count($names) >= 27);
        test_assert_count(count($names), array_unique($names));
    },

    'only visible typed examples produce links, preserving positions and excluding other sites' => static function (): void {
        $page = FloralStarter::pages()[2];
        $schema = $page['content'];
        [$intro, $questions, $form] = $schema['sections'];
        $row = ['id' => 14, 'website_id' => 5, 'current_revision_id' => 10, 'title' => 'Reordered'];
        $results = static fn (array $content, array $extra = []): array => BuilderSiteExamples::hints([
            'id' => 5, 'pages' => [$extra + $row + ['current_content_json' => json_encode($content, JSON_THROW_ON_ERROR)]],
        ]);
        $saved = static fn (array $blocks): array => ['sections' => $blocks] + $schema;
        $hidden = ['draft_only' => true] + $intro;
        $reordered = $questions;
        $reordered['entries'] = array_reverse($questions['entries']);
        $hints = $results($saved([$hidden, $reordered, $form]));
        test_assert_same(2, $hints[14]['block']);
        test_assert_same(['FAQ answers', 'form confirmation'], $hints[14]['topics']);
        test_assert_same(null, $hints[14]['search']);

        foreach ([
            $saved([$hidden, $form]),
            $saved([$intro, $intro]),
            $saved([$intro, ['enabled' => false] + $form]),
            $saved([$intro, null]),
            ['page_access' => ['mode' => 'members', 'offer_id' => 1, 'offer_revision' => 2, 'visitor_copy' => 'Private']] + $schema,
            ['page_access' => false] + $schema,
        ] as $excluded) {
            test_assert_same([], $results($excluded));
        }
        foreach ([['website_id' => 6], ['current_revision_id' => 0], ['current_content_json' => '{']] as $invalid) {
            test_assert_same([], $results($schema, $invalid));
        }
        test_assert_same(null, BuilderSiteExamples::editorSample([$hidden, $form]));
        $form['success_message'] = 'Synthetic owner reply that must not enter the examples';
        $sample = BuilderSiteExamples::editorSample([$intro, $form]);
        test_assert_same($schema['sections'], $sample['blocks'] ?? null);
    },

    'similar layouts and reused labels are insufficient after the owner changes the examples' => static function (): void {
        $page = FloralStarter::pages()[2];
        [$hero, $faq, $form] = $page['content']['sections'];
        $hero = ['heading' => 'My own', 'subheading' => 'New', 'body' => 'Original copy'] + $hero;
        foreach ($faq['entries'] as $index => $entry) {
            $faq['entries'][$index]['answer'] = 'Our answer ' . $index;
        }
        $form = ['intro' => 'Get in touch', 'success_message' => 'Thanks for your note'] + $form;
        // An original hero sentence in a different field must not match.
        $form['heading'] = $page['content']['sections'][0]['body'];
        $blocks = [$hero, $faq, $form];
        $content = ['sections' => $blocks] + $page['content'];
        $row = ['id' => 2, 'website_id' => 5, 'title' => $page['title'], 'current_revision_id' => 20,
            'current_content_json' => json_encode($content, JSON_THROW_ON_ERROR)];
        test_assert_same(null, BuilderSiteExamples::editorSample($blocks));
        test_assert_same([], BuilderSiteExamples::hints(['id' => 5, 'pages' => [$row]]));
        $row['seo_description'] = $page['seo_description'];
        $listing = BuilderSiteExamples::hints(['id' => 5, 'pages' => [$row]]);
        test_assert_same([], $listing[2]['topics']);
        test_assert_same('description', $listing[2]['search']);
    },

    'first review shortcuts follow the exact saved page and owner scope only' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            BuilderStarterSchema::prepare($app->db()->pdo());
            BuilderStarterLibrary::install($app);
            $templates = array_column($app->templates()->activeTemplates(), null, 'name');
            $app->builder()->applyTemplate(1, 10, (int) $templates['Seasonal Florist']['id'], null);
            $context = $fixture->publication->review(1, 10);
            $owner = ['id' => 1, 'customer_id' => 1, 'roles' => ['customer']];
            $shortcuts = static fn (array $data, array $actor, ?array $submitted = null): int =>
                substr_count(BuilderPublicationView::body($data, $actor, null, null, $submitted), 'class="release-starter-review"');
            test_assert_same(3, $shortcuts($context, $owner));
            foreach ([
                ['customer_id' => 2],
                ['roles' => ['admin']],
                ['roles' => ['customer', 'support_agent']],
                ['support_mode' => 'admin_switch'],
            ] as $other) {
                test_assert_same(0, $shortcuts($context, $other + $owner));
            }
            test_assert_same(0, $shortcuts(['in_customer_support' => true] + $context, $owner));
            test_assert_same(0, $shortcuts($context, $owner, ['rules' => '', 'omitted' => []]));
            $pages = $context['website']['pages'];
            $context['redirect_state']['omitted_json'] = json_encode([(int) $pages[2]['id']], JSON_THROW_ON_ERROR);
            test_assert_same(2, $shortcuts($context, $owner));
            $context['website']['pages'][1]['current_revision_id'] = 991;
            test_assert_same(1, $shortcuts($context, $owner));
            $context['website']['pages'][0]['website_id'] = 78;
            test_assert_same(0, $shortcuts($context, $owner));
        } finally {
            $fixture->cleanup();
        }
    },
];
