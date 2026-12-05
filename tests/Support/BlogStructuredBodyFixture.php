<?php

declare(strict_types=1);
namespace Tests\Support;

use App\Http\Request;
use App\Http\Response;
use App\Services\BlogArticleBody;
require_once __DIR__.'/BlogCheckedPublicationFixture.php';

/** Real routed SQLite and managed-upload release topology; no host/provider activation. */
final class BlogStructuredBodyFixture
{
    public readonly BlogCheckedPublicationFixture $source;
    public readonly \App\Application $app;
    public readonly \PDO $pdo;
    public readonly string $image;
    private readonly array $oldSession;
    public function __construct()
    {
        $this->oldSession=$_SESSION??[];$this->source=new BlogCheckedPublicationFixture(true,true);$this->app=$this->source->app;$this->pdo=$this->source->pdo;
        $this->image=dirname($this->source->image).'/'.str_repeat('a',40).'.png';
        file_put_contents($this->image,self::photoBytes());
        $this->pdo->exec("UPDATE website_assets SET public_path='/uploads/service-10/".str_repeat('a',40).".png' WHERE id=1");
        $_SESSION=['_csrf_token'=>'structured-blog-token'];
    }
    public static function photoBytes():string
    {
        return (string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAKAAAABkCAIAAACO1KzYAAABJUlEQVR4nO3RUUlFARQF0ZvEYEbwywxGMsErYBUzmEI2zFkwAQbW8/b+qXDP/ED/GuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4z8fr+3K/P1/tAO8NAAMGDBgw4IvNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBjwWeA/ewuZpkQRwmUAAAAASUVORK5CYII=',true);
    }
    /** @return array{format:int,blocks:list<array<string,mixed>>} */
    public static function document():array
    {
        return ['format'=>1,'blocks'=>[
            ['type'=>'heading','level'=>2,'text'=>'Planning together'],
            ['type'=>'paragraph','text'=>"Authored café & <script>private()</script>\nA second line."],
            ['type'=>'list','ordered'=>false,'items'=>['Understand the scope','Keep the original words']],
            ['type'=>'heading','level'=>3,'text'=>'Next steps'],
            ['type'=>'list','ordered'=>true,'items'=>['Review the proposal','Agree a date']],
            ['type'=>'image','asset_id'=>1,'alt_text'=>'Authored planning photo','caption'=>"Our first plan\nCaption detail."],
            ['type'=>'paragraph','text'=>'Finish with a clear next step.'],
        ]];
    }
    /** @param array<mixed>|null $document @return array<mixed> */
    public function input(?array $document=null,int $revision=0):array
    {
        return ['_csrf'=>'structured-blog-token','revision'=>(string)$revision,'title'=>'A complete planning guide','slug'=>'planning-guide',
            'summary'=>'Saved article introduction.','body_mode'=>'structured','body_blocks'=>BlogArticleBody::editorRows($document??self::document()),
            'author_name'=>'Fixture author','category'=>'Planning','asset_id'=>'','alt_text'=>'','seo_title'=>'Planning guide','seo_description'=>'A synthetic planning article.'];
    }
    /** @return array{status:int,headers:array<mixed>,body:string} */
    public function dispatch(string $method,string $path,array $body=[],array $query=[],array $server=[]):array
    {
        static $router=null;$router??=(static fn()=>(require dirname(__DIR__,2).'/bootstrap/app.php'))()->router();
        $response=$router->dispatch(new Request($method,$path,$query,$body,'',$server),$this->app);
        $read=static fn(string $name):mixed=>(new \ReflectionProperty(Response::class,$name))->getValue($response);
        return ['status'=>$read('status'),'headers'=>$read('headers'),'body'=>$read('body')];
    }
    /** @return array<mixed> */
    public function state():array
    {
        $result=[];foreach(['website_articles','website_article_revisions','website_blog_publication_plans','website_blog_checked_releases','website_blog_release_heads','website_blog_scheduled_releases','audit_logs','jobs'] as $table) {
            $result[$table]=$this->pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(\PDO::FETCH_ASSOC);
        }return $result;
    }
    public function close():void { $this->source->close();$_SESSION=$this->oldSession; }
}
