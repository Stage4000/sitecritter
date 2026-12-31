<?php

declare(strict_types=1);

return [
    'Builder Pages offers a scoped first-page action only when empty' => static function (): void {
        $render = static function (array $pages): string {
            $template = 'customer/builder-index';
            $service = ['id' => 317, 'product_name' => 'Website hosting', 'service_type' => 'website_hosting'];
            $website = [
                'id' => 23, 'service_id' => 317, 'theme_json' => '{"business_name":""}',
                'name' => 'Fixture website', 'publish_status' => 'draft', 'published_at' => null,
                'pages' => $pages, 'theme' => ['business_name' => ''], 'assets' => [], 'import_jobs' => [],
                'recent_submissions' => [[
                    'id' => 18, 'submitted_name' => 'Orchid fixture sender',
                    'page_title' => 'Private inquiry', 'created_at' => '2026-12-12 12:00:00',
                ]],
                'available_templates' => [],
            ];
            $authUser = ['roles' => ['customer']];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/builder-index.php';
            return (string) ob_get_clean();
        };
        $empty = $render([]);
        test_assert_same(1, substr_count($empty, 'data-builder-empty-pages'));
        test_assert_same(1, substr_count($empty, 'data-design-memory='));
        $customerOnly = ['Orchid fixture sender', 'Private inquiry', '/forms/18', '/builder/releases',
            '/builder/blog-layout', '/builder/imports', '/builder/project-preview', '/media"'];
        foreach ($customerOnly as $marker) {
            test_assert_true(str_contains($empty, $marker), $marker);
        }
        $session = $_SESSION ?? [];
        try {
            foreach (['customer_support_session', 'admin_customer_preview'] as $key) {
                $_SESSION = [$key => ['customer_id' => 317]];
                $delegated = $render([]);
                test_assert_true(!str_contains($delegated, 'data-design-memory='));
                test_assert_true(str_contains($delegated, 'Create your first page'));
                test_assert_true(str_contains($delegated, 'signed in directly'));
                foreach ($customerOnly as $marker) {
                    test_assert_true(!str_contains($delegated, $marker), $marker);
                }
            }
        } finally {
            $_SESSION = $session;
        }
        test_assert_true(!str_contains($empty, 'id="builder-page-filter"'));
        test_assert_true(str_contains($empty, 'Start with a homepage'));
        test_assert_true(str_contains($empty, 'Saving does not change the live site.'));
        test_assert_true(str_contains($empty, 'href="/services/317/builder/pages/create#design">Create your first page</a>'));
        test_assert_true(preg_match('~<details class="border rounded bg-body text-body px-3 mt-2">\s*<summary[^>]*>Help: plan your homepage</summary>~', $empty) === 1);
        [$essential, $guide] = explode('Help: plan your homepage', $empty, 2);
        test_assert_true(str_contains($essential, 'Create your first page'));
        test_assert_true(str_contains($essential, 'Saving does not change the live site.'));
        test_assert_true(str_contains($guide, 'src="/assets/sitecritter-guide-mascot.webp" width="48" height="48" alt="" loading="lazy"'));
        test_assert_true(str_contains($guide, 'Set as homepage'));

        $draft = ['id' => 11, 'title' => 'About <Us>', 'slug' => 'about', 'is_homepage' => 0,
            'current_revision_id' => 28, 'published_revision_id' => null,
            'is_published' => 0, 'updated_at' => '2026-12-01 01:02:03'];
        $populated = $render([$draft]);
        test_assert_true(!str_contains($empty, 'name="replace_drafts"'));
        test_assert_same(1, preg_match('/name="replace_drafts" value="([a-f0-9]{64})"/', $populated, $confirmation));
        test_assert_true(str_contains($render([$draft]), $confirmation[0]));
        $draft['current_revision_id']++;
        $changed = $render([$draft]);
        test_assert_true(str_contains($changed, 'name="replace_drafts"'));
        test_assert_true(!str_contains($changed, $confirmation[0]));
        test_assert_true(!str_contains($populated, 'data-builder-empty-pages'));
        test_assert_true(!str_contains($populated, 'data-design-memory='));
        test_assert_true(str_contains($populated, 'id="builder-page-filter"'));
        test_assert_true(!str_contains($populated, 'Help: plan your homepage'));
        test_assert_true(str_contains($populated, 'About &lt;Us&gt;'));
        test_assert_true(str_contains($populated, 'href="/services/317/builder/pages/11" aria-label="Edit page About &lt;Us&gt;">Edit</a>'));
    },
];
