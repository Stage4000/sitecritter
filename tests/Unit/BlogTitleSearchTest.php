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
    'Saved title search validates bounded single-line UTF8 and keeps the term zero' => static function (): void {
        foreach([[],null,42,str_repeat('é',81),"\xff","title\nbreak"] as $bad)test_assert_same(null,App\Services\BlogService::titleSearch($bad));
        test_assert_same('0',App\Services\BlogService::titleSearch(' 0 '));
        test_assert_same(str_repeat('é',80),App\Services\BlogService::titleSearch(str_repeat('é',80)));
        test_assert_same('',App\Services\BlogService::titleSearch('  '));
    },
];
