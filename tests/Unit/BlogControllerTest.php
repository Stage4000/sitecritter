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
$auth->fresh=['id'=>2,'customer_id'=>2,'roles'=>['customer']];$c->save($post($input,$id));test_assert_same(404,$app->captured[2]);
$auth->fresh=null;$changes=$pdo->query('SELECT total_changes()')->fetchColumn();$c->save($post($input,$id));test_assert_same($changes,$pdo->query('SELECT total_changes()')->fetchColumn());test_assert_same(11,$auth->calls);
}finally{$fixture->cleanup();}
},
    'Blog photo edits preview same-site media and require an explicit removal of an unavailable saved photo' => static function (): void {
        with_blog_photo_routes(static function (callable $send, PDO $pdo): void {
            $articles = '/services/10/articles';
            $article = $articles . '/1';
            $draft = ['title' => 'Sample draft', 'asset_id' => '1', 'alt_text' => 'Photo "description"', 'revision' => '0',
                '_csrf' => 'blog-photo-token', 'slug' => '', 'summary' => '', 'body' => '', 'seo_title' => '',
                'seo_description' => '', 'author_name' => '', 'category' => ''];
            $pdo->exec("INSERT INTO website_assets (id, website_id, original_name, public_path)
                VALUES (4, 20, 'Replacement', '/uploads/service-10/replacement.webp')");
            $new = $send('GET', $articles . '/new');
            test_assert_same(200, $new['status']);
            test_assert_true(str_contains($new['body'], 'data-photo-path="/uploads/service-10/photo.jpg"'));
            test_assert_true(str_contains($new['body'], 'href="/services/10/builder#builder-media-library"'));
            test_assert_true(!str_contains($new['body'], 'foreign.jpg') && !str_contains($new['body'], 'external.test'));
            $saved = $send('POST', $articles . '/new', $draft);
            test_assert_same(302, $saved['status']);
            test_assert_same($article, $saved['headers']['Location']);
            $current = $send('GET', $article);
            test_assert_true(str_contains($current['body'], 'id="article-photo-image" src="/uploads/service-10/photo.jpg" alt="Photo &quot;description&quot;"'));
            test_assert_same(404, $send('GET', $article, [], 2)['status']);

            $pdo->exec('UPDATE website_assets SET website_id = 999 WHERE id = 1');
            $nonexistent = $send('GET', $article);
            test_assert_true(str_contains($nonexistent['body'], '<details open><summary>Photo and article details'));
            test_assert_true(str_contains($nonexistent['body'], 'value="1" data-photo-unavailable selected'));
            test_assert_true(!str_contains($nonexistent['body'], 'src="/uploads/service-10/photo.jpg"'));
            $changed = ['title' => 'Keep my changes', 'revision' => '1'] + $draft;
            $omitted = $changed;
            unset($omitted['asset_id']);
            foreach ([$omitted, $changed, ['asset_id' => '2'] + $changed, ['asset_id' => '3'] + $changed] as $input) {
                $rejected = $send('POST', $article, $input);
                test_assert_same(422, $rejected['status']);
                test_assert_true(str_contains($rejected['body'], 'Keep my changes'));
            }
            test_assert_same(1, (int) $pdo->query('SELECT revision FROM website_articles')->fetchColumn());
            test_assert_same(302, $send('POST', $article, ['asset_id' => '4'] + $changed)['status']);
            test_assert_true(str_contains($send('GET', $article)['body'], 'src="/uploads/service-10/replacement.webp"'));
            test_assert_same(302, $send('POST', $article, ['revision' => '2', 'asset_id' => ''] + $changed)['status']);
            $removed = $send('GET', $article);
            test_assert_true(str_contains($removed['body'], 'id="article-photo-preview" hidden'));
            $history = $pdo->query('SELECT content_json FROM website_article_revisions ORDER BY revision')->fetchAll(PDO::FETCH_COLUMN);
            test_assert_same([1, 4, null], array_map(static fn (string $json): mixed => json_decode($json, true, 512, JSON_THROW_ON_ERROR)['asset_id'], $history));
        });
    },
];
