<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Controllers\BlogController;
use App\Http\Request;
use App\Services\AuthService;
use App\Services\BlogPublicationTimePreview;
use DateTimeImmutable;
use PDO;
require_once __DIR__.'/BlogDraftInlineFixture.php';

final class BlogApprovalFixture
{
    public readonly BuilderSocialLinksFixture $source;
    public Application $base;
    public Application $app;
    public PDO $pdo;
    public DateTimeImmutable $clock;

    public function __construct()
    {
        [$this->source,$this->base,$this->pdo]=\blog_inline_fixture();
        $this->clock=new DateTimeImmutable('2030-04-11T12:00:00Z');
        foreach(['050_blog_checked_releases.sql','051_blog_scheduled_releases.sql'] as $name){
            $sql=file_get_contents(dirname(__DIR__,2).'/migrations/'.$name);
            $this->pdo->exec(str_replace([' ENGINE=InnoDB','KEY idx_blog_schedules_due (status, planned_at_utc, article_id),'],'',$sql));
        }
        $this->app=new class($this->base,$this) extends Application {
            public function __construct(private readonly Application $source,private readonly BlogApprovalFixture $fixture){parent::__construct($source->config());}
            public function db():\App\Database\Database{return $this->source->db();}
            public function auth():AuthService{return $this->source->auth();}
            public function blog():\App\Services\BlogService{return $this->source->blog();}
            public function resolve(string $class):object{return $class===BlogController::class?new BlogController($this,$this->fixture->clock):parent::resolve($class);}
        };
        $this->app->router()->get('/services/{id}/articles/time-preview',[BlogController::class,'timePreview']);
        $this->app->router()->get('/services/{id}/articles/{articleId}/preview',[BlogController::class,'preview']);
        $this->app->router()->get('/services/{id}/articles',[BlogController::class,'index']);
    }

    public function record(string $title,string $local='2030-04-20T09:00',string $topic='Garden',string $status='scheduled'):int
    {
        $id=$this->app->blog()->saveDraft(1,10,null,['title'=>$title,'body'=>'Private approval body','category'=>$topic],0,1);
        $now=new DateTimeImmutable('2030-04-01Z');
        $check=(new BlogPublicationTimePreview())->check($local,'UTC',$now);
        $this->app->blog()->savePublicationPlan(1,10,$id,1,0,['localTime'=>$local,'timezone'=>'UTC','checkedUtc'=>$check['instants'][0]['utc']],1,$now);
        $this->pdo->prepare('INSERT INTO website_blog_scheduled_releases VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id,str_pad((string)$id,32,'a'),20,10,1,1,1,1,0,str_repeat('b',64),str_replace('T',' ',$local).':00',$status,null]);
        return $id;
    }

    /** @return array<mixed> */
    public function get(string $url):array
    {
        parse_str((string)parse_url($url,PHP_URL_QUERY),$query);$_SERVER['REQUEST_URI']=$url;
        $request=new Request('GET',(string)parse_url($url,PHP_URL_PATH),$query,[],'',[]);
        return \blog_inline_response($this->app->router()->dispatch($request,$this->app));
    }

    /** @return array<mixed> */
    public function state():array
    {
        $out=[];
        foreach(['website_articles','website_article_revisions','website_blog_publication_plans','website_blog_scheduled_releases',
            'website_blog_checked_releases','website_blog_release_heads','audit_logs'] as $table)$out[$table]=$this->pdo->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);
        $out['public']=hash_file('sha256',$this->source->root.'/published/synthetic-live.html');
        return $out;
    }
    public function close():void{$this->source->cleanup();}
}
