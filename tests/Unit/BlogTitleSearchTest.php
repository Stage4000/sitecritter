<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogFixture.php';
return [
    'Saved title search uses literal current-revision text within owned topic and cursor scope' => static function (): void {
        [$f,$app,$db]=blog_fixture();try{
            $literal=$app->blog()->saveDraft(1,10,null,['title'=>'100%_! <saved title>','category'=>'News'],0,1);
            for($n=0;$n<30;$n++)$app->blog()->saveDraft(1,10,null,['title'=>'Needle '.$n,'category'=>'News'],0,1);
            $app->blog()->saveDraft(1,10,null,['title'=>'Needle other topic','category'=>'Other'],0,1);
            $changes=(int)$db->query('SELECT total_changes()')->fetchColumn();
            $page=$app->blog()->workspace(1,10,topic:'News',titleSearch:'Needle');
            test_assert_same(25,count($page['articles']));
            $older=$app->blog()->workspace(1,10,before:$page['nextBefore'],topic:'News',titleSearch:'Needle');
            test_assert_same(5,count($older['articles']));
            test_assert_same(['100%_! <saved title>'],array_column($app->blog()->workspace(1,10,titleSearch:'%_!')['articles'],'title'));
            test_assert_same([], $app->blog()->workspace(1,10,titleSearch:"' OR 1=1 --")['articles']);
            test_assert_same($changes,(int)$db->query('SELECT total_changes()')->fetchColumn());
            $app->blog()->saveDraft(1,10,$literal,['title'=>'Renamed current title','category'=>'News'],1,1);
            test_assert_same([], $app->blog()->workspace(1,10,titleSearch:'%_!')['articles']);
            test_assert_throws(fn()=>$app->blog()->workspace(2,10,titleSearch:'Needle'),DomainException::class);
        }finally{$f->cleanup();}
    },
    'Draft search finds only current owned title and summary text with literal wildcards' => static function (): void {
        [$fixture,$app,$db]=blog_fixture();
        try {
            $id=$app->blog()->saveDraft(1,10,null,['title'=>'Routine notice','summary'=>'A greenhouse %_! note','body'=>'Do not find this body-only cue','category'=>'News'],0,1);
            $app->blog()->saveDraft(1,10,null,['title'=>'Different topic','summary'=>'A greenhouse %_! note','category'=>'Other'],0,1);
            $before=(int)$db->query('SELECT total_changes()')->fetchColumn();
            test_assert_same([$id],array_column($app->blog()->workspace(1,10,topic:'News',titleSearch:'greenhouse %_!')['articles'],'id'));
            test_assert_same([], $app->blog()->workspace(1,10,titleSearch:'body-only cue')['articles']);
            test_assert_same([], $app->blog()->workspace(1,10,topic:'News',titleSearch:'greenhouse %does not match')['articles']);
            test_assert_same($before,(int)$db->query('SELECT total_changes()')->fetchColumn());
            $app->blog()->saveDraft(1,10,$id,['title'=>'Routine notice','summary'=>'Revised summary','category'=>'News'],1,1);
            test_assert_same([], $app->blog()->workspace(1,10,topic:'News',titleSearch:'greenhouse')['articles']);
            test_assert_same([$id],array_column($app->blog()->workspace(1,10,titleSearch:'Revised summary')['articles'],'id'));
            test_assert_throws(fn()=>$app->blog()->workspace(2,10,titleSearch:'greenhouse'),DomainException::class);
        }finally{$fixture->cleanup();}
    },
    'Exact article reference bypasses title matches but retains ownership, topic and cursor scope' => static function (): void {
        [$fixture,$app,$db]=blog_fixture();
        try {
            $older=$app->blog()->saveDraft(1,10,null,['title'=>'Older story','category'=>'News'],0,1);
            $decoy=$app->blog()->saveDraft(1,10,null,['title'=>'Reference #' . $older . ' in the headline','category'=>'News'],0,1);
            for ($i=0;$i<29;$i++) { $app->blog()->saveDraft(1,10,null,['title'=>'More recent draft '.$i,'category'=>'News'],0,1); }
            $nonReference=$app->blog()->saveDraft(1,10,null,['title'=>'Literal #001 example','category'=>'Other'],0,1);
            $before=(int)$db->query('SELECT total_changes()')->fetchColumn();
            test_assert_same([$older],array_column($app->blog()->workspace(1,10,topic:'News',titleSearch:'#'.$older)['articles'],'id'));
            test_assert_same([$decoy],array_column($app->blog()->workspace(1,10,titleSearch:'Reference #'.$older)['articles'],'id'));
            test_assert_same([$nonReference],array_column($app->blog()->workspace(1,10,titleSearch:'#001')['articles'],'id'));
            test_assert_same([], $app->blog()->workspace(1,10,topic:'Other',titleSearch:'#'.$older)['articles']);
            test_assert_same([], $app->blog()->workspace(1,10,before:$older,titleSearch:'#'.$older)['articles']);
            test_assert_same([], $app->blog()->workspace(1,10,titleSearch:'#'.str_repeat('9',30))['articles']);
            test_assert_throws(fn()=>$app->blog()->workspace(2,10,titleSearch:'#'.$older),DomainException::class);
            test_assert_same($before,(int)$db->query('SELECT total_changes()')->fetchColumn());
        } finally { $fixture->cleanup(); }
    },
    'Saved title search validates bounded single-line UTF8 and keeps the term zero' => static function (): void {
        foreach([[],null,42,str_repeat('é',81),"\xff","title\nbreak"] as $bad)test_assert_same(null,App\Services\BlogService::titleSearch($bad));
        test_assert_same('0',App\Services\BlogService::titleSearch(' 0 '));
        test_assert_same(str_repeat('é',80),App\Services\BlogService::titleSearch(str_repeat('é',80)));
        test_assert_same('',App\Services\BlogService::titleSearch('  '));
    },
];
