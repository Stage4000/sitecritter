<?php
declare(strict_types=1);

use Tests\Support\BlogTopicFixture;
require_once dirname(__DIR__).'/Support/BlogTopicFixture.php';

/** @return array<string,mixed> */
function topic_review_form(int $article, string $label='New topic'): array
{
    return ['_csrf'=>'synthetic-topic-csrf','articles'=>[(string)$article],
        'topic_action'=>'assign','destination_topic'=>$label];
}
function topic_review_hash(string $html): string
{
    test_assert_same(1,preg_match('/name="review_hash" value="([a-f0-9]{64})"/',$html,$match));
    return $match[1];
}

return [
    'actual topic routes review without writes then confirm new revisions plan revocation and fixed navigation' => static function (): void {
        $f=new BlogTopicFixture();
        try {
            $article=$f->planned('Garden <draft>','2030-04-10T09:00');$f->approval($article);
            $before=$f->state();
            $index=$f->request('GET','/services/10/articles/topics?q=0');
            test_assert_same(200,$index['status']);test_assert_same('private, no-store',$index['headers']['Cache-Control']);
            $form=topic_review_form($article,'Coast & Garden');$form['q']='0';
            $review=$f->request('POST','/services/10/articles/topics/review',$form);
            test_assert_same(200,$review['status']);test_assert_same($before,$f->state());
            test_assert_true(str_contains($review['body'],'Garden &lt;draft&gt;'));
            test_assert_true(str_contains($review['body'],'private time plan will be cancelled'));
            test_assert_true(str_contains($review['body'],'pending release approval will need review'));
            test_assert_true(!str_contains($review['body'],'Saved text for'));
            $confirm=$form+['website_id'=>'20','review_hash'=>topic_review_hash($review['body']),'confirm_topics'=>'1'];
            $result=$f->request('POST','/services/10/articles/topics/confirm',$confirm);
            test_assert_same(303,$result['status']);
            test_assert_same('/services/10/articles/topics?topic=Coast%20%26%20Garden&q=0',$result['headers']['Location']);
            test_assert_same('Coast & Garden',$f->app->blog()->workspace(1,10,$article)['article']['content']['category']);
            test_assert_same($before['published_sha256'],$f->state()['published_sha256']);
            $result=$f->request('POST','/services/10/articles/topics/confirm',$confirm);
            test_assert_same(409,$result['status']);
        } finally {$f->close();}
    },
    'topic HTTP actions require body CSRF bounded selection destination and explicit confirmation' => static function (): void {
        $f=new BlogTopicFixture();
        try {
            $article=$f->draft('Private draft');$form=topic_review_form($article);$before=$f->state();
            $expired=$form;$expired['_csrf']='expired';
            $response=$f->request('POST','/services/10/articles/topics/review',$expired);
            test_assert_same(419,$response['status']);test_assert_true(str_contains($response['body'],'topic-selection" disabled'));
            foreach ([['articles'=>[]],['articles'=>[(string)$article,(string)$article]],['destination_topic'=>str_repeat('é',41)],['topic_action'=>'unknown'],['topic_action'=>'clear']] as $invalid) {
                $response=$f->request('POST','/services/10/articles/topics/review',array_replace($form,$invalid));
                test_assert_same(422,$response['status']);
            }
            $review=$f->request('POST','/services/10/articles/topics/review',$form);
            $confirm=$form+['website_id'=>'20','review_hash'=>topic_review_hash($review['body'])];
            test_assert_same(422,$f->request('POST','/services/10/articles/topics/confirm',$confirm)['status']);
            test_assert_same($before,$f->state());
            // A query-string token is never accepted as the write body's CSRF token.
            unset($confirm['_csrf']);$confirm['confirm_topics']='1';
            test_assert_same(419,$f->request('POST','/services/10/articles/topics/confirm?_csrf=synthetic-topic-csrf',$confirm)['status']);
        } finally {$f->close();}
    },
    'topic temporary failures keep data disable writes and offer explicit fresh recovery without storage details' => static function (): void {
        $f=new BlogTopicFixture();
        try {
            $article=$f->planned('Keep private draft','2030-04-10T09:00');$f->approval($article);
            $form=topic_review_form($article);$review=$f->request('POST','/services/10/articles/topics/review',$form);
            $f->pdo->exec("CREATE TRIGGER topic_fail BEFORE INSERT ON audit_logs WHEN NEW.action='blog.draft_topics_organized' BEGIN SELECT RAISE(ABORT,'PRIVATE-TOPIC-SQL'); END");
            $before=$f->state();
            $result=$f->request('POST','/services/10/articles/topics/confirm',$form+['website_id'=>'20','review_hash'=>topic_review_hash($review['body']),'confirm_topics'=>'1']);
            test_assert_same(503,$result['status']);test_assert_same($before,$f->state());
            test_assert_true(str_contains($result['body'],'topic-selection" disabled'));
            test_assert_true(str_contains($result['body'],'Open current topics in a new tab'));
            test_assert_true(!str_contains($result['body'],'PRIVATE-TOPIC-SQL'));
            test_assert_same(200,$f->request('GET','/services/10/articles/topics')['status']);
        } finally {$f->close();}
    },
    'topic routes recheck fresh account authority and hide private labels after access changes' => static function (): void {
        foreach(['foreign','revoked','signed-out','admin'] as $change){
            $f=new BlogTopicFixture();
            try{
                $article=$f->draft('Secret original title');$form=topic_review_form($article);
                $review=$f->request('POST','/services/10/articles/topics/review',$form);
                match($change){
                    'foreign'=>$f->actor=2,
                    'revoked'=>$f->pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20'),
                    'signed-out'=>$f->actor=null,
                    'admin'=>$f->pdo->exec('UPDATE user_roles SET role_id=2 WHERE user_id=1'),
                };
                $before=$f->state();
                $result=$f->request('POST','/services/10/articles/topics/confirm',$form+['website_id'=>'20','review_hash'=>topic_review_hash($review['body']),'confirm_topics'=>'1']);
                test_assert_same(in_array($change,['signed-out','admin'],true)?302:404,$result['status']);
                test_assert_true(!str_contains($result['body'],'Secret original title'));
                test_assert_same($before,$f->state());
            }finally{$f->close();}
        }
    },
    'invalid topic navigation explicitly recovers and clearing a topic redirects to unclassified drafts' => static function (): void {
        $f=new BlogTopicFixture();
        try{
            $article=$f->draft('Classified draft','Garden');$before=$f->state();
            $invalid=$f->request('GET','/services/10/articles/topics?topic_after=ff');
            test_assert_same(422,$invalid['status']);test_assert_same($before,$f->state());
            test_assert_true(str_contains($invalid['body'],'Showing the newest drafts'));
            $form=topic_review_form($article,'');$form['topic_action']='clear';
            $review=$f->request('POST','/services/10/articles/topics/review',$form);
            $result=$f->request('POST','/services/10/articles/topics/confirm',$form+['website_id'=>'20','review_hash'=>topic_review_hash($review['body']),'confirm_topics'=>'1']);
            test_assert_same(303,$result['status']);test_assert_same('/services/10/articles/topics?unclassified=1',$result['headers']['Location']);
            test_assert_same(0,(new App\Services\BlogTopicDirectory($f->app))->overview(1,10,App\Services\BlogTopicQuery::fromInput([]))['topicCount']);
        }finally{$f->close();}
    },
];
