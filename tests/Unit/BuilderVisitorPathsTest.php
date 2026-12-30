<?php

declare(strict_types=1);

use App\Services\BuilderDefaultHeader;
use App\Services\BuilderLinkReview;
use App\Services\BuilderVisitorPaths;
use App\View\BuilderVisitorPathsView;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

$pageRow = static fn (int $id, string $path, string $schema = '{}'): array => [
    'id' => $id, 'title' => 'Page <' . $id . '>', 'slug' => $path,
    'current_revision_id' => $id + 100, 'current_content_json' => $schema,
];

return [
    'Original header groups only eligible labels and marks the exact saved or catalog destination' => static function () use ($pageRow): void {
        $rows = [
            $pageRow(1, '/'), $pageRow(2, '/tour/'), $pageRow(3, '/off', '{"hide_from_navigation":true}'),
            $pageRow(4, '//example.org'), $pageRow(5, '/news?secret'), [], false,
        ];
        $render = static fn (array $list): string => BuilderDefaultHeader::html('A < B & C', $list, ['slug' => '/tour'], 'es', '');
        $pair = $render($rows);
        test_assert_true(str_contains($pair, 'A &lt; B &amp; C'));
        test_assert_true(str_contains($pair, 'href="/tour/" aria-current="page">Page &lt;2&gt;'));
        test_assert_same(1, substr_count($pair, 'aria-current'));
        foreach (['<summary', '/off', 'example.org', 'secret', 'Page <'] as $excluded) {
            test_assert_true(!str_contains($pair, $excluded));
        }
        $rows[] = $pageRow(6, '/visit');
        $larger = $render($rows);
        test_assert_true(str_contains($larger, '<summary aria-controls="sc-site-links">Menú</summary>'));
        test_assert_true(!str_contains($larger, 'sc-directory'));
        test_assert_same(1, substr_count($larger, 'href="/tour/"'));
        $rows[1]['title'] = str_repeat('工', 60);
        test_assert_true(str_contains($render($rows), 'sc-directory'));
        test_assert_true(!str_contains($render([]), '<details'));

        $catalog = BuilderDefaultHeader::html('Sample', [
            ['title' => 'Start', 'previewPageId' => 1],
            ['title' => 'Visit', 'previewPageId' => 2],
            ['title' => 'Other', 'previewPageId' => 3],
            ['title' => 'Unexpected', 'previewPageId' => '2', 'slug' => '/tour'],
        ], ['id' => 2, 'slug' => '/'], 'zh-Hant', '/templates/5/preview');
        test_assert_true(str_contains($catalog, '>選單</summary>'));
        test_assert_true(str_contains($catalog, 'href="/templates/5/preview?page=2" aria-current="page">Visit'));
        test_assert_same(4, substr_count($catalog, 'href="/templates/5/preview'));
        test_assert_true(!str_contains($catalog, 'Unexpected') && !str_contains($catalog, '/tour'));
    },

    'Visitor paths follow the shortest valid route and ignore loops, stores, members and off-site URLs' => static function () use ($pageRow): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $review = new BuilderLinkReview($fixture->application()->managedContentPaths());
            $pages = [
                $pageRow(1, '/'), $pageRow(2, '/visit'), $pageRow(3, '/visit/hours'),
                $pageRow(4, '/summer'), $pageRow(5, '/private-dining'), $pageRow(6, '/thanks'),
                $pageRow(7, '/member-secret', '{"page_access":{"mode":"members","offer_id":7,"offer_revision":3,"visitor_copy":"Private"}}'),
                $pageRow(8, '/unreadable', '{'),
            ];
            $render = static fn (array $page): string => match ($page['id']) {
                1 => '<a href="/visit">Visit</a><a href="/old">New page</a><a href="https://other.invalid/private-dining">Offsite</a>'
                    . '<a href="/thanks">Store route</a>',
                2 => '<a href="hours">Hours</a><a href="/summer">Summer</a>',
                3 => '<a href="https://site.example:443/summer?private_parameter=1#rates">Rate</a>',
                4 => '<p id="rates">Summer</p><a href="/">Return</a>',
                5 => '<a href="/thanks">Thanks</a>',
                6 => '<a href="/private-dining">Loop</a>',
                default => throw new LogicException('Unexpected private page.'),
            };
            $result = $review->review(10, $pages, ['site.example'], '/old -> /summer', $render,
                static fn (string $href): ?bool => $href === '/thanks' ? true : null);
            test_assert_same(6, $result['scanned_pages']);
            test_assert_same(BuilderLinkReview::REDIRECT_ADVICE, $result['issues'][0]['reason']);
            $paths = $result['paths'];
            test_assert_true($paths instanceof BuilderVisitorPaths);
            test_assert_same([0, 1, 2, 1, null, null], array_column($paths->pages, 'distance'));
            test_assert_same('/visit', $paths->pages['/visit/hours']['from']);
            test_assert_same('/', $paths->pages['/summer']['from']);
            $revisions = array_combine(range(1, 6), range(101, 106));
            $bindings = [];
            foreach ($paths->pages as $path => $entry) {
                $bindings[$entry['id']] = ['path' => $path === '/' ? '/' : $path . '/', 'revision' => $entry['revision']];
            }
            $view = static fn (int $service, array $versions, ?array $manifest): string =>
                BuilderVisitorPathsView::render($paths, $service, $versions, $manifest);
            $html = $view(10, $revisions, $bindings);
            test_assert_true(str_contains($html, 'Page &lt;5&gt;'));
            test_assert_true(str_contains($html, '2 pages without a path'));
            test_assert_same(2, substr_count($html, '#builder-page-hide-navigation'));
            foreach (['Page <5>', 'private_parameter', 'member-secret', 'unreadable', 'other.invalid'] as $excluded) {
                test_assert_true(!str_contains($html, $excluded));
            }
            test_assert_same('', $view(11, $revisions, null));
            test_assert_same('', $view(10, [6 => 999] + $revisions, null));
            test_assert_same('', $view(10, $revisions, array_slice($bindings, 0, -1, true)));
            $bindings[2]['path'] = '/different';
            test_assert_same('', $view(10, $revisions, $bindings));
        } finally {
            $fixture->cleanup();
        }
    },

    'Missing, invalid, ambiguous or incomplete link evidence cannot produce visitor path advice' => static function () use ($pageRow): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $review = new BuilderLinkReview($fixture->application()->managedContentPaths());
            $run = static fn (array $pages, string $html = '<p>Public</p>', string $rules = ''): array =>
                $review->review(10, $pages, [], $rules, static fn (): string => $html);
            $home = $pageRow(1, '/');
            $work = $pageRow(2, '/work');
            foreach ([
                $run([$work]), $run([$home]), $run([$home, $work, $work]),
                $run([$home, ['current_revision_id' => null] + $work]),
                $run([$home, ['id' => 1] + $work]),
                $run([$home, $work], '<a href="/work#missing">Link</a>'),
                $run([$home, $work], '<a href="/nowhere">Link</a>'),
                $run([$home, $work], '<p>Public</p>', '/invalid -> /missing'),
            ] as $report) {
                test_assert_same(null, $report['paths']);
            }
            $many = [$home];
            for ($id = 2; $id <= BuilderLinkReview::MAX_PAGES + 1; $id++) {
                $many[] = $pageRow($id, '/page-' . $id);
            }
            $report = $run($many);
            test_assert_same(false, $report['complete']);
            test_assert_same(null, $report['paths']);
        } finally {
            $fixture->cleanup();
        }
    },
];
