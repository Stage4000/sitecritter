<?php

declare(strict_types=1);

use App\View\BuilderPublicationView;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Review starts at page creation and never presents missing checks as a comparison' => static function (): void {
        $context = [
            'service' => ['id' => 73],
            'website' => ['name' => 'New site', 'pages' => []],
            'redirect_state' => ['revision' => 0, 'rules_text' => '', 'omitted_json' => '[]'],
        ];
        $empty = BuilderPublicationView::body($context, null, null, null, null);
        test_assert_true(str_contains($empty, 'href="/services/73/builder/pages/create#design">Create your first page'));
        test_assert_true(!str_contains($empty, 'Checked release contents'));
        test_assert_true(!str_contains($empty, 'value="publish"'));

        $context['website']['pages'][] = ['id' => 4, 'slug' => '/', 'title' => 'Home'];
        $context['redirect_state']['selected_release_id'] = str_repeat('a', 64);
        $context['selected_error'] = 'Verification failed.';
        $failed = BuilderPublicationView::body($context, null, null, null, null);
        test_assert_true(str_contains($failed, 'href="#release-history">See recovery options'));
        test_assert_true(!str_contains($failed, 'Ready for your review'));
        test_assert_true(!str_contains($failed, 'Page changes vs. selection'));
        test_assert_true(!str_contains($failed, 'value="publish"'));
    },
    'Previous addresses use both releases and distinguish a lost route from a changed destination' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $publication = $fixture->publication;
            $publication->save(1, 10, 1, $fixture->revision(), '/archive -> /contact', []);
            $selected = $fixture->publish();
            $render = static fn (array $review): string => BuilderPublicationView::body($review, null, null, null, null);
            test_assert_true(!str_contains($render($publication->review(1, 10)), 'id="release-addresses"'));

            $publication->save(1, 10, 1, $fixture->revision(), '/archive -> /', []);
            $fixture->rename('/visit');
            $review = $publication->review(1, 10);
            $html = $render($review);
            test_assert_true(str_contains($html, '1 previous address has no destination'));
            test_assert_true(str_contains($html, 'Previously redirected to <code>/contact/</code>'));
            test_assert_true(str_contains($html, 'Redirects to <code>/</code>'));
            test_assert_true(str_contains($html, 'name="stage_move"'));

            $otherOrigin = $review;
            $otherOrigin['selected_routing']['origin'] = 'https://previous.example.invalid';
            test_assert_true(str_contains($render($otherOrigin), 'The website address will change'));
            test_assert_true(!str_contains($render($otherOrigin), 'name="stage_move"'));

            $unchecked = $review;
            $unchecked['candidate'] = null;
            test_assert_true(!str_contains($render($unchecked), 'id="release-addresses"'));
            test_assert_true(!str_contains($render($unchecked), 'value="publish"'));

            $publication->save(1, 10, 1, $fixture->revision(), '', [$fixture->source->contactPageId]);
            $excluded = $render($publication->review(1, 10));
            test_assert_true(str_contains($excluded, '2 previous addresses have no destination'));
            test_assert_true(!str_contains($excluded, 'name="stage_move"'));
            test_assert_same($selected, $publication->context(1, 10)['redirect_state']['selected_release_id']);
        } finally {
            $fixture->cleanup();
        }
    },
    'Invalid retained redirects cannot silently select a different saved draft' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $review = $fixture->publication->review(1, 10);
            $invalid = ['revision' => $fixture->revision(), 'rules' => '</textarea><em>invalid</em>', 'omitted' => []];
            $html = BuilderPublicationView::body($review, null, 'Review your redirect.', null, $invalid);
            test_assert_true(str_contains($html, '&lt;/textarea&gt;&lt;em&gt;invalid&lt;/em&gt;'));
            test_assert_true(str_contains($html, 'Save redirect draft'));
            test_assert_true(str_contains($html, 'Discard my edits and reload'));
            test_assert_true(!str_contains($html, 'name="candidate"'));
            test_assert_true(!str_contains($html, 'href="#checked-release-confirmation"'));
        } finally {
            $fixture->cleanup();
        }
    },
];
