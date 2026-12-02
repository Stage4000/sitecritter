<?php
declare(strict_types=1);
require_once __DIR__.'/BlogFixture.php';

function blog_inline_fixture(): array
{
    [$fixture,$source,$pdo]=blog_fixture();
    $identity=new class extends App\Services\AuthService {
        public ?array $current=['id'=>1,'customer_id'=>1,'name'=>'Synthetic article owner','roles'=>['customer']];
        public ?array $next=null;
        public function __construct() {}
        public function user():?array { return $this->current; }
        public function refreshUser():?array {
            $current=$this->current;
            if ($this->next!==null) { $this->current=$this->next; $this->next=null; }
            return $current;
        }
    };
    $config=$source->config();$config['paths']['views']=dirname(__DIR__,2).'/views';$config['name']='SiteCritter fixture';
    $app=new class($config,$identity,$source) extends App\Application {
        public function __construct(array $config,public App\Services\AuthService $identity,private App\Application $source) { parent::__construct($config); }
        public function auth():App\Services\AuthService { return $this->identity; }
        public function db():App\Database\Database { return $this->source->db(); }
        public function blog():App\Services\BlogService { return $this->source->blog(); }
    };
    $app->router()->get('/services/{id}/articles/new',[App\Controllers\BlogController::class,'create']);
    $app->router()->post('/services/{id}/articles/new',[App\Controllers\BlogController::class,'saveNew']);
    $app->router()->get('/services/{id}/articles/{articleId}/preview',[App\Controllers\BlogController::class,'preview']);
    $app->router()->get('/services/{id}/articles/{articleId}',[App\Controllers\BlogController::class,'edit']);
    $app->router()->post('/services/{id}/articles/{articleId}',[App\Controllers\BlogController::class,'save']);
    $app->router()->get('/services/{id}/articles',[App\Controllers\BlogController::class,'index']);
    $app->blog()->saveDraft(1,10,null,['title'=>'Saved article','body'=>'Saved article body','slug'=>'saved-article','category'=>'Workshop'],0,1);
    $pdo->exec("INSERT INTO website_blog_publication_plans VALUES(1,1,1,'2027-01-01T12:00','UTC','2027-01-01 12:00:00',0)");
    file_put_contents($fixture->root.'/published/synthetic-live.html','Unchanged synthetic public page');
    $_SESSION=['_csrf_token'=>'synthetic-article-token'];
    return [$fixture,$app,$pdo];
}

function blog_inline_request($app,array $form,string $path='/services/10/articles/1',bool $json=true):array
{
    $response=$app->router()->dispatch(new App\Http\Request('POST',$path,[],$form,'',$json?['HTTP_ACCEPT'=>'application/json']:[]),$app);
    return blog_inline_response($response);
}

function blog_inline_response(App\Http\Response $response):array
{
    $result=[];
    foreach (['status','headers','body'] as $key) $result[$key]=(new ReflectionProperty($response,$key))->getValue($response);
    return $result;
}

function blog_inline_values():array
{
    return ['title'=>' Updated article ','body'=>' Updated private article body ','slug'=>'','summary'=>' Brief introduction ',
        'seo_title'=>' Search title ','seo_description'=>' Search description ','author_name'=>' Author ','category'=>' Coast ',
        'asset_id'=>'1','alt_text'=>' A synthetic photo ','revision'=>'1','draft_identity'=>'1:1:10:20:1',
        '_csrf'=>'synthetic-article-token','draft_request_id'=>str_repeat('b',32)];
}
