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
    'Unified article filters retain optional title input exact suggestions and current page context' => static function (): void {
        $render=static function (?string $search,array $topics=['News'],?string $selected=null,?int $cursor=null,bool $limited=false):string {
            $service=['id'=>10];$website=['name'=>'Site'];$canEdit=true;$workspaceSection='articles';$workspaceArticleIndex=true;
            $message=null;$articles=[['id'=>1,'title'=>'Draft','category'=>'News','updated_at'=>'2026-12-02']];
            $topic=$selected;$before=$cursor;$nextBefore=null;$savedTopics=$topics;$savedTopicsLimited=$limited;
            if($search!==null){$titleSearch=$search;}
            ob_start();try{require dirname(__DIR__,2).'/views/customer/articles-index.php';return (string)ob_get_contents();}finally{ob_end_clean();}
        };
        $parse=static function(string $html):DOMXPath {
            $document=new DOMDocument();@$document->loadHTML('<?xml encoding="UTF-8"?>'.$html);return new DOMXPath($document);
        };
        foreach(['0','<title> & search',null,''] as $search){
            $html=$render($search);$xpath=$parse($html);
            test_assert_same(1,$xpath->query('//form[@method="get"]')->length);
            test_assert_same(1,$xpath->query('//form[@aria-label="Filter article drafts"]')->length);
            test_assert_same($search!==null&&$search!=='', $xpath->query('//details[contains(@class,"site-filter-disclosure") and @open]')->length===1);
            $title=$xpath->query('//form//input[@name="q"]');$topic=$xpath->query('//form//input[@name="topic"]');
            test_assert_same(1,$title->length);test_assert_same($search??'',$title->item(0)->getAttribute('value'));
            test_assert_same(1,$topic->length);test_assert_same('article-filter-topics',$topic->item(0)->getAttribute('list'));
            test_assert_true(!str_contains($html,'<title>'));
        }
        $labels=['Café & Coast','Garden','garden','0'];$html=$render('Needle',$labels,'Outside suggestions',7);
        $xpath=$parse($html);$options=[];
        foreach($xpath->query('//datalist[@id="article-filter-topics"]/option') as $option)$options[]=$option->getAttribute('value');
        test_assert_same($labels,$options);
        test_assert_same('Outside suggestions',$xpath->query('//input[@name="topic"]')->item(0)->getAttribute('value'));
        test_assert_same(0,$xpath->query('//form//input[@name="before"]')->length,'Filtering deliberately restarts at newest matches.');
        $current=$xpath->query('//a[@aria-current="page" and normalize-space(.)="Saved drafts"]')->item(0)->getAttribute('href');
        parse_str((string)parse_url($current,PHP_URL_QUERY),$query);
        test_assert_same(['topic'=>'Outside suggestions','q'=>'Needle','before'=>'7'],$query);
        $limited=array_map(static fn(int $number):string=>'Topic '.sprintf('%03d',$number),range(0,49));
        $html=$render(null,$limited,'Topic 052',null,true);$xpath=$parse($html);
        test_assert_same(50,$xpath->query('//datalist/option')->length);
        test_assert_same('Topic 052',$xpath->query('//input[@name="topic"]')->item(0)->getAttribute('value'));
        test_assert_true(str_contains($html,'first 50 saved topics'));
    },
];
