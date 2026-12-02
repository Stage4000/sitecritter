<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogFixture.php';

function blog_layout_inline_case(callable $work): void
{
    [$fixture,$real,$pdo]=blog_fixture();
    try {
        $auth=new class extends App\Services\AuthService {
            public ?array $current=['id'=>1,'customer_id'=>1,'roles'=>['customer']];
            public int $reads=0;
            public mixed $onRead=null;
            public function __construct() {}
            public function refreshUser(): ?array { ++$this->reads;if($this->onRead)($this->onRead)($this->reads);return $this->current; }
        };
        $app=new class($auth,$real->blog()) extends App\Application {
            public function __construct(private App\Services\AuthService $identity,private App\Services\BlogService $blogService){parent::__construct([]);}
            public function auth():App\Services\AuthService{return $this->identity;}
            public function blog():App\Services\BlogService{return $this->blogService;}
        };
        $controller=new App\Controllers\BlogController($app);
        $_SESSION['_csrf_token']='fixture-layout-inline';
        $post=static function(array $changes=[],array $query=[])use($controller):array{
            $body=array_merge(['_csrf'=>'fixture-layout-inline','layout_identity'=>'1:1:10:20','revision'=>'0','layout'=>'feature'],$changes);
            $response=$controller->saveLayout(new App\Http\Request('POST','/services/10/builder/blog-layout',$query,$body,'',['HTTP_ACCEPT'=>'application/json'],[],['id'=>'10']));
            $read=static fn(string $key):mixed=>(new ReflectionProperty(App\Http\Response::class,$key))->getValue($response);
            test_assert_same('no-store',$read('headers')['Cache-Control']);
            test_assert_true(str_starts_with($read('headers')['Content-Type'],'application/json'));
            return ['status'=>$read('status'),'body'=>$read('body'),'json'=>json_decode($read('body'),true,32,JSON_THROW_ON_ERROR)];
        };
        $work($post,$pdo,$auth,$real,$fixture);
    } finally { $fixture->cleanup(); }
}
return [
    'Blog layout JSON returns only a scoped public receipt and keeps publication separate'=>static function():void{
        blog_layout_inline_case(static function($post,$pdo,$auth,$real,$fixture):void{
            $real->blog()->saveDraft(1,10,null,['title'=>'Private article title','body'=>'Private article body'],0,1);
            $published=scandir($fixture->root.'/published');$jobs=(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
            $result=$post();test_assert_same(200,$result['status']);
            test_assert_same(['ok'=>true,'snapshot'=>['identity'=>'1:1:10:20','revision'=>'1','values'=>['layout'=>'feature','show_details'=>false]]],$result['json']);
            test_assert_true(!str_contains($result['body'],'Private article'));
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
            test_assert_same($jobs,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());test_assert_same($published,scandir($fixture->root.'/published'));
        });
    },
    'Blog layout scoped repeats preserve immutable versions and audits while legacy revisions stay strict'=>static function():void{
        blog_layout_inline_case(static function($post,$pdo,$auth,$real):void{
            $post();$audit=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            test_assert_same('1',$post()['json']['snapshot']['revision']);
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
            test_assert_same($audit,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            test_assert_throws(fn()=>$real->blog()->saveLayout(1,10,0,'feature',false,1),App\Services\BlogConflict::class);
            test_assert_same(409,$post(['revision'=>'2'])['status']);
            $conflict=$post(['layout'=>'reading','show_details'=>'1']);test_assert_same(409,$conflict['status']);
            test_assert_same(['identity'=>'1:1:10:20','revision'=>'1','values'=>['layout'=>'feature','show_details'=>false]],$conflict['json']['current']);
        });
    },
    'Blog layout rejects malformed body choices versions CSRF and identity without query fallback'=>static function():void{
        blog_layout_inline_case(static function($post,$pdo):void{
            foreach([['layout'=>['feature']],['layout'=>'unknown'],['show_details'=>true],['show_details'=>[]],['revision'=>'01'],['revision'=>'+1'],['revision'=>'1.0'],['revision'=>[]],['revision'=>'9223372036854775808']] as $change){test_assert_same(422,$post($change)['status']);}
            test_assert_same(419,$post(['_csrf'=>null],['_csrf'=>'fixture-layout-inline'])['status']);
            test_assert_same(403,$post(['layout_identity'=>null],['layout_identity'=>'1:1:10:20'])['status']);
            test_assert_same(422,$post(['revision'=>null],['revision'=>'0'])['status']);
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
        });
    },
    'Blog layout checks the current active customer role within its transaction'=>static function():void{
        blog_layout_inline_case(static function($post,$pdo):void{
            foreach(['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET customer_id=2 WHERE id=1','DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles VALUES(1,2)'] as $change){
                $pdo->exec($change);test_assert_same(403,$post()['status']);
                $pdo->exec('UPDATE users SET is_active=1,customer_id=1 WHERE id=1;DELETE FROM user_roles WHERE user_id=1;INSERT INTO user_roles VALUES(1,1)');
            }
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
        });
    },
    'Blog layout refreshes the original actor and account again inside the locked save'=>static function():void{
        blog_layout_inline_case(static function($post,$pdo,$auth):void{
            $auth->onRead=static function(int $reads)use($auth):void{if($reads===2)$auth->current=['id'=>2,'customer_id'=>1,'roles'=>['customer']];};
            test_assert_same(403,$post()['status']);test_assert_same(2,$auth->reads);
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
        });
    },
    'Blog layout refuses old account forms wrong websites and revoked Builder enrollment'=>static function():void{
        blog_layout_inline_case(static function($post,$pdo,$auth,$real):void{
            $auth->current=['id'=>2,'customer_id'=>1,'roles'=>['customer']];test_assert_same(403,$post()['status']);
            $auth->current=['id'=>1,'customer_id'=>1,'roles'=>['admin','customer']];test_assert_same(403,$post()['status']);
            $auth->current=['id'=>1,'customer_id'=>1,'roles'=>[]];test_assert_same(404,$post()['status']);
            $auth->current=null;test_assert_same(401,$post()['status']);
            $auth->current=['id'=>2,'customer_id'=>2,'roles'=>['customer']];test_assert_same(404,$post()['status']);
            $auth->current=['id'=>1,'customer_id'=>1,'roles'=>['customer']];
            test_assert_throws(fn()=>$real->blog()->saveLayout(1,10,0,'feature',false,1,21),DomainException::class);
            $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');test_assert_same(404,$post()['status']);
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
        });
    },
    'Blog layout audit failure rolls back the immutable version without exposing storage errors'=>static function():void{
        blog_layout_inline_case(static function($post,$pdo):void{
            $post();$pdo->exec("CREATE TRIGGER fail_layout_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'private-layout-storage-fault'); END");
            $result=$post(['revision'=>'1','layout'=>'reading','show_details'=>'1']);test_assert_same(503,$result['status']);
            test_assert_true(!str_contains($result['body'],'private-layout-storage-fault'));
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
            test_assert_same('feature',$pdo->query('SELECT layout FROM website_blog_layouts ORDER BY revision DESC LIMIT 1')->fetchColumn());
        });
    },
    'Blog layout receipts preserve revision integers above JavaScript number precision'=>static function():void{
        blog_layout_inline_case(static function($post,$pdo):void{
            $post();$pdo->exec('UPDATE website_blog_layouts SET revision=9007199254740993 WHERE website_id=20');
            $result=$post(['revision'=>'9007199254740993','layout'=>'reading','show_details'=>'1']);
            test_assert_same(200,$result['status']);test_assert_same('9007199254740994',$result['json']['snapshot']['revision']);
            test_assert_same('9007199254740994',(string)$pdo->query('SELECT MAX(revision) FROM website_blog_layouts')->fetchColumn());
        });
    },
];
