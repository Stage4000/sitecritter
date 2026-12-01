<?php

declare(strict_types=1);

return [
    'Private blog preview gives an empty topic a same-site way back to article editing' => static function (): void {
        $render = static function (?string $topic, ?int $before): string {
            $service = ['id' => 317, 'service_type' => 'website_hosting'];
            $website = ['name' => 'Fixture website'];
            $blogLayout = ['layout' => 'reading', 'showDetails' => true];
            $articles = [];
            $nextBefore = null;
            $canEdit = true;
            $workspaceSection = 'articles';
            $authUser = ['roles' => ['customer']];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/blog-index-preview.php';
            return (string) ob_get_clean();
        };
        $topic = $render('News <updates>', null);
        test_assert_true(str_contains($topic, 'News &lt;updates&gt; archive preview'));
        test_assert_true(str_contains($topic, 'Private preview.'));
        test_assert_true(str_contains($topic, 'This does not publish the article.'));
        test_assert_true(str_contains($topic, 'href="/services/317/articles">Manage articles</a>'));
        test_assert_true(str_contains($topic, 'href="/services/317/builder/blog-layout/preview">All drafts</a>'));
        test_assert_true(!str_contains($topic, '<article'));
        $allDrafts = $render(null, null);
        test_assert_true(str_contains($allDrafts, 'Write an article'));
        test_assert_true(!str_contains($allDrafts, 'Manage articles'));
        $older = $render('News', 4);
        test_assert_true(str_contains($older, 'No older drafts.'));
        test_assert_true(!str_contains($older, 'Manage articles'));
    },
];
