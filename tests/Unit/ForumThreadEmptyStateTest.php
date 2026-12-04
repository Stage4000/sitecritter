<?php

declare(strict_types=1);

return [
    'empty forum thread list offers immediate same-site create links only for active categories' => static function (): void {
        $render = static function (?array $category, ?int $before, array $threadCategoryLinks): string {
            $service = ['id' => 23, 'service_type' => 'website_hosting'];
            $website = ['name' => 'Synthetic website'];
            $canEdit = true;
            $authUser = ['id'=>1, 'roles'=>['customer']];
            $workspaceSection = 'forum';
            $threads = [];
            $nextBefore = null;
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/forum-threads.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $active = ['id' => 8, 'name' => 'Ideas <and> feedback', 'archived' => false];
        $archived = ['id' => 9, 'name' => 'Old', 'archived' => true];
        $html = $render(null, null, [$active, $archived]);
        test_assert_true(str_contains($html, 'href="/services/23/forum/categories/8/threads/new">Start in Ideas &lt;and&gt; feedback'));
        test_assert_true(!str_contains($html, '/categories/9/threads/new'));
        test_assert_true(str_contains($html, 'href="/services/23/forum">Manage categories'));
        test_assert_true(str_contains($html, 'Read and organize private discussions for this website.'));

        $none = $render(null, null, [$archived]);
        test_assert_true(str_contains($none, 'Open Categories to find an active category'));
        test_assert_true(!str_contains($none, '/threads/new'));

        $older = $render(null, 51, [$active]);
        test_assert_true(str_contains($older, 'No older threads'));
        test_assert_true(str_contains($older, 'Newest threads'));
        test_assert_true(!str_contains($older, '/threads/new'));

        $onlyActive = $render($active, null, [$active, $archived]);
        test_assert_same(1, substr_count($onlyActive, '/categories/8/threads/new'));
        $onlyArchived = $render($archived, null, [$active, $archived]);
        test_assert_true(str_contains($onlyArchived, 'This category is archived.'));
        test_assert_true(!str_contains($onlyArchived, '/threads/new'));
    },
    'invalid forum searches omit thread listings, pagination and empty-state prompts' => static function (): void {
        $service = ['id' => 23, 'service_type' => 'website_hosting'];
        $website = ['name' => 'Synthetic website'];
        $canEdit = true;
        $authUser = ['id'=>1, 'roles'=>['customer']];
        $workspaceSection = 'forum';
        $category = null;
        $threads = [];
        $before = null;
        $nextBefore = 51;
        $threadSearchInvalid = true;
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/forum-threads.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_true(str_contains($html, 'aria-invalid="true" aria-describedby="forum-search-error"'));
        test_assert_true(str_contains($html, 'id="forum-search-error" role="alert"'));
        test_assert_true(str_contains($html, 'href="/services/23/forum/threads">Clear search'));
        test_assert_true(!str_contains($html, 'No threads yet'));
        test_assert_true(!str_contains($html, 'No matching threads'));
        test_assert_true(!str_contains($html, 'Older threads'));
    },
];
