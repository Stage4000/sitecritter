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
    'Visual release controls require a checked candidate and a direct customer session' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        $session = $_SESSION ?? [];
        try {
            $key = \App\Services\CustomerSupportGrants::SESSION_KEY;
            unset($_SESSION[$key]);
            $review = $fixture->publication->review(1, 10);
            $customer = ['roles' => ['customer']];
            $render = static fn (array $context, array $actor, ?array $submitted = null): string =>
                BuilderPublicationView::body($context, $actor, null, null, $submitted);
            $html = $render($review, $customer);
            test_assert_true(str_contains($html, 'data-preview-candidate="' . $review['candidate']['id'] . '"'));
            test_assert_same(2, substr_count($html, 'data-release-page="'));
            test_assert_true(str_contains($html, 'data-release-views role="group" aria-label="Saved page view" hidden'));
            test_assert_true(!str_contains($html, 'srcdoc='));

            $listOnly = static function (string $html): void {
                test_assert_true(!str_contains($html, 'data-preview-candidate="'));
                test_assert_true(!str_contains($html, 'builder-release-pages.js'));
                test_assert_true(!str_contains($html, 'data-release-page="'));
                test_assert_true(str_contains($html, 'id="release-page-list"'));
            };
            foreach (['support', 'admin', 'support_agent'] as $role) {
                $listOnly($render($review, ['roles' => ['customer', $role]]));
            }
            $listOnly($render($review, $customer + ['support_mode' => 'admin_switch']));
            $listOnly($render($review, $customer, ['rules' => '/unsaved -> /', 'omitted' => []]));
            $listOnly($render(['candidate' => null] + $review, $customer));
            foreach (['status' => 'suspended', 'parent_hold_service_id' => 99] as $field => $value) {
                $held = $review;
                $held['service'][$field] = $value;
                $listOnly($render($held, $customer));
            }
            $_SESSION[$key] = [];
            $listOnly($render($review, $customer));
        } finally {
            $_SESSION = $session;
            $fixture->cleanup();
        }
    },
    'Selection receipt requires the confirmed release to match both the selection and latest saved candidate' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $confirmed = $fixture->publish();
            $review = $fixture->publication->review(1, 10);
            $receipt = static fn (array $context): bool => str_contains(
                BuilderPublicationView::body($context, null, null, null, null),
                '<span role="status">Checked release selected</span>'
            );
            test_assert_true(!$receipt($review));
            test_assert_true(!$receipt(['confirmed_candidate' => str_repeat('f', 64)] + $review));
            $review['confirmed_candidate'] = $confirmed;
            test_assert_true($receipt($review));
            test_assert_true(!$receipt(['selected_error' => 'Selection unavailable'] + $review));
            $fixture->rename('/visit');
            $updated = $fixture->publication->review(1, 10);
            test_assert_true(!$receipt(['confirmed_candidate' => $confirmed] + $updated));
            test_assert_true(!$receipt(['confirmed_candidate' => $updated['candidate']['id']] + $updated));
        } finally {
            $fixture->cleanup();
        }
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
