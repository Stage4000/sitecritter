<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogDraftInlineFixture.php';

/** @return list<string> */
function article_topic_suggestions(string $html): array
{
    test_assert_same(1,preg_match('~<datalist id="article-saved-topics">(.*?)</datalist>~s',$html,$list));
    preg_match_all('/value="([^"]*)"/',$list[1],$values);
    return array_map(static fn(string $value):string=>html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'),$values[1]);
}

return [
    'new edit and rejected-save article forms suggest exact current same-site topics without writes or enforced choices' => static function (): void {
        [$fixture,$app,$pdo]=blog_inline_fixture();
        try {
            foreach(['Garden','garden','Café & Coast'] as $label)$app->blog()->saveDraft(1,10,null,['title'=>'Topic '.$label,'category'=>$label],0,1);
            $pdo->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status) VALUES(11,2,1,'Other','website_hosting','active','paid');INSERT INTO websites(id,service_id,name,theme_json,site_path,publish_status,builder_enrolled) VALUES(21,11,'Other','{}','/synthetic-unused','draft',1)");
            $app->blog()->saveDraft(2,11,null,['title'=>'Foreign topic','category'=>'Foreign private label'],0,2);
            $before=$pdo->query('SELECT total_changes()')->fetchColumn();
            foreach(['/services/10/articles/new','/services/10/articles/1'] as $path){
                $response=blog_inline_response($app->router()->dispatch(new App\Http\Request('GET',$path,[],[],'',[]),$app));
                test_assert_same(200,$response['status']);
                test_assert_same(['Café & Coast','Garden','Workshop','garden'],article_topic_suggestions($response['body']));
                test_assert_true(str_contains($response['body'],'aria-describedby="article-topic-help" list="article-saved-topics"'));
                test_assert_true(!str_contains($response['body'],'Foreign private label'));
            }
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
            $input=blog_inline_values();$input['_csrf']='expired';$input['category']='Brand new topic';
            $response=blog_inline_request($app,$input,'/services/10/articles/1',false);
            test_assert_same(422,$response['status']);
            test_assert_same(['Café & Coast','Garden','Workshop','garden'],article_topic_suggestions($response['body']));
            test_assert_true(str_contains($response['body'],'value="Brand new topic"'));
            $input['_csrf']='synthetic-article-token';
            test_assert_same(302,blog_inline_request($app,$input,'/services/10/articles/1',false)['status']);
            test_assert_same('Brand new topic',$app->blog()->workspace(1,10,1)['article']['content']['category']);
        }finally{$fixture->cleanup();}
    },
    'editor discloses the existing catalog bound while allowing an unlisted exact topic' => static function (): void {
        [$fixture,$app,$pdo]=blog_inline_fixture();
        try{
            for($n=0;$n<52;$n++)$app->blog()->saveDraft(1,10,null,['title'=>'Draft '.$n,'category'=>sprintf('Topic %03d',$n)],0,1);
            $response=blog_inline_response($app->router()->dispatch(new App\Http\Request('GET','/services/10/articles/1',[],[],'',[]),$app));
            test_assert_count(50,article_topic_suggestions($response['body']));
            test_assert_true(str_contains($response['body'],'first 50 saved topics'));
            test_assert_true(!in_array('Topic 051',article_topic_suggestions($response['body']),true));
            $input=blog_inline_values();$input['category']='Topic 051';
            test_assert_same(302,blog_inline_request($app,$input,'/services/10/articles/1',false)['status']);
            test_assert_same('Topic 051',$app->blog()->workspace(1,10,1)['article']['content']['category']);
        }finally{$fixture->cleanup();}
    },
];
