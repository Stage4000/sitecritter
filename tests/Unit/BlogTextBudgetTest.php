<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogDraftInlineFixture.php';
return [
    'authoritative Article byte boundaries remain enforced when client feedback is bypassed' => static function (): void {
        [$fixture,$app,$db]=blog_inline_fixture();
        try {
            $before=$db->query('SELECT total_changes()')->fetchColumn();
            $bad=blog_inline_request($app,array_replace(blog_inline_values(),['body'=>str_repeat('é',25001)]));
            test_assert_same(422,$bad['status']);
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
            $exact=blog_inline_request($app,array_replace(blog_inline_values(),['body'=>str_repeat('é',25000)]));
            test_assert_same(200,$exact['status']);
            test_assert_same(str_repeat('é',25000),$app->blog()->workspace(1,10,1)['article']['content']['body']);
        }finally{$fixture->cleanup();}
    },
];
