<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogDraftInlineFixture.php';

/** @return array<mixed> */
function copy_start_get(App\Application $app, array $query): array
{
    return blog_inline_response($app->router()->dispatch(new App\Http\Request('GET','/services/10/articles/new',$query,[],'',[]),$app));
}

return [
    'starting from an owned historical version prefills an independent unsaved form without any writes' => static function (): void {
        [$fixture,$app,$pdo]=blog_inline_fixture();
        try {
            $old=blog_inline_values();$old['title']='Original <story>';$old['body']='Private source body';$old['slug']='original-story';
            $app->blog()->saveDraft(1,10,1,$old,1,1);
            $app->blog()->saveDraft(1,10,1,['title'=>'Later source','body'=>'Later saved body'],2,1);
            $before=$pdo->query('SELECT total_changes()')->fetchColumn();$session=$_SESSION;
            $result=copy_start_get($app,['from_article'=>'1','from_version'=>'2']);
            test_assert_same(200,$result['status']);
            test_assert_same('private, no-store',$result['headers']['Cache-Control']);
            test_assert_true(str_contains($result['body'],'Unsaved copy of saved version 2: Original &lt;story&gt;'));
            test_assert_true(str_contains($result['body'],'name="title" maxlength="200" required value="Copy of Original &lt;story&gt;"'));
            test_assert_true(str_contains($result['body'],'Private source body'));
            test_assert_true(!str_contains($result['body'],'Later saved body'));
            test_assert_true(str_contains($result['body'],'name="revision" value="0"'));
            test_assert_true(str_contains($result['body'],'action="/services/10/articles/new"'));
            test_assert_true(str_contains($result['body'],'data-unsaved="true"'));
            test_assert_true(str_contains($result['body'],'value="1" selected'));
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same($session,$_SESSION);
            test_assert_true(!str_contains(json_encode($_SESSION),'Private source body'));
            $copy=$old;$copy['title']='A separate article';$copy['slug']='separate-article';$copy['revision']='0';
            $result=blog_inline_request($app,$copy,'/services/10/articles/new',false);
            test_assert_same(302,$result['status']);
            test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn());
            test_assert_same(3,(int)$pdo->query('SELECT revision FROM website_articles WHERE id=1')->fetchColumn());
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_publication_plans')->fetchColumn());
            test_assert_same('Unchanged synthetic public page',file_get_contents($fixture->root.'/published/synthetic-live.html'));
        }finally{$fixture->cleanup();}
    },
    'copy-start keeps Unicode titles within the existing byte limit and clearly omits a missing saved photo' => static function (): void {
        [$fixture,$app,$pdo]=blog_inline_fixture();
        try {
            $app->blog()->saveDraft(1,10,1,['title'=>str_repeat('é',100),'slug'=>'unicode-source','body'=>'Source body','asset_id'=>'1','alt_text'=>'Unavailable photo description'],1,1);
            $pdo->exec('DELETE FROM website_assets WHERE id=1');
            $result=copy_start_get($app,['from_article'=>'1','from_version'=>'2']);
            test_assert_same(200,$result['status']);
            test_assert_same('private, no-store',$result['headers']['Cache-Control']);
            test_assert_same(1,preg_match('/name="title" maxlength="200" required value="([^"]*)"/',$result['body'],$match));
            $title=html_entity_decode($match[1],ENT_QUOTES|ENT_HTML5,'UTF-8');
            test_assert_same(200,strlen($title));test_assert_same(1,preg_match('//u',$title));
            test_assert_true(str_contains($result['body'],'copy starts without that photo or its description'));
            test_assert_true(str_contains($result['body'],'name="alt_text" maxlength="255" value=""'));
            test_assert_true(!str_contains($result['body'],'Unavailable photo description'));
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'copy-start rejects missing malformed foreign revoked or unauthorized sources without writes' => static function (): void {
        [$fixture,$app,$pdo]=blog_inline_fixture();
        try {
            $before=$pdo->query('SELECT total_changes()')->fetchColumn();
            foreach ([['from_article'=>'1'],['from_version'=>'1'],['from_article'=>'0','from_version'=>'1'],['from_article'=>['1'],'from_version'=>'1'],['from_article'=>'1','from_version'=>'999'],['from_article'=>'999','from_version'=>'1']] as $query) {
                test_assert_same(404,copy_start_get($app,$query)['status']);
            }
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
            $app->identity->current=['id'=>2,'customer_id'=>2,'name'=>'Other customer','roles'=>['customer']];
            $result=copy_start_get($app,['from_article'=>'1','from_version'=>'1']);
            test_assert_same(404,$result['status']);test_assert_true(!str_contains($result['body'],'Saved article body'));
            $app->identity->current=['id'=>1,'customer_id'=>1,'name'=>'Synthetic owner','roles'=>['customer']];
            $pdo->exec('UPDATE websites SET builder_enrolled=0');$before=$pdo->query('SELECT total_changes()')->fetchColumn();
            test_assert_same(404,copy_start_get($app,['from_article'=>'1','from_version'=>'1'])['status']);
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
];
