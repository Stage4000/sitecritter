<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogFixture.php';
return ['Version restoration controller requires explicit confirmation CSRF and exact current revision'=>static function():void{
[$f,$real,$db]=blog_fixture();try{
$id=$real->blog()->saveDraft(1,10,null,['title'=>'Old title'],0,1);$real->blog()->saveDraft(1,10,$id,['title'=>'Current title'],1,1);
$auth=new class extends App\Services\AuthService{public ?array $fresh=['id'=>1,'customer_id'=>1,'roles'=>['customer']];public function __construct(){}public function refreshUser():?array{return $this->fresh;}};
$app=new class($auth,$real->blog()) extends App\Application{public array $captured=[];public function __construct(private readonly App\Services\AuthService $fake,private readonly App\Services\BlogService $service){parent::__construct([]);}public function auth():App\Services\AuthService{return $this->fake;}public function blog():App\Services\BlogService{return $this->service;}public function render(string $template,array $data=[],int $status=200):App\Http\Response{$this->captured=[$template,$data,$status];return new App\Http\Response('fixture',$status);}};
$c=new App\Controllers\BlogController($app);$_SESSION['_csrf_token']='synthetic';$request=static fn(array $body=[])=>new App\Http\Request('POST','/restore',[],$body,'',[],[],['id'=>'10','articleId'=>(string)$id,'version'=>'1']);
$c->version($request());test_assert_same('Old title',$app->captured[1]['article']['content']['title']);test_assert_same(2,$app->captured[1]['currentRevision']);
$c->restore($request(['_csrf'=>'synthetic','current_revision'=>'2']));test_assert_same(422,$app->captured[2]);test_assert_same(2,(int)$db->query('SELECT revision FROM website_articles')->fetchColumn());
$c->restore($request(['_csrf'=>'wrong','confirm_restore'=>'1','current_revision'=>'2']));test_assert_same(422,$app->captured[2]);
$c->restore($request(['_csrf'=>'synthetic','confirm_restore'=>'1','current_revision'=>'1']));test_assert_same(409,$app->captured[2]);test_assert_same(false,$app->captured[1]['canRestore']);
$c->restore($request(['_csrf'=>'synthetic','confirm_restore'=>'1','current_revision'=>'2']));test_assert_same(3,(int)$db->query('SELECT revision FROM website_articles')->fetchColumn());test_assert_same('Old title',$real->blog()->workspace(1,10,$id)['article']['content']['title']);
$auth->fresh=['id'=>1,'customer_id'=>1,'roles'=>['member']];
$changes=$db->query('SELECT total_changes()')->fetchColumn();
$c->version($request());
test_assert_same(['customer/articles-unavailable',[],404],$app->captured);
$c->restore($request(['_csrf'=>'synthetic','confirm_restore'=>'1','current_revision'=>'3']));
test_assert_same(['customer/articles-unavailable',[],404],$app->captured);
test_assert_same($changes,$db->query('SELECT total_changes()')->fetchColumn());
$auth->fresh=['id'=>2,'customer_id'=>2,'roles'=>['customer']];$c->version($request());test_assert_same(404,$app->captured[2]);test_assert_same(3,(int)$db->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
}finally{$f->cleanup();}}];
