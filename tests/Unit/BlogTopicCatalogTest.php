<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogFixture.php';
return [
    'Saved article topic catalog uses current scoped revisions independently of page and topic filters' => static function (): void {
        [$fixture,$app,$pdo]=blog_fixture();
        try {
            $old=$app->blog()->saveDraft(1,10,null,['title'=>'Old draft','category'=>'Old topic'],0,1);
            for($n=0;$n<27;$n++)$app->blog()->saveDraft(1,10,null,['title'=>'Recent '.$n,'category'=>'Recent'],0,1);
            $app->blog()->saveDraft(1,10,$old,['title'=>'Old draft','category'=>'Older <&> topic'],1,1);
            foreach(['Case','case','0',''] as $topic)$app->blog()->saveDraft(1,10,null,['title'=>'Topic '.$topic,'category'=>$topic],0,1);
            $pdo->exec("INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status) VALUES (11,2,1,'Other','website_hosting','active','paid'); INSERT INTO websites (id,service_id,name,theme_json,site_path,publish_status,builder_enrolled) VALUES (21,11,'Other','{}','/synthetic-unused','draft',1)");
            $app->blog()->saveDraft(2,11,null,['title'=>'Foreign draft','category'=>'Foreign only'],0,2);
            $before=(int)$pdo->query('SELECT total_changes()')->fetchColumn();
            $context=$app->blog()->workspace(1,10,topic:'Recent',before:5,includeTopics:true);
            test_assert_same(['0','Case','Older <&> topic','Recent','case'],$context['savedTopics']);
            test_assert_same(false,$context['savedTopicsLimited']);
            test_assert_true(!in_array('Foreign only',$context['savedTopics'],true));
            test_assert_true(!in_array('Old topic',$context['savedTopics'],true));
            test_assert_true(!isset($app->blog()->workspace(1,10)['savedTopics']));
            test_assert_same($before,(int)$pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_throws(fn()=>$app->blog()->workspace(2,10,includeTopics:true),DomainException::class);
        } finally {$fixture->cleanup();}
    },
    'Saved article topic catalog is bounded while manual exact filters still reach an unlisted topic' => static function (): void {
        [$fixture,$app,$pdo]=blog_fixture();
        try {
            for($n=0;$n<53;$n++)$app->blog()->saveDraft(1,10,null,['title'=>'Draft '.$n,'category'=>'Topic '.sprintf('%03d',$n)],0,1);
            $context=$app->blog()->workspace(1,10,includeTopics:true);
            test_assert_same(50,count($context['savedTopics']));
            test_assert_same(true,$context['savedTopicsLimited']);
            test_assert_same('Topic 000',$context['savedTopics'][0]);
            test_assert_same('Topic 049',$context['savedTopics'][49]);
            $filtered=$app->blog()->workspace(1,10,topic:'Topic 052',includeTopics:true);
            test_assert_same(['Draft 52'],array_column($filtered['articles'],'title'));
            test_assert_true(!in_array('Topic 052',$filtered['savedTopics'],true));
            test_assert_same(50,count($filtered['savedTopics']));
        } finally {$fixture->cleanup();}
    },
    'Saved topic selection preserves an optional title-search context without requiring that feature' => static function (): void {
        $render=static function (?string $search):string {
            $service=['id'=>10];$website=['name'=>'Site'];$canEdit=true;$workspaceSection='articles';$workspaceArticleIndex=true;
            $message=null;$articles=[['id'=>1,'title'=>'Draft','category'=>'News','updated_at'=>'2026-12-02']];$topic=null;$before=null;$nextBefore=null;$savedTopics=['News'];$savedTopicsLimited=false;
            if($search!==null){$titleSearch=$search;}
            ob_start();try{require dirname(__DIR__,2).'/views/customer/articles-index.php';return (string)ob_get_contents();}finally{ob_end_clean();}
        };
        foreach(['0','<title> & search'] as $search){
            $html=$render($search);preg_match('~<form[^>]*aria-label="Choose a saved article topic".*?</form>~s',$html,$form);
            test_assert_true(isset($form[0]) && str_contains($form[0],'name="q" value="'.e($search).'"'));
            test_assert_true(!str_contains($form[0],'<title>'));
        }
        foreach([null,''] as $search){$html=$render($search);preg_match('~<form[^>]*aria-label="Choose a saved article topic".*?</form>~s',$html,$form);test_assert_true(!str_contains($form[0],'name="q"'));}
    },
];
