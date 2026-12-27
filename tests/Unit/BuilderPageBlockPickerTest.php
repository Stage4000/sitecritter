<?php

declare(strict_types=1);

return [
    'Page block picker exposes only source coordinates from eligible pages on the same site' => static function (): void {
        $render = static function (array $pages, bool $sectionLibraryAllowed = true, ?array $access_policy = null, array $authUser = ['id' => 7]): string {
            $service = ['id' => 10, 'customer_id' => 1];
            $website = ['id' => 20, 'pages' => $pages];
            $page = ['id' => 1];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/partials/builder-canvas-selection-list.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $schema = ['version' => 2, 'theme' => [], 'sections' => [[
            'type' => 'hero', 'heading' => 'Source content', 'image_url' => '/uploads/service-10/photo.webp',
        ]]];
        $source = [
            'website_id' => 20, 'id' => 2, 'current_revision_id' => 91, 'slug' => '/visits',
            'title' => 'Hours & "visits" <img>', 'current_content_json' => json_encode($schema),
        ];
        $invalid = [
            ['id' => 1], ['website_id' => 21], ['website_id' => null], ['current_revision_id' => null],
            ['slug' => 'https://example.com'], ['current_content_json' => '{'],
            ['current_content_json' => json_encode(['page_access' => ['visibility' => 'members']] + $schema)],
            ['current_content_json' => json_encode(['sections' => []] + $schema)],
        ];
        $excluded = array_map(static fn (array $change): array => $change + $source, $invalid);
        foreach ([
            $render($excluded),
            $render([$source], false),
            $render([$source], true, ['visibility' => 'members']),
            $render([$source], authUser: ['roles' => ['customer']]),
        ] as $empty) {
            test_assert_true(!str_contains($empty, 'data-copy-page-blocks'));
            test_assert_true(!str_contains($empty, 'data-source-picker'));
            test_assert_true(str_contains($empty, 'data-select-many'));
        }

        foreach ([$render([$source], false), $render([], true, ['visibility' => 'members']), $render([], authUser: [])] as $restricted) {
            test_assert_true(!str_contains($restricted, 'data-selection-view="saved"'));
            test_assert_true(!str_contains($restricted, 'data-saved-manage'));
        }
        $firstPage = $render([]);
        test_assert_true(str_contains($firstPage, 'data-selection-view="saved"'));
        test_assert_true(str_contains($firstPage, 'href="/services/10/builder/sections"'));
        test_assert_true(!str_contains($firstPage, 'data-selection-view="pages"'));
        $html = $render([...$excluded, $source]);
        test_assert_true(str_contains($html, 'data-identity="7:1:10:20"'));
        test_assert_same(1, substr_count($html, 'data-revision='));
        test_assert_true(str_contains($html, 'value="2" data-revision="91" data-path="/visits"'));
        test_assert_true(str_contains($html, 'Hours &amp; &quot;visits&quot; &lt;img&gt;'));
        test_assert_true(!str_contains($html, 'Source content'));
        test_assert_true(!str_contains($html, '/uploads/'));
    },
];
