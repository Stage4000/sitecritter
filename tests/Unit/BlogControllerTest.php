<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogFixture.php';
return [
'Actual article controller refreshes identity checks CSRF preserves conflicts and previews saved state'=>static function():void{
[$fixture,$real,$pdo]=blog_fixture();try{
$auth=new class extends App\Services\AuthService{public ?array $fresh=['id'=>1,'customer_id'=>1,'roles'=>['customer']];public int $calls=0;public function __construct(){}public function refreshUser():?array{$this->calls++;return $this->fresh;}};
$app=new class($auth,$real->blog()) extends App\Application{public array $captured=[];public function __construct(private readonly App\Services\AuthService $fake,private readonly App\Services\BlogService $service){parent::__construct([]);}public function auth():App\Services\AuthService{return $this->fake;}public function blog():App\Services\BlogService{return $this->service;}public function render(string $template,array $data=[],int $status=200):App\Http\Response{$this->captured=[$template,$data,$status];return new App\Http\Response('fixture',$status);}};
$c=new App\Controllers\BlogController($app);$_SESSION['_csrf_token']='synthetic-csrf';
$input=['title'=>'Synthetic article','body'=>'','slug'=>'','summary'=>'','seo_title'=>'','seo_description'=>'','author_name'=>'','category'=>'','asset_id'=>'','alt_text'=>'','revision'=>'0','_csrf'=>'wrong'];
$post=static fn(array $body,?int $id=null)=>new App\Http\Request('POST','/synthetic',[],$body,'',[],[],array_filter(['id'=>'10','articleId'=>$id===null?null:(string)$id],static fn($v)=>$v!==null));
$c->saveNew($post($input));test_assert_same(422,$app->captured[2]);test_assert_same(false,$app->captured[1]['recoveryRequired']);test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn());
$input['_csrf']='synthetic-csrf';$c->saveNew($post($input));test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_articles')->fetchColumn());$id=(int)$pdo->query('SELECT id FROM website_articles')->fetchColumn();
$input['title']='Preserve my conflicting edits';$c->save($post($input,$id));test_assert_same(409,$app->captured[2]);test_assert_same(true,$app->captured[1]['recoveryRequired']);test_assert_same('Preserve my conflicting edits',$app->captured[1]['values']['title']);test_assert_same(0,$app->captured[1]['revision']);
$input['revision']='';$c->save($post($input,$id));test_assert_same(422,$app->captured[2]);test_assert_same(true,$app->captured[1]['recoveryRequired']);
$input['revision']='0';$input['_csrf']='wrong';$c->save($post($input,$id));test_assert_same(422,$app->captured[2]);test_assert_same(false,$app->captured[1]['recoveryRequired']);test_assert_same(0,$app->captured[1]['revision']);
$input['_csrf']='synthetic-csrf';
$input['revision']='1';$input['asset_id']='2';$c->save($post($input,$id));test_assert_same(422,$app->captured[2]);test_assert_same(false,$app->captured[1]['recoveryRequired']);test_assert_same(1,(int)$pdo->query('SELECT revision FROM website_articles')->fetchColumn());
$pdo->exec("CREATE TRIGGER reject_fixture_article_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'fixture storage failure'); END");
$input['asset_id']='';$c->save($post($input,$id));test_assert_same(503,$app->captured[2]);test_assert_same(true,$app->captured[1]['recoveryRequired']);
$input['revision']='0';$c->saveNew($post($input));test_assert_same(503,$app->captured[2]);test_assert_same(true,$app->captured[1]['recoveryRequired']);test_assert_same('Preserve my conflicting edits',$app->captured[1]['values']['title']);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
$c->preview(new App\Http\Request('GET','/preview',[],[],'',[],[],['id'=>'10','articleId'=>(string)$id]));test_assert_same('customer/article-preview',$app->captured[0]);test_assert_same('Synthetic article',$app->captured[1]['article']['content']['title']);
$auth->fresh=['id'=>1,'customer_id'=>1,'roles'=>['member']];
$query=new App\Http\Request('GET','/articles',[],[],'',[],[],['id'=>'10','articleId'=>(string)$id]);
$input['revision']='1';
$changes=$pdo->query('SELECT total_changes()')->fetchColumn();
foreach (['index','create','edit','preview'] as $action) {
    $c->$action($query);
    test_assert_same(['customer/articles-unavailable',[],404],$app->captured);
}
$c->saveNew($post(array_replace($input,['revision'=>'0'])));
test_assert_same(['customer/articles-unavailable',[],404],$app->captured);
$c->save($post($input,$id));
test_assert_same(['customer/articles-unavailable',[],404],$app->captured);
test_assert_same($changes,$pdo->query('SELECT total_changes()')->fetchColumn());
$auth->fresh=['id'=>1,'customer_id'=>1,'roles'=>['customer']];
$pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
$changes=$pdo->query('SELECT total_changes()')->fetchColumn();
$c->save($post($input,$id));
test_assert_same(422,$app->captured[2]);
test_assert_same($changes,$pdo->query('SELECT total_changes()')->fetchColumn());
$auth->fresh=['id'=>2,'customer_id'=>2,'roles'=>['customer']];$c->save($post($input,$id));test_assert_same(404,$app->captured[2]);
$auth->fresh=null;$changes=$pdo->query('SELECT total_changes()')->fetchColumn();$c->save($post($input,$id));test_assert_same($changes,$pdo->query('SELECT total_changes()')->fetchColumn());test_assert_same(18,$auth->calls);
}finally{$fixture->cleanup();}
},
];
