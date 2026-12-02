<?php

declare(strict_types=1);

use App\Services\ForumThreadRenderer;

return [
    'Forum thread component is deterministic plain text with private website links' => static function (): void {
        $renderer = new ForumThreadRenderer();
        $thread = ['id' => 3, 'title' => '<script>" &', 'locked' => false,
            'category' => ['id' => 7, 'name' => '<img src=x>', 'archived' => false]];
        $html = $renderer->render(10, $thread);
        test_assert_same($html, $renderer->render(10, $thread));
        foreach (['data-forum-component="thread-v1"', '&lt;script&gt;&quot; &amp;', '&lt;img src=x&gt;',
            'href="/services/10/forum/threads/3"', 'href="/services/10/forum/threads?category=7"', '>Unlocked</span>'] as $text) {
            test_assert_true(str_contains($html, $text));
        }
        foreach (['<script>', '<img', '<form', 'style=', 'Archived category'] as $text) {
            test_assert_true(!str_contains($html, $text));
        }
        test_assert_true(str_contains($renderer->render(11, $thread), '/services/11/forum/threads/3'));
    },
    'Forum result title carries list context while category links and sample anchors remain scoped' => static function (): void {
        $renderer = new ForumThreadRenderer();
        $thread = ['id' => 3, 'title' => 'Result', 'locked' => false,
            'category' => ['id' => 7, 'name' => 'Questions', 'archived' => false]];
        $search = '50% & Café';
        $result = $renderer->render(10, $thread, titleSearch: $search, cursor: 99, fromAllThreads: true);
        test_assert_true(str_contains($result, 'href="/services/10/forum/threads?category=7&amp;q=50%25%20%26%20Caf%C3%A9"'));
        test_assert_true(str_contains($result, 'href="/services/10/forum/threads/3?from=all&amp;q=50%25%20%26%20Caf%C3%A9&amp;before=99"'));
        test_assert_same(1, substr_count($result, 'before='));
        $categoryResult = $renderer->render(10, $thread, cursor: 99);
        test_assert_true(str_contains($categoryResult, 'href="/services/10/forum/threads/3?from=category&amp;before=99"'));
        $preview = $renderer->render(10, $thread, true, $search, 99, true);
        test_assert_true(str_contains($preview, 'href="#sample-category"'));
        test_assert_true(str_contains($preview, 'href="#sample-thread"'));
        test_assert_true(!str_contains($preview, 'q=') && !str_contains($preview, 'before=') && !str_contains($preview, 'from='));
    },
    'Thread lock and archived category are independent explicit states with safe identifiers' => static function (): void {
        $renderer = new ForumThreadRenderer();
        $thread = ['id' => 3, 'title' => 'Discussion', 'locked' => true,
            'category' => ['id' => 7, 'name' => 'Questions', 'archived' => true]];
        $html = $renderer->render(10, $thread);
        test_assert_true(str_contains($html, '>Locked</span>'));
        test_assert_true(str_contains($html, 'Archived category. Threads remain readable;'));
        test_assert_true(str_contains($html, 'move this thread to an active category to edit it.'));
        test_assert_throws(static fn () => $renderer->render(0, $thread), InvalidArgumentException::class);
        $thread['id'] = 0;
        test_assert_throws(static fn () => $renderer->render(10, $thread), InvalidArgumentException::class);
        $thread['id'] = 3; $thread['category']['id'] = 0;
        test_assert_throws(static fn () => $renderer->render(10, $thread), InvalidArgumentException::class);
    },
];
