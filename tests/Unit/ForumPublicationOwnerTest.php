<?php

declare(strict_types=1);

use Tests\Support\ForumPublicationFixture;
use Tests\Support\ForumPublicationPdo;

require_once dirname(__DIR__) . '/Support/ForumPublicationFixture.php';

function forum_owner_xpath(string $html): DOMXPath
{
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    return new DOMXPath($dom);
}

/** @return array<string,mixed> */
function forum_owner_post(array $fields = []): array
{
    return $fields + ['_csrf'=>$_SESSION['_csrf_token'], 'expected_revision'=>'0'];
}

/** @return array{int,array<mixed>,string} */
function forum_owner_get_link(ForumPublicationFixture $f, string $url): array
{
    $parts = parse_url($url); parse_str($parts['query'] ?? '', $query);
    return $f->dispatch('GET', $parts['path'], [], $query);
}

/** @return array{string,string} */
function forum_owner_review(ForumPublicationFixture $f): array
{
    $f->dispatch('GET', '/services/10/forum/publication');
    [$status,, $html] = $f->dispatch('POST', '/services/10/forum/publication',
        forum_owner_post(['action'=>'review', 'visible'=>['100'], 'checked'=>['100']]));
    test_assert_same(200, $status);
    $x = forum_owner_xpath($html);
    $fingerprint = $x->query('//input[@name="fingerprint"]')->item(0)->getAttribute('value');
    return [$html, $fingerprint];
}

return [
    'publication chooser keeps native selections across searches removals and older pages without writes' => static function (): void {
        $f = new ForumPublicationFixture();
        try {
            [$status,, $html] = $f->dispatch('GET', '/services/10/forum/publication');
            test_assert_same(200, $status); test_assert_same([], $f->rows('forum_publications'));
            $beforeAudit = $f->rows('audit_logs');
            [$status,, $html] = $f->dispatch('POST', '/services/10/forum/publication', forum_owner_post([
                'action'=>'browse', 'selected'=>['100'], 'visible'=>['101'], 'checked'=>['101'], 'q'=>'UNSELECTED',
            ]));
            test_assert_same(200, $status);
            $x = forum_owner_xpath($html);
            test_assert_same(2, $x->query('//input[@name="selected[]"]')->length);
            test_assert_same(1, $x->query('//input[@name="checked[]" and @value="101" and @checked]')->length);
            [$status,, $html] = $f->dispatch('POST', '/services/10/forum/publication', forum_owner_post([
                'action'=>'browse', 'selected'=>['100','101'], 'visible'=>['101'], 'checked'=>['101'], 'remove'=>['100'],
            ]));
            test_assert_same(200, $status);
            $x = forum_owner_xpath($html);
            test_assert_same(0, $x->query('//input[@name="selected[]" and @value="100"]')->length);
            test_assert_same(1, $x->query('//input[@name="selected[]" and @value="101"]')->length);
            $insert=$f->pdo->prepare('INSERT INTO forum_threads(id,category_id,create_key,title,body_text,is_locked,revision) VALUES (?,30,?,?,?,0,1)');
            for($id=200;$id<227;$id++) { $insert->execute([$id,str_pad(dechex($id),32,'0',STR_PAD_LEFT),'Paged '.$id,'Opening '.$id]); }
            [$status,, $html]=$f->dispatch('GET','/services/10/forum/publication',[],['selected'=>['100']]);
            $cursor=forum_owner_xpath($html)->query('//input[@name="next_before"]')->item(0)->getAttribute('value');
            [$status,, $html]=$f->dispatch('POST','/services/10/forum/publication',forum_owner_post([
                'action'=>'older','selected'=>['100'],'visible'=>['226'],'checked'=>['226'],'next_before'=>$cursor,
            ]));
            test_assert_same(200,$status);
            $x=forum_owner_xpath($html);
            test_assert_same(2,$x->query('//input[@name="selected[]"]')->length);
            test_assert_same(1,$x->query('//input[@name="checked[]" and @value="100" and @checked]')->length);
            test_assert_same([], $f->rows('forum_publications')); test_assert_same($beforeAudit,$f->rows('audit_logs'));
        } finally { $f->close(); }
    },
    'owner review creates only a private key shows the canonical address and preview links never write' => static function (): void {
        $f = new ForumPublicationFixture();
        try {
            [$html,$fingerprint] = forum_owner_review($f);
            $row=$f->rows('forum_publications')[0];
            test_assert_same('private',$row['state']); test_assert_same(0,(int)$row['revision']);
            test_assert_same(null,$row['snapshot_json']);
            test_assert_true(str_contains($html,'https://panel.example.invalid/community/'.$row['public_key']));
            test_assert_true(str_contains($html,'Category description'));
            $x=forum_owner_xpath($html);
            $preview=$x->query('//a[contains(.,"Open private reading preview")]')->item(0)->getAttribute('href');
            $before=[$f->rows('forum_publications'),$f->rows('audit_logs')];
            [$status,$headers,$reading]=forum_owner_get_link($f,$preview);
            test_assert_same(200,$status); test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
            test_assert_true(str_contains($reading,'Private preview'));
            $x=forum_owner_xpath($reading);
            $category=$x->query('//a[contains(@href,"screen=category")]')->item(0)->getAttribute('href');
            [$status,,$reading]=forum_owner_get_link($f,$category); test_assert_same(200,$status);
            $thread=forum_owner_xpath($reading)->query('//a[contains(@href,"screen=thread")]')->item(0)->getAttribute('href');
            [$status,,$reading]=forum_owner_get_link($f,$thread); test_assert_same(200,$status);
            test_assert_true(str_contains($reading,'Opening &lt;script&gt;window.injected=true&lt;/script&gt;'));
            test_assert_same(0,forum_owner_xpath($reading)->query('//script|//form')->length);
            test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);
            [$status]=$f->dispatch('POST','/services/10/forum/publication',forum_owner_post([
                'action'=>'publish','selected'=>['100'],'fingerprint'=>$fingerprint,
            ]));
            test_assert_same(422,$status); test_assert_same('private',$f->rows('forum_publications')[0]['state']);
        } finally { $f->close(); }
    },
    'query only mutation fields and CSRF cannot review publish or withdraw an owner selection' => static function (): void {
        $f=new ForumPublicationFixture();
        try {
            $f->dispatch('GET','/services/10/forum/publication');
            [$status]=$f->dispatch('POST','/services/10/forum/publication',[],[
                '_csrf'=>$_SESSION['_csrf_token'],'action'=>'review','checked'=>['100'],'visible'=>['100'],'expected_revision'=>'0',
            ]);
            test_assert_same(403,$status); test_assert_same([],$f->rows('forum_publications'));
            [$status]=$f->dispatch('POST','/services/10/forum/publication',forum_owner_post(),[
                'action'=>'review','checked'=>['100'],'visible'=>['100'],
            ]);
            test_assert_same(422,$status); test_assert_same([],$f->rows('forum_publications'));
            [$status]=$f->dispatch('GET','/services/10/forum/publication',[],['action'=>'review','selected'=>['100']]);
            test_assert_same(200,$status); test_assert_same([],$f->rows('forum_publications'));
        } finally {$f->close();}
    },
    'stale reviewed content retains choices and pauses publishing until a fresh review' => static function (): void {
        $f=new ForumPublicationFixture();
        try {
            [, $fingerprint]=forum_owner_review($f);
            $f->pdo->exec("UPDATE forum_threads SET body_text='Changed privately',revision=revision+1 WHERE id=100");
            [$status,,$html]=$f->dispatch('POST','/services/10/forum/publication',forum_owner_post([
                'action'=>'publish','selected'=>['100'],'fingerprint'=>$fingerprint,'confirm_publish'=>'1',
            ]));
            test_assert_same(409,$status); test_assert_same('private',$f->rows('forum_publications')[0]['state']);
            $x=forum_owner_xpath($html);
            test_assert_same(1,$x->query('//input[@name="selected[]" and @value="100"]')->length);
            test_assert_same(1,$x->query('//button[@value="review" and @disabled]')->length);
            test_assert_same(0,$x->query('//button[@value="publish"]')->length);
            test_assert_true(str_contains($html,'Open a fresh selection copy'));
        } finally {$f->close();}
    },
    'an unknown committed publish outcome pauses the retained chooser without hiding the saved truth' => static function (): void {
        $f=new ForumPublicationFixture();
        try {
            [, $fingerprint]=forum_owner_review($f);
            test_assert_true($f->pdo instanceof ForumPublicationPdo);
            $f->pdo->commitFault='after';
            [$status,,$html]=$f->dispatch('POST','/services/10/forum/publication',forum_owner_post([
                'action'=>'publish','selected'=>['100'],'fingerprint'=>$fingerprint,'confirm_publish'=>'1',
            ]));
            test_assert_same(503,$status);
            test_assert_same('published',$f->rows('forum_publications')[0]['state']);
            test_assert_same(1,(int)$f->rows('forum_publications')[0]['revision']);
            $x=forum_owner_xpath($html);
            test_assert_same(1,$x->query('//input[@name="selected[]" and @value="100"]')->length);
            test_assert_same(1,$x->query('//button[@value="review" and @disabled]')->length);
            test_assert_true(str_contains($html,'outcome could not be confirmed'));
            test_assert_true(!str_contains($html,'Synthetic unconfirmed commit'));
            test_assert_true(str_contains($html,'Withdraw public discussions'));
        } finally {$f->close();}
    },
    'held owners can preview privately and de-enrolled owners retain a working withdrawal screen' => static function (): void {
        $f=new ForumPublicationFixture();
        try {
            $f->publish();
            $f->pdo->exec("UPDATE services SET status='suspended' WHERE id=10");
            [$status,,$html]=$f->dispatch('GET','/services/10/forum/publication');
            test_assert_same(200,$status); test_assert_true(str_contains($html,'Public reading is paused'));
            [$status,,$review]=$f->dispatch('POST','/services/10/forum/publication',forum_owner_post([
                'action'=>'review','selected'=>['100'],'expected_revision'=>'1',
            ]));
            test_assert_same(200,$status);
            test_assert_same(1,forum_owner_xpath($review)->query('//button[@type="submit" and @disabled]')->length);
            $f->pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
            [$status,,$html]=$f->dispatch('GET','/services/10/forum/publication');
            test_assert_same(200,$status);
            $x=forum_owner_xpath($html);
            test_assert_same(0,$x->query('//nav[@aria-label="Forum workspace"]')->length);
            test_assert_same(0,$x->query('//input[@name="checked[]"]')->length);
            test_assert_true(str_contains($html,'Withdraw public discussions'));
            [$status]=$f->dispatch('POST','/services/10/forum/publication',forum_owner_post([
                'action'=>'withdraw','expected_revision'=>'1','confirm_withdraw'=>'1',
            ]));
            test_assert_same(303,$status); test_assert_same('withdrawn',$f->rows('forum_publications')[0]['state']);
            [$status,,$html]=$f->dispatch('GET','/services/10/forum/publication');
            test_assert_same(200,$status); test_assert_true(str_contains($html,'Withdrawn.'));
        } finally {$f->close();}
    },
    'Marking private follow-up does not change approved Forum bytes or a pending review fingerprint' => static function (): void {
        $f=new ForumPublicationFixture();
        try {
            $publisher=$f->service();
            $selected=[100];
            $first=$publisher->review(1,10,1,$selected,0);
            $publisher->publish(1,10,1,$selected,0,$first['fingerprint'],true);
            $key=$first['publication']['key'];
            $before=$publisher->publicReading($key);
            $approvedRows=$f->rows('forum_publications');
            $review=$publisher->reviewRead(1,10,1,$selected,1);
            $f->app->forumThreads()->setFollowup(1,10,1,100,1,1,0,true);
            test_assert_same($before,$publisher->publicReading($key));
            test_assert_same($approvedRows,$f->rows('forum_publications'));
            test_assert_same($review['fingerprint'],$publisher->reviewRead(1,10,1,$selected,1)['fingerprint']);
            $thread=$f->app->forumThreads()->workspace(1,10,threadId:100)['thread'];
            test_assert_same(true,$thread['followupComplete']);
            test_assert_same(1,$thread['revision']);
        } finally {$f->close();}
    },
];
