<?php

declare(strict_types=1);

use App\Services\ForumReplyModeration;
use App\Services\ForumReplyService;

require_once __DIR__ . '/ForumWorkspaceTest.php';

return [
    'Private reply visibility filters preserve scoped pagination and redact hidden text' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $pdo = $app->db()->pdo();
        forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1, 10, 1, null, null, 'General', '');
        $app->forumThreads()->create(1, 10, 1, 1, 1, 'Welcome', 'Opening', str_repeat('a', 32));
        $replies = new ForumReplyService($app);
        for ($i = 1; $i <= 27; $i++) {
            $replies->add(1, 10, 1, 1, 1, 1, 'Message ' . $i, str_pad(dechex($i), 32, '0', STR_PAD_LEFT));
        }
        $moderation = new ForumReplyModeration($app);
        $moderation->decide(1, 10, 1, 1, 1, 0, 1, 1, true, 'Hidden for review');
        $moderation->decide(1, 10, 1, 1, 27, 0, 1, 1, true, 'Hidden for review');
        $all = $replies->listing(1, 10, 1);
        test_assert_count(25, $all['replies']);
        test_assert_same(3, $all['nextBefore']);
        $visible = $replies->listing(1, 10, 1, null, 'visible');
        test_assert_count(25, $visible['replies']);
        test_assert_same(null, $visible['nextBefore']);
        test_assert_same(26, $visible['replies'][0]['id']);
        $hidden = $replies->listing(1, 10, 1, null, 'hidden');
        test_assert_same([27, 1], array_column($hidden['replies'], 'id'));
        test_assert_same(['', ''], array_column($hidden['replies'], 'body_text'));
        test_assert_same([1], array_column($replies->listing(1, 10, 1, 27, 'hidden')['replies'], 'id'));
        test_assert_same([], $replies->listing(1, 10, 1, 1, 'hidden')['replies']);
        test_assert_throws(fn () => $replies->listing(1, 10, 1, null, 'unknown'), DomainException::class);
        test_assert_throws(fn () => $replies->listing(2, 10, 1, null, 'hidden'), DomainException::class);
    },
    'Private reply filter links stay scoped and invalid query values fail closed' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $pdo = $app->db()->pdo();
        forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1, 10, 1, null, null, 'General', '');
        $app->forumThreads()->create(1, 10, 1, 1, 1, 'Welcome', 'Opening', str_repeat('a', 32));
        $replies = new ForumReplyService($app);
        $replies->add(1, 10, 1, 1, 1, 1, 'Private evidence', str_repeat('b', 32));
        (new ForumReplyModeration($app))->decide(1, 10, 1, 1, 1, 0, 1, 1, true, 'Hide');
        $send = forum_fixture_dispatch($app);
        [$status, $headers, $body] = $send('GET', '/services/10/forum/threads/1/replies', [], ['visibility' => 'hidden']);
        test_assert_same(200, $status);
        test_assert_same('private, no-store', $headers['Cache-Control']);
        test_assert_true(str_contains($body, 'aria-label="Reply visibility"'));
        test_assert_true(str_contains($body, 'href="/services/10/forum/threads/1/replies?visibility=hidden" aria-current="page"'));
        test_assert_true(str_contains($body, 'Hidden reply. The saved text is retained'));
        test_assert_true(!str_contains($body, 'Private evidence'));
        [$status, , $olderBody] = $send('GET', '/services/10/forum/threads/1/replies', [], ['visibility' => 'hidden', 'before' => '1']);
        test_assert_same(200, $status);
        test_assert_true(str_contains($olderBody, 'No older replies in this view.'));
        test_assert_true(str_contains($olderBody, 'href="/services/10/forum/threads/1/replies?visibility=hidden">Newest replies</a>'));
        test_assert_same(404, $send('GET', '/services/10/forum/threads/1/replies', [], ['visibility' => 'other'])[0]);
        test_assert_same(404, $send('GET', '/services/10/forum/threads/1/replies', [], ['visibility' => ['hidden']])[0]);
        test_assert_same(404, $send('GET', '/services/11/forum/threads/1/replies', [], ['visibility' => 'hidden'])[0]);
    },
];
