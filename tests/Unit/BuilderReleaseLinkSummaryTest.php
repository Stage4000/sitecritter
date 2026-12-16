<?php

declare(strict_types=1);

return [
    'Checked release view distinguishes no pages, clean results, incomplete review and release errors' => static function (): void {
        $render = static function (?array $report, ?string $release_error = null, array $pages = []): string {
            $service = ['id' => 317, 'service_type' => 'website_hosting'];
            $website = ['name' => 'Fixture', 'pages' => $pages];
            $authUser = ['roles' => ['customer']];
            $redirect_state = ['revision' => 1, 'selected_release_id' => null, 'omitted_json' => '[]', 'rules_text' => ''];
            $publication_error = $publication_notice = null;
            $suggestions = $releases = [];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/builder-publication.php';
            return (string) ob_get_clean();
        };
        $base = ['complete' => true, 'errors' => [], 'issues' => []];
        $zero = $render($base + ['scanned_pages' => 0]);
        test_assert_same(1, substr_count($zero, 'href="#saved-link-checks"'));
        test_assert_same(1, substr_count($zero, 'id="saved-link-checks" tabindex="-1"'));
        test_assert_true(str_contains($zero, 'No pages were checked.'));
        test_assert_true(str_contains($zero, 'href="/services/317/builder">Open this site’s Builder</a>'));
        test_assert_true(!str_contains($zero, 'No link issues found'));
        $zeroWithError = $render($base + ['scanned_pages' => 0], 'A release needs a public page.');
        test_assert_true(str_contains($zeroWithError, 'No pages were checked.'));
        test_assert_true(!str_contains($zeroWithError, 'No link issues found'));
        $checked = $render($base + ['scanned_pages' => 1]);
        test_assert_true(str_contains($checked, 'No link issues found on the 1 saved page checked. This is not a check of the live site.'));
        $incomplete = $render(['complete' => false] + $base + ['scanned_pages' => 2]);
        test_assert_true(str_contains($incomplete, 'The link check did not finish.'));
        test_assert_true(!str_contains($incomplete, 'No link issues found'));
        $error = $render($base + ['scanned_pages' => 2], 'Fixture <failure>');
        test_assert_true(str_contains($error, 'Fixture &lt;failure&gt;'));
        test_assert_true(!str_contains($error, 'No link issues found'));
        test_assert_true(!str_contains($render(null), 'No link issues found'));
        $issues = [
            ['page_id' => 45, 'page_title' => 'Services & <help>', 'path' => '/services', 'destination' => '/old-a', 'reason' => 'Page removed.', 'repair' => 'Choose a current page.'],
            ['page_id' => 46, 'page_title' => 'Services & <help>', 'path' => '/team/services', 'destination' => '/old-b', 'reason' => 'Path moved.', 'repair' => 'Update the link target.'],
        ];
        $checks = $render(['issues' => $issues, 'scanned_pages' => 2] + $base);
        test_assert_same(2, substr_count($checks, '<li class="release-link-group"'));
        test_assert_true(str_contains($checks, 'href="/services/317/builder/pages/45">'));
        test_assert_true(str_contains($checks, 'Services &amp; &lt;help&gt; (/services) in a new tab'));
        test_assert_true(str_contains($checks, 'href="/services/317/builder/pages/46">'));
        test_assert_true(str_contains($checks, 'Services &amp; &lt;help&gt; (/team/services) in a new tab'));
        test_assert_true(str_contains($checks, '/old-b</code>'));
        test_assert_true(str_contains($checks, 'Path moved. Update the link target.'));
        test_assert_true(!str_contains($checks, 'No link issues found'));
        test_assert_true(!str_contains($checks, '<help>'));

        $sharedIssues = [$issues[0], array_replace($issues[1], ['destination' => '/old-a'])];
        $shared = $render(['issues' => $sharedIssues, 'scanned_pages' => 2] + $base);
        test_assert_same(1, substr_count($shared, '<li class="release-link-group"'));
        test_assert_same(1, substr_count($shared, '<code>/old-a</code>'));
        test_assert_true(preg_match('/1 destination across\s+2 saved pages/', $shared) === 1);
        test_assert_same(1, substr_count($shared, 'href="/services/317/builder/pages/45">'));
        test_assert_same(1, substr_count($shared, 'href="/services/317/builder/pages/46">'));

        $groupedBlocks = [
            $sharedIssues[0] + ['block' => 3, 'label' => 'Find a workshop'],
            $sharedIssues[1] + ['block' => 2, 'label' => 'Book a place'],
        ];
        $pages = [
            ['id' => 45, 'title' => 'Services', 'slug' => '/services', 'current_revision_id' => 52],
            ['id' => 46, 'title' => 'Team services', 'slug' => '/team/services', 'current_revision_id' => 67],
        ];
        $withBlocks = $render(['issues' => $groupedBlocks] + $base, null, $pages);
        test_assert_same(1, substr_count($withBlocks, '<li class="release-link-group"'));
        test_assert_same(1, substr_count($withBlocks, 'href="/services/317/builder/pages/45#design-3-link-52">'));
        test_assert_same(1, substr_count($withBlocks, 'href="/services/317/builder/pages/46#design-2-link-67">'));
        $groupedBlocks[1]['block'] = 31;
        $withFallback = $render(['issues' => $groupedBlocks] + $base, null, $pages);
        test_assert_same(1, substr_count($withFallback, 'href="/services/317/builder/pages/46">'));
        test_assert_true(!str_contains($withFallback, '#design-31-link-'));
    },
];
