<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageValidationException;

require_once dirname(__DIR__) . '/Support/BuilderMediaFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Section addresses are optional stable names separate from content and presentation' => static function (): void {
        $first = ['type' => 'hero', 'heading' => 'Visit', 'button' => ['label' => 'Hours', 'url' => '#section-hours']];
        $second = ['type' => 'content', 'heading' => 'Visit', 'anchor' => 'section-hours', 'body' => 'Weekdays'];
        $raw = json_encode([$first, $second], JSON_THROW_ON_ERROR);
        $blocks = BuilderBlockStack::parse($raw, [], 'https://platform.example.test');
        test_assert_true(!isset($blocks[0]['anchor']));
        test_assert_same([1 => 'section-hours'], BuilderBlockStack::sectionAnchors($blocks));
        $blocks[1]['heading'] = 'Details';
        $blocks = array_reverse($blocks);
        $raw = json_encode($blocks, JSON_THROW_ON_ERROR);
        test_assert_same($blocks, BuilderBlockStack::parse($raw, [], 'https://platform.example.test'));
        test_assert_same([0 => 'section-hours'], BuilderBlockStack::sectionAnchors(BuilderBlockStack::recover($raw) ?? []));
    },
    'Reserved, ambiguous and malformed section names never enter rendered markup' => static function (): void {
        $block = ['type' => 'content', 'heading' => 'Visit', 'anchor' => 'section-hours'];
        $invalid = [[$block, $block], [$block, $block + ['draft_only' => true]], [['type' => 'form', 'anchor' => 'section-test']]];
        foreach ([false, 2, null, [], ['nested'], '', 'contact', 'sc-site-links', 'section-', 'section-a--b', 'section-A',
            'section- a', 'section-a-', 'section-a#b', "section-ok\n", 'section-a" hidden="', 'section-' . str_repeat('a', 49)] as $name) {
            $invalid[] = [['type' => 'content', 'anchor' => $name]];
        }
        foreach ($invalid as $rows) {
            $raw = json_encode($rows, JSON_THROW_ON_ERROR);
            test_assert_throws(static fn () => BuilderBlockStack::parse($raw, [], 'https://platform.example.test'), BuilderPageValidationException::class);
            test_assert_same([], BuilderBlockStack::sectionAnchors($rows));
            $recovered = BuilderBlockStack::recover($raw) ?? [];
            test_assert_same(count($rows) === 2 ? ['section-hours'] : [], array_column($recovered, 'anchor'));
        }
        $valid = 'section-' . str_repeat('a', 48);
        test_assert_same([0 => $valid], BuilderBlockStack::sectionAnchors([['type' => 'cta', 'anchor' => $valid]]));
        test_assert_same([], BuilderBlockStack::sectionAnchors([$block + ['draft_only' => true]]));
        test_assert_same([0 => 'section-hours'], BuilderBlockStack::sectionAnchors(['legacy' => $block, $block]));
    },
    'Page link suggestions follow rendered public content and the checked release path' => static function (): void {
        with_builder_media_fixture(static function ($fixture): void {
            $builder = $fixture->application()->builder();
            $page = static function (int $id, string $slug, array $blocks, array $extra = []): array {
                return ['id' => $id, 'title' => 'Page ' . $id, 'slug' => $slug, 'current_content_json' => json_encode(
                    ['version' => 2, 'sections' => $blocks] + $extra, JSON_THROW_ON_ERROR
                )];
            };
            $hours = ['type' => 'content', 'heading' => 'Open hours', 'anchor' => 'section-hours'];
            $pages = [
                $page(1, '/', [$hours]),
                $page(2, '/current', [$hours]),
                $page(3, '/team', [$hours], ['page_access' => ['mode' => 'members']]),
                $page(4, '/trips/north/', [
                    ['type' => 'hero', 'heading' => '', 'anchor' => 'section-blank'],
                    ['type' => 'hero', 'heading' => '', 'body' => 'Walk the ridge', 'anchor' => 'section-trip'],
                    ['type' => 'pricing', 'heading' => 'Tickets', 'plans' => [], 'anchor' => 'section-prices'],
                    $hours + ['draft_only' => true],
                ]),
                $page(5, '/dining', [$hours]),
                $page(6, '//elsewhere', [$hours]),
                ['id' => 7, 'title' => 'Broken', 'slug' => '/broken', 'current_content_json' => '{'],
                $page(8, '/repeated', [$hours, $hours]),
            ];
            test_assert_same([
                '/' => 'Page 1', '/#section-hours' => 'Page 1 / Open hours',
                '/trips/north/' => 'Page 4', '/trips/north/#section-trip' => 'Page 4 / section-trip',
                '/dining' => 'Page 5', '/dining/#section-hours' => 'Page 5 / Open hours',
                '/repeated' => 'Page 8',
            ], $builder->pageLinkDestinations(['page' => ['id' => '2'], 'website' => ['pages' => $pages]]));
        });
    },
    'Editor suggestions exclude whole pages and their sections without guessing after an unreadable selection' => static function (): void {
        $fixture = new Tests\Support\BuilderPublicationFixture();
        try {
            $builder = $fixture->app->builder();
            $builder->saveDraft(1, 10, 2, [
                'title' => 'Visit', 'slug' => '/visit', 'content_mode' => 'blocks',
                'block_stack_json' => json_encode([['type' => 'content', 'heading' => 'Hours',
                    'body' => 'Please call first.', 'anchor' => 'section-hours']], JSON_THROW_ON_ERROR),
            ], 1);
            $context = $builder->pageForCustomerService(1, 10, 1);
            $offered = ['/visit' => 'Visit', '/visit/#section-hours' => 'Visit / Hours'];
            test_assert_same($offered, $builder->editorLinkOptions($context)['page_destinations']);
            $fixture->publication->save(1, 10, 1, $fixture->revision(), '', [2]);
            test_assert_same(['page_destinations' => [], 'page_link_notice' => 'excluded'], $builder->editorLinkOptions($context));
            $unreadable = ['page_destinations' => [], 'page_link_notice' => 'unavailable'];
            $other = $context;
            $other['service']['customer_id'] = 2;
            test_assert_same($unreadable, $builder->editorLinkOptions($other));
            $other = $context;
            $other['website']['id'] = 99;
            test_assert_same($unreadable, $builder->editorLinkOptions($other));
            $fixture->app->db()->pdo()->exec("UPDATE website_redirect_drafts SET omitted_json='[false]' WHERE website_id=20");
            test_assert_same($unreadable, $builder->editorLinkOptions($context));
            $context['website']['checked_release_binding'] = false;
            test_assert_same($offered, $builder->editorLinkOptions($context)['page_destinations']);
        } finally {
            $fixture->cleanup();
        }
    },
    'Saved section links survive publication and only missing rendered targets appear in link review' => static function (): void {
        with_builder_media_fixture(static function ($fixture): void {
            $builder = $fixture->application()->builder();
            $blocks = [
                ['type' => 'hero', 'heading' => 'The workshop', 'button' => ['label' => 'See rates', 'url' => '#section-rates']],
                ['type' => 'content', 'heading' => 'Rates', 'body' => 'Saturday passes', 'anchor' => 'section-rates'],
                ['type' => 'content', 'heading' => 'Secret', 'anchor' => 'section-secret', 'draft_only' => true],
                ['type' => 'cta', 'heading' => 'More', 'button' => ['label' => 'Next', 'url' => '#section-secret']],
                ['type' => 'form', 'enabled' => true, 'heading' => 'Visit us'],
            ];
            $id = $builder->createPage(1, 10, [
                'title' => 'Workshop', 'slug' => '/workshop', 'content_mode' => 'blocks',
                'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
            ], null);
            $builder->createPage(1, 10, [
                'title' => 'Passes', 'slug' => '/passes', 'content_mode' => 'blocks',
                'block_stack_json' => json_encode([['type' => 'cta', 'heading' => 'Book',
                    'button' => ['label' => 'Passes', 'url' => '/workshop#section-rates']]], JSON_THROW_ON_ERROR),
            ], null);
            $review = $builder->reviewSavedLinks($builder->websiteForCustomerService(1, 10), '');
            $issues = array_filter($review['issues'], static fn (array $issue) => str_contains($issue['destination'], '#section-'));
            test_assert_same(['/workshop#section-secret'], array_column($issues, 'destination'));
            test_assert_same(['Next'], array_column($issues, 'label'));
            $preview = $builder->previewHtml(1, 10, $id);
            $builder->publishWebsite(1, 10, null);
            foreach ([$preview, $fixture->publishedHtml('workshop/index.html')] as $html) {
                test_assert_same(1, substr_count($html, 'id="section-rates" tabindex="-1"'));
                test_assert_same(1, substr_count($html, 'id="contact"'));
                test_assert_true(str_contains($html, 'href="#section-rates"'));
                test_assert_true(!str_contains($html, 'id="section-secret"'));
            }
        });
    },
];
