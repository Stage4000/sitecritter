<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogDraftInlineFixture.php';
return [
    'Article inline receipts describe the committed canonical draft and preserve publication plans' => static function():void {
        [$fixture,$app,$pdo]=blog_inline_fixture();
        try {
            $plan=$pdo->query('SELECT * FROM website_blog_publication_plans')->fetchAll();$session=$_SESSION;
            $response=blog_inline_request($app,blog_inline_values());$body=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);
            test_assert_same(200,$response['status']);test_assert_same('private, no-store',$response['headers']['Cache-Control']);
            test_assert_same(true,$body['ok']);test_assert_same(str_repeat('b',32),$body['request_id']);test_assert_same('1:1:10:20:1',$body['identity']);
            $receipt=$body['receipt'];test_assert_same('10',$receipt['service_id']);test_assert_same('1',$receipt['article_id']);
            test_assert_same('1',$receipt['previous_revision']);test_assert_same('2',$receipt['revision']);
            test_assert_same('Updated article',$receipt['values']['title']);test_assert_same('updated-article',$receipt['values']['slug']);
            test_assert_same('Updated private article body',$receipt['values']['body']);test_assert_same('1',$receipt['values']['asset_id']);
            $saved=$app->blog()->workspace(1,10,1)['article']['content'];
            foreach($saved as $field=>$value) test_assert_same($value===null?'':(string)$value,$receipt['values'][$field]);
            test_assert_same($plan,$pdo->query('SELECT * FROM website_blog_publication_plans')->fetchAll());test_assert_same($session,$_SESSION);
            test_assert_same('Unchanged synthetic public page',file_get_contents($fixture->root.'/published/synthetic-live.html'));
            $stale=blog_inline_request($app,blog_inline_values());test_assert_same(409,$stale['status']);
            test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
            test_assert_same('2',$receipt['revision']);
        } finally {$fixture->cleanup();}
    },
    'Article inline validation and malformed bindings cannot append a revision' => static function():void {
        [$fixture,$app,$pdo]=blog_inline_fixture();
        try {
            foreach ([['title'=>''],['body'=>[]],['body'=>str_repeat('x',50001)],['slug'=>'../unsafe'],['asset_id'=>'2'],
                ['draft_identity'=>'2:1:10:20:1'],['revision'=>''],['revision'=>'01'],['revision'=>['bad']],['_csrf'=>'wrong'],
                ['draft_request_id'=>[]],['draft_request_id'=>''],['revision'=>'9223372036854775808']] as $change) {
                $r=blog_inline_request($app,array_replace(blog_inline_values(),$change));
                test_assert_true(in_array($r['status'],[403,409,419,422],true));
                $body=json_decode($r['body'],true,32,JSON_THROW_ON_ERROR);test_assert_same(false,$body['ok']);test_assert_true(!isset($body['receipt']));
                test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
            }
        } finally {$fixture->cleanup();}
    },
    'Article inline validation returns fixed field guidance without a saved revision' => static function():void {
        [$fixture,$app,$pdo] = blog_inline_fixture();
        try {
            foreach ([
                [['title'=>''],'Enter an article title.'],
                [['slug'=>'two words'],'Enter a short web address using letters and numbers.'],
                [['asset_id'=>'2'],'Choose a photo from this website. A saved article photo may no longer be available.'],
            ] as [$change,$notice]) {
                $response = blog_inline_request($app,array_replace(blog_inline_values(),$change));
                test_assert_same(422,$response['status']);
                $body = json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);
                test_assert_same(['draft'=>$notice],$body['errors']);
                test_assert_same(isset($change['slug']) ? 'slug' : null, $body['field'] ?? null);
                test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
            }
            $unexpected = new App\Services\BlogDraftValidation('Synthetic internal storage diagnostic.');
            test_assert_same('The draft was not saved. Check the title, web address, body and photo. Your edits are still available.',
                App\Services\BlogDraftSaveNotice::forValidation($unexpected));
        } finally { $fixture->cleanup(); }
    },
    'Article field limits use submitted bytes without exposing private copy or changing the draft' => static function():void {
        [$fixture, $app, $pdo] = blog_inline_fixture();
        try {
            $limits = ['title'=>200, 'slug'=>150, 'summary'=>500, 'seo_title'=>200, 'seo_description'=>500, 'author_name'=>120, 'category'=>80, 'alt_text'=>255];
            foreach ($limits as $field => $limit) {
                $exact = 'private-' . str_repeat('x', $limit - 8);
                test_assert_same([], App\Services\BlogDraftValidation::overLimit([$field => $exact]));
                $fields = array_replace(blog_inline_values(), [$field => $exact . '庭']);
                $response = blog_inline_request($app, $fields);
                test_assert_same(422, $response['status']);
                $reply = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR);
                test_assert_same($field, $reply['field']);
                test_assert_true(str_contains($reply['errors']['draft'], ($limit + 3) . ' of ' . $limit . ' bytes'));
                test_assert_true(!str_contains($response['body'], 'private-'));
                $native = blog_inline_request($app, $fields, json: false);
                test_assert_same(422, $native['status']);
                test_assert_true(str_contains($native['body'], 'href="#article-correct-' . $field . '"'));
                test_assert_true(str_contains($native['body'], 'id="article-correct-' . $field . '"'));
                test_assert_true(str_contains($native['body'], 'aria-errormessage="article-limit-' . $field . '"'));
            }
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
        } finally { $fixture->cleanup(); }
    },
    'Article inline transaction failures never acknowledge partial or uncommitted drafts' => static function():void {
        foreach(['revision','pointer','audit','commit'] as $failure) {
            [$fixture,$app,$pdo]=blog_inline_fixture();
            try {
                $before=[];foreach(['website_articles','website_article_revisions','audit_logs','website_blog_publication_plans'] as $table) $before[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();
                if($failure==='commit') {
                    $pdo->exec('PRAGMA foreign_keys=ON');$pdo->exec('CREATE TABLE commit_probe (customer_id INTEGER REFERENCES customers(id) DEFERRABLE INITIALLY DEFERRED)');
                    $pdo->exec('CREATE TRIGGER reject_inline_article AFTER INSERT ON audit_logs BEGIN INSERT INTO commit_probe VALUES(999); END');
                } else {
                    [$verb,$table]=match($failure){'revision'=>['INSERT','website_article_revisions'],'pointer'=>['UPDATE','website_articles'],default=>['INSERT','audit_logs']};
                    $pdo->exec('CREATE TRIGGER reject_inline_article BEFORE '.$verb.' ON '.$table." BEGIN SELECT RAISE(ABORT,'PRIVATE-SQL-DETAIL'); END");
                }
                $r=blog_inline_request($app,blog_inline_values());test_assert_same(503,$r['status']);
                test_assert_true(!str_contains($r['body'],'PRIVATE-SQL-DETAIL')&&!isset(json_decode($r['body'],true)['receipt']));
                test_assert_same(false,$pdo->inTransaction());foreach($before as $table=>$rows)test_assert_same($rows,$pdo->query('SELECT * FROM '.$table)->fetchAll());
            } finally {$fixture->cleanup();}
        }
    },
    'Article inline saves deny changed sessions and site actor ownership or enrollment' => static function():void {
        foreach(['signed-out','admin','foreign','other-actor','during-write','revoked','moved','disabled','wrong-article'] as $failure) {
            [$fixture,$app,$pdo]=blog_inline_fixture();
            try {
                $path='/services/10/articles/1';
                if($failure==='signed-out')$app->identity->current=null;
                elseif($failure==='admin')$app->identity->current=['id'=>1,'customer_id'=>1,'roles'=>['customer','admin']];
                elseif($failure==='foreign')$app->identity->current=['id'=>2,'customer_id'=>2,'roles'=>['customer']];
                elseif($failure==='other-actor')$app->identity->current=['id'=>2,'customer_id'=>1,'roles'=>['customer']];
                elseif($failure==='during-write')$app->identity->next=['id'=>2,'customer_id'=>2,'roles'=>['customer']];
                elseif($failure==='revoked')$pdo->exec('UPDATE websites SET builder_enrolled=0');
                elseif($failure==='moved')$pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
                elseif($failure==='disabled')$pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
                else $path='/services/10/articles/999';
                $r=blog_inline_request($app,blog_inline_values(),$path);test_assert_true(in_array($r['status'],[401,403,404],true),$failure);
                test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
                test_assert_same(false,$pdo->inTransaction());
            } finally {$fixture->cleanup();}
        }
    },
];
