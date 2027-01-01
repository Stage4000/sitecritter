<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogFixture.php';

return [
    'article text export preserves saved Unicode and plain text without image files or internal asset ids' => static function (): void {
        [$fixture,$app]=blog_fixture();
        try {
            $id=$app->blog()->saveDraft(1,10,null,['title'=>'Résumé <saved>','body'=>"First paragraph\n\n第二段 <script>literal text</script>",
                'summary'=>'A & B','author_name'=>'Saved author','category'=>'Case Sensitive','alt_text'=>'Photo description','asset_id'=>1,
                'seo_title'=>'Saved search title','seo_description'=>'Saved search description'],0,1);
            $content=$app->blog()->workspace(1,10,$id)['article']['content'];
            $text=App\Services\BlogDraftText::render($content,1);
            foreach(['Résumé <saved>',"First paragraph\n\n第二段 <script>literal text</script>",'A & B','Saved author','Case Sensitive',
                'Photo description','Saved search title','Saved search description','version 1','Unsaved edits, image files and live publication state are not included.']as$expected) test_assert_true(str_contains($text,$expected));
            test_assert_true(!str_contains($text,'asset_id')&&!str_contains($text,'/uploads/')&&!str_contains($text,'&lt;script&gt;'));
            test_assert_throws(fn()=>App\Services\BlogDraftText::render([],1),RuntimeException::class);
        }finally{$fixture->cleanup();}
    },
    'native article text routes select only the authorized current or exact historical saved snapshot' => static function (): void {
        [$fixture,$real,$db]=blog_fixture();
        try {
            $id=$real->blog()->saveDraft(1,10,null,['title'=>'Original saved title','body'=>'Original saved body','asset_id'=>1],0,1);
            $real->blog()->saveDraft(1,10,$id,['title'=>'Current saved title','body'=>'Current saved body'],1,1);
            $auth=new class extends App\Services\AuthService {
                public ?array $fresh=['id'=>1,'customer_id'=>1,'roles'=>['customer']];
                public function __construct(){}
                public function refreshUser():?array{return$this->fresh;}
            };
            $app=new class($auth,$real->blog()) extends App\Application {
                public function __construct(private readonly App\Services\AuthService $identity,private readonly App\Services\BlogService $service){parent::__construct([]);}
                public function auth():App\Services\AuthService{return$this->identity;}
                public function blog():App\Services\BlogService{return$this->service;}
                public function render(string $template,array $data=[],int $status=200):App\Http\Response{return new App\Http\Response('unavailable',$status);}
            };
            $app->router()->get('/services/{id}/articles/{articleId}/download',[App\Controllers\BlogController::class,'download']);
            $app->router()->get('/services/{id}/articles/{articleId}/versions/{version}/download',[App\Controllers\BlogController::class,'download']);
            $get=static fn(string $path,array $query=[])=>$app->router()->dispatch(new App\Http\Request('GET',$path,$query,[],'',[]),$app);
            $field=static fn(App\Http\Response $r,string $key)=>(new ReflectionProperty(App\Http\Response::class,$key))->getValue($r);
            $changes=$db->query('SELECT total_changes()')->fetchColumn();
            $current=$get('/services/10/articles/'.$id.'/download',['title'=>'Unsaved injected title','body'=>'UNSAVED BODY','version'=>'1']);
            test_assert_same(200,$field($current,'status'));
            $headers=$field($current,'headers');
            test_assert_same('text/plain; charset=utf-8',$headers['Content-Type']);
            test_assert_same('nosniff',$headers['X-Content-Type-Options']);
            test_assert_true(str_contains($headers['Cache-Control'],'private, no-store'));
            test_assert_same('attachment; filename="article-'.$id.'-version-2.txt"',$headers['Content-Disposition']);
            test_assert_true(str_contains($field($current,'body'),'Current saved body'));
            test_assert_true(!str_contains($field($current,'body'),'UNSAVED')&&!str_contains($field($current,'body'),'Original saved title'));
            $db->exec('DELETE FROM website_assets WHERE id=1');
            $changes=$db->query('SELECT total_changes()')->fetchColumn();
            $old=$get('/services/10/articles/'.$id.'/versions/1/download');
            test_assert_same(200,$field($old,'status'));
            test_assert_true(str_contains($field($old,'body'),'Original saved body'));
            test_assert_same('attachment; filename="article-'.$id.'-version-1.txt"',$field($old,'headers')['Content-Disposition']);
            test_assert_same($changes,$db->query('SELECT total_changes()')->fetchColumn());
            foreach(['/services/10/articles/'.$id.'/versions/999/download','/services/10/articles/999/download']as$path)test_assert_same(404,$field($get($path),'status'));
            foreach([['id'=>2,'customer_id'=>2,'roles'=>['customer']],['id'=>1,'customer_id'=>1,'roles'=>['member']]]as$user){
                $auth->fresh=$user;test_assert_same(404,$field($get('/services/10/articles/'.$id.'/download'),'status'));
            }
            $auth->fresh=['id'=>1,'customer_id'=>1,'roles'=>['admin']];test_assert_same('/admin',$field($get('/services/10/articles/'.$id.'/download'),'headers')['Location']);
            $blocked = $get('/services/10/articles/'.$id.'/download', ['format' => 'json']);
            test_assert_same(404, $field($blocked, 'status'));
            test_assert_same(null, $field($blocked, 'headers')['Location'] ?? null);
            $auth->fresh=null;test_assert_same('/login',$field($get('/services/10/articles/'.$id.'/download'),'headers')['Location']);
            $expired = $get('/services/10/articles/'.$id.'/download', ['format' => 'json']);
            test_assert_same(401, $field($expired, 'status'));
            test_assert_same(null, $field($expired, 'headers')['Location'] ?? null);
            test_assert_same(null, $field($expired, 'headers')['Content-Disposition'] ?? null);
            test_assert_same('private, no-store', $field($expired, 'headers')['Cache-Control']);
            test_assert_true(!str_contains($field($expired, 'body'), 'Current saved title'));
            test_assert_same($changes,$db->query('SELECT total_changes()')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
];
