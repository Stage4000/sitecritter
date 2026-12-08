<?php

declare(strict_types=1);

use Tests\Support\ForumPublicationFixture;

require_once dirname(__DIR__) . '/Support/ForumPublicationFixture.php';

return [
    'Anonymous Forum readers navigate approved index category and thread through actual application routes' => static function (): void {
        $f=new ForumPublicationFixture();$p=$f->publish();$key=$p['key'];$f->actor=null;
        $baseline=[$f->rows('forum_publications'),$f->rows('audit_logs')];
        foreach (['/community/'.$key,'/community/'.$key.'/categories/30','/community/'.$key.'/threads/100'] as $path) {
            [$status,$headers,$body]=$f->dispatch('GET',$path);
            test_assert_same(200,$status);test_assert_true(str_starts_with(strtolower($body),'<!doctype html>'));
            test_assert_true(str_contains($body,'Community &lt;studio&gt;'));
            test_assert_true(str_contains($headers['Cache-Control'],'no-store'));
            test_assert_same('no-referrer',$headers['Referrer-Policy']);
            test_assert_same('nosniff',$headers['X-Content-Type-Options']);
            test_assert_true(str_contains($headers['Content-Security-Policy'],"default-src 'none'"));
            test_assert_true(str_contains($headers['Content-Security-Policy'],str_contains($path, '/threads/') ? "form-action 'none'" : "form-action 'self'"));
            test_assert_same((string)strlen($body),$headers['Content-Length']);
            foreach (['PRIVATE','owner@example.invalid','/services/','/admin','/login','_csrf','<script','cdn.jsdelivr.net','Preview before publishing'] as $forbidden) {
                test_assert_true(!str_contains($body,$forbidden),'Public response contains excluded owner/private context.');
            }
            test_assert_true(str_contains($body,'href="/community/'.$key.'"') || $path==='/community/'.$key);
        }
        [$status,,$index]=$f->dispatch('GET','/community/'.$key);
        test_assert_true(str_contains($index,'href="/community/'.$key.'/categories/30"'));
        [$status,,$category]=$f->dispatch('GET','/community/'.$key.'/categories/30');
        test_assert_true(str_contains($category,'href="/community/'.$key.'/threads/100"'));
        [$status,,$thread]=$f->dispatch('GET','/community/'.$key.'/threads/100');
        test_assert_true(str_contains($thread,'Opening &lt;script&gt;window.injected=true&lt;/script&gt;'));
        foreach (['category'=>'/categories/30', 'index'=>''] as $from => $suffix) {
            [$returnStatus,$returnHeaders,$fromPage]=$f->dispatch('GET','/community/'.$key.'/threads/100',[],
                ['from'=>$from, 'page'=>'2', 'q'=>'sample & test']);
            test_assert_same(200,$returnStatus);
            test_assert_same('noindex, follow',$returnHeaders['X-Robots-Tag']);
            test_assert_true(str_contains($fromPage, '/community/'.$key.$suffix.'?q=sample%20%26%20test&amp;page=2#discussion-results'));
        }
        foreach ([['from'=>'https://example.invalid','page'=>'2'], ['from'=>'index','page'=>'1e2'], ['from'=>['index'],'page'=>'2']] as $badReturn) {
            [$returnStatus,,$fromPage]=$f->dispatch('GET','/community/'.$key.'/threads/100',[], $badReturn);
            test_assert_same(200,$returnStatus);
            test_assert_true(!str_contains($fromPage, 'Back to discussions, page'));
            test_assert_true(!str_contains($fromPage, 'example.invalid'));
        }
        test_assert_same(0,$f->identityRefreshes);
        test_assert_same($baseline,[$f->rows('forum_publications'),$f->rows('audit_logs')]);
    },
    'Public Forum searches only approved opening messages, supports categories and retains a literal query' => static function (): void {
        $f = new ForumPublicationFixture();
        $f->pdo->exec("INSERT INTO forum_categories VALUES(34,20,'Events','events','Public event category',0,1)");
        $f->pdo->exec("UPDATE forum_threads SET category_id=34,title='Café schedule',body_text='Doors open before the showcase' WHERE id=101");
        $p = $f->publish([100,101]);
        $f->actor = null;
        $base = '/community/'.$p['key'];
        $before = [$f->rows('forum_publications'),$f->rows('audit_logs')];
        [$status,$headers,$html] = $f->dispatch('GET',$base,[],['q'=>'  CAFÉ  ']);
        test_assert_same(200,$status);
        test_assert_same('noindex, follow',$headers['X-Robots-Tag']);
        test_assert_true(str_contains($html,'1 matching discussion'));
        test_assert_true(str_contains($html,'/threads/101?q=CAF%C3%89'));
        test_assert_true(!str_contains($html,'/threads/100'));
        [$head,$headHeaders,$empty] = $f->dispatch('HEAD',$base,[],['q'=>'  CAFÉ  ']);
        test_assert_same($status,$head);
        test_assert_same($headers,$headHeaders);
        test_assert_same('', $empty);
        $scope = $f->dispatch('GET',$base.'/categories/30',[],['q'=>'café'])[2];
        test_assert_true(str_contains($scope,'No published discussions match this search in this category.'));
        test_assert_true(!str_contains($scope,'/threads/101'));
        $opening = $f->dispatch('GET',$base.'/categories/30',[],['q'=>'INJECTED=TRUE'])[2];
        test_assert_true(str_contains($opening,'/threads/100?q=INJECTED%3DTRUE'));
        $f->pdo->exec("UPDATE forum_threads SET body_text='Changed to private unpublished revision' WHERE id=100");
        test_assert_same($opening,$f->dispatch('GET',$base.'/categories/30',[],['q'=>'INJECTED=TRUE'])[2]);
        $thread = $f->dispatch('GET',$base.'/threads/100',[],['q'=>'INJECTED=TRUE'])[2];
        test_assert_true(str_contains($thread,'/categories/30?q=INJECTED%3DTRUE'));
        test_assert_true(!str_contains($thread,'role="search"'));
        foreach (['HIDDEN REPLY','MODERATION REASON','%','private unpublished revision','<b>shape & angle</b>'] as $query) {
            [$status,,$none] = $f->dispatch('GET',$base,[],['q'=>$query]);
            test_assert_same(200,$status);
            test_assert_true(str_contains($none,'0 matching discussions'));
            test_assert_true(!str_contains($none,'/threads/100'));
            test_assert_true(!str_contains($none,'<b>shape'));
        }
        test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);
        test_assert_same(0,$f->identityRefreshes);
    },
    'Public Forum rejects invalid queries with native search recovery and never echoes invalid input' => static function (): void {
        $f = new ForumPublicationFixture();
        $p = $f->publish();
        $f->actor = null;
        $path = '/community/'.$p['key'].'/categories/30';
        foreach ([['hidden'],str_repeat('é',121),"test\ninput",chr(255)] as $invalid) {
            [$status,$headers,$html] = $f->dispatch('GET',$path,[],['q'=>$invalid]);
            test_assert_same(422,$status);
            test_assert_same('noindex, follow',$headers['X-Robots-Tag']);
            test_assert_true(str_contains($html,'Enter up to 120 characters'));
            test_assert_true(str_contains($html,'action="'.$path.'#discussion-results"'));
            test_assert_true(str_contains($html,'name="q" id="discussion-search" value=""'));
        }
    },
    'Public Forum paginates only approved matches and retains category and literal query' => static function (): void {
        $f = new ForumPublicationFixture();
        $insert = $f->pdo->prepare('INSERT INTO forum_threads(id,category_id,create_key,title,body_text,is_locked,revision) VALUES (?,30,?,?,?,0,1)');
        foreach (range(200, 226) as $id) {
            $insert->execute([$id,str_pad(dechex($id),32,'0',STR_PAD_LEFT),'Discussion '.$id,'Workshop & support']);
        }
        $p = $f->publish(range(200, 225));
        $f->actor = null;
        $path = '/community/'.$p['key'].'/categories/30';
        $before = [$f->rows('forum_publications'),$f->rows('audit_logs')];
        $all = [];
        foreach ([1=>12,2=>12,3=>2] as $page=>$count) {
            $query = ['q'=>'workshop & support','page'=>(string)$page];
            [$status,$headers,$html] = $f->dispatch('GET',$path,[],$query);
            test_assert_same(200,$status);
            test_assert_same('noindex, follow',$headers['X-Robots-Tag']);
            test_assert_true(str_contains($html,'26 matching discussions'));
            test_assert_true(str_contains($html,'Page '.$page.' of 3'));
            test_assert_same($count,preg_match_all('~class="thread-link" href="[^"]*/threads/([0-9]+)~',$html,$ids));
            $all = array_merge($all, array_map('intval',$ids[1]));
            test_assert_same($page<3,str_contains($html,'rel="next"'));
            test_assert_same($page>1,str_contains($html,'rel="prev"'));
            if ($page===1) { test_assert_true(str_contains($html,$path.'?q=workshop%20%26%20support&amp;page=2#discussion-results')); }
            if ($page===2) { test_assert_same([$status,$headers,''],$f->dispatch('HEAD',$path,[],$query)); }
        }
        sort($all);
        test_assert_same(range(200,225),$all);
        foreach ([['2'],'0','02','1e2','10000000'] as $invalid) {
            [$status,$headers,$body] = $f->dispatch('GET',$path,[],['page'=>$invalid]);
            test_assert_same(422,$status);
            test_assert_same('noindex, follow',$headers['X-Robots-Tag']);
            test_assert_true(str_contains($body,'Start again from the first page.'));
            test_assert_true(str_contains($body,'Page 1 of 3'));
        }
        [$status,$headers,$stale] = $f->dispatch('GET',$path,[],['page'=>'4']);
        test_assert_same(200,$status);
        test_assert_same('noindex, follow',$headers['X-Robots-Tag']);
        test_assert_true(str_contains($stale,'Showing the first page.'));
        test_assert_true(str_contains($stale,'Page 1 of 3'));
        $thread = $f->dispatch('GET','/community/'.$p['key'].'/threads/205',[],['page'=>'2'])[2];
        test_assert_true(!str_contains($thread,'Discussion pages'));
        test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);
        test_assert_same(0,$f->identityRefreshes);
    },
    'Public Forum HEAD matches GET status headers and length while returning zero body bytes' => static function (): void {
        $f=new ForumPublicationFixture();$p=$f->publish();$f->actor=null;$base='/community/'.$p['key'];
        foreach ([$base,$base.'/categories/30',$base.'/threads/100',$base.'/threads/101','/community/'.str_repeat('f',32)] as $path) {
            [$getStatus,$getHeaders,$getBody]=$f->dispatch('GET',$path);
            [$headStatus,$headHeaders,$headBody]=$f->dispatch('HEAD',$path);
            test_assert_same($getStatus,$headStatus);test_assert_same($getHeaders,$headHeaders);
            test_assert_same('',$headBody);test_assert_same((string)strlen($getBody),$headHeaders['Content-Length']);
        }
    },
    'Public Forum rejects malformed foreign and unselected page identifiers without identity query aliases' => static function (): void {
        $f=new ForumPublicationFixture();$p=$f->publish();$f->actor=null;$base='/community/'.$p['key'];
        foreach ([$base.'/categories/31',$base.'/categories/32',$base.'/threads/101',$base.'/threads/103',
            $base.'/threads/0100',$base.'/threads/+100',$base.'/threads/1e2',$base.'/threads/9223372036854775808',
            '/community/'.strtoupper('a'.substr($p['key'],1)),'/community/'.str_repeat('0',31),'/community/%61'.substr($p['key'],1)] as $path) {
            [$status,$headers,$body]=$f->dispatch('GET',$path,[],['customer'=>1,'service'=>10,'threadId'=>100]);
            test_assert_same(404,$status);test_assert_true(str_contains($headers['Cache-Control'],'no-store'));
            test_assert_true(!str_contains($body,'PRIVATE'));test_assert_true(!str_contains($body,'Opening'));
        }
        [$status,,$body]=$f->dispatch('GET',$base.'/threads/100',[],['customer'=>2,'service'=>12,'threadId'=>104,'preview'=>'1']);
        test_assert_same(200,$status);test_assert_true(!str_contains($body,'PRIVATE'));test_assert_true(!str_contains($body,'/services/'));
    },
    'Public Forum route responses immediately deny withdrawal and eligibility drift without publishing draft changes' => static function (): void {
        foreach (["UPDATE services SET status='suspended' WHERE id=10",'UPDATE services SET parent_hold_service_id=11 WHERE id=10',
            'UPDATE websites SET builder_enrolled=0 WHERE id=20','UPDATE services SET customer_id=2 WHERE id=10'] as $sql) {
            $f=new ForumPublicationFixture();$p=$f->publish();$f->actor=null;$f->pdo->exec($sql);
            test_assert_same(404,$f->dispatch('GET','/community/'.$p['key'])[0]);
        }
        $f=new ForumPublicationFixture();$p=$f->publish();$f->actor=null;$base='/community/'.$p['key'];
        [$status,,$approved]=$f->dispatch('GET',$base.'/threads/100');
        $f->pdo->exec("UPDATE forum_threads SET body_text='Later private editing',revision=2 WHERE id=100");
        test_assert_same($approved,$f->dispatch('GET',$base.'/threads/100')[2]);
        $f->service()->withdraw(1,10,1,1,true);
        foreach ([$base,$base.'/categories/30',$base.'/threads/100'] as $path) { test_assert_same(404,$f->dispatch('GET',$path)[0]); }
    },
    'Public Forum unavailable and storage fault documents never reflect database or private source contents' => static function (): void {
        $f=new ForumPublicationFixture();$p=$f->publish();$f->actor=null;
        $f->pdo->exec("UPDATE forum_publications SET snapshot_json='PRIVATE INVALID PAYLOAD'");
        [$status,,$body]=$f->dispatch('GET','/community/'.$p['key']);test_assert_same(404,$status);test_assert_true(!str_contains($body,'PRIVATE'));
        $f->pdo->exec('DROP TABLE forum_publications');
        [$status,$headers,$body]=$f->dispatch('GET','/community/'.$p['key']);test_assert_same(503,$status);
        test_assert_true(str_contains($headers['Cache-Control'],'no-store'));
        foreach (['SQLSTATE','forum_publications','PRIVATE','/services/'] as $forbidden) { test_assert_true(!str_contains($body,$forbidden)); }
        [$headStatus,,$headBody]=$f->dispatch('HEAD','/community/'.$p['key']);test_assert_same(503,$headStatus);test_assert_same('',$headBody);
    },
];
