<?php

declare(strict_types=1);

use App\Services\ForumCategoryRenderer;

return [
    'Forum category component escapes content and fixes links to the selected private workspace' => static function (): void {
        $renderer = new ForumCategoryRenderer();
        $category = ['id' => 7, 'name' => '<script>" &', 'description' => "One\n<img src=x onerror=alert(1)>", 'archived' => false, 'revision' => 2];
        $html = $renderer->render(10, $category);
        test_assert_same($html, $renderer->render(10, $category));
        test_assert_true(str_contains($html, 'data-forum-component="category-v1"'));
        test_assert_true(str_contains($html, '&lt;script&gt;&quot; &amp;'));
        test_assert_true(str_contains($html, "One\n&lt;img"));
        test_assert_true(!str_contains($html, '<script>') && !str_contains($html, '<img'));
        test_assert_true(str_contains($html, 'href="/services/10/forum/threads?category=7"'));
        test_assert_true(str_contains($html, 'href="/services/10/forum/categories/7"'));
        test_assert_true(!str_contains($html, '<form') && !str_contains($html, 'style='));
        test_assert_true(str_contains($renderer->render(11, $category), '/services/11/forum/'));
    },
    'Forum category component distinguishes archive state without relying on color' => static function (): void {
        $renderer = new ForumCategoryRenderer();
        $category = ['id' => 7, 'name' => 'Questions', 'description' => '', 'archived' => false, 'revision' => 2];
        $active = $renderer->render(10, $category);
        test_assert_true(str_contains($active, '>Active</span>'));
        test_assert_true(!str_contains($active, 'forum-category__description'));
        $category['archived'] = true;
        $archived = $renderer->render(10, $category);
        test_assert_true(str_contains($archived, '>Archived</span>'));
        test_assert_true(str_contains($archived, 'Threads remain readable.'));
        test_assert_true(str_contains($archived, '>View threads</a>'));
        test_assert_throws(static fn () => $renderer->render(0, $category), InvalidArgumentException::class);
        $category['id'] = 0;
        test_assert_throws(static fn () => $renderer->render(10, $category), InvalidArgumentException::class);
    },
];
