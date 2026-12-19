<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageValidationException;

require_once dirname(__DIR__) . '/Support/BuilderMediaFixture.php';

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
