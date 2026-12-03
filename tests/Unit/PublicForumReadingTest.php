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
            test_assert_true(str_contains($headers['Content-Security-Policy'],"form-action 'none'"));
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
        test_assert_same(0,$f->identityRefreshes);
        test_assert_same($baseline,[$f->rows('forum_publications'),$f->rows('audit_logs')]);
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
