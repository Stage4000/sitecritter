<?php

declare(strict_types=1);
if(PHP_SAPI!=='cli'){exit(1);}
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/BlogFixture.php';
[$fixture,$source,$pdo]=blog_fixture();
try {
    $auth=new class extends App\Services\AuthService {
        public ?array $current=null;
        public function __construct(){}
        public function user():?array{return $this->current;}
    };
    $config=$source->config();$config['paths']['views']=dirname(__DIR__,2).'/views';$config['name']='SiteCritter fixture';
    $app=new class($config,$auth,$source) extends App\Application {
        public function __construct(array $config,private App\Services\AuthService $identity,private App\Application $source){parent::__construct($config);}
        public function auth():App\Services\AuthService{return $this->identity;}
        public function db():App\Database\Database{return $this->source->db();}
        public function blog():App\Services\BlogService{return $this->source->blog();}
    };
    $catalog = $argv[1] ?? 'single';
    if ($catalog === 'studio') {
        foreach ([
            ['title'=>'Before the wheel', 'summary'=>'Choosing a clay body for the table.', 'category'=>'Materials'],
            ['title'=>'The quiet shelf', 'summary'=>'Why a little more drying time can save a handle.', 'category'=>'Process'],
            ['title'=>'A brush of cobalt', 'summary'=>'A blue line follows the curve of a painted pitcher.',
                'category'=>'Studio notes', 'asset_id'=>1, 'alt_text'=>'Blue ceramic pitcher beside a bowl'],
        ] as $story) {
            $source->blog()->saveDraft(1, 10, null, $story + [
                'author_name'=>'Lin & Ari', 'body'=>'Private draft body outside the design sketch.',
            ], 0, 1);
        }
    } elseif ($catalog === 'long') {
        $source->blog()->saveDraft(1, 10, null, [
            'title'=>str_repeat('Irises', 32), 'body'=>'No article body on the settings page.',
            'summary'=>str_repeat('W', 490), 'author_name'=>str_repeat('T', 116),
            'category'=>str_repeat('Q', 75), 'slug'=>'wide',
        ], 0, 1);
    } elseif ($catalog === 'single') {
        $source->blog()->saveDraft(1,10,null,['title'=>'Sample saved article','body'=>'A saved article for a private layout preview.','author_name'=>'Sample writer','category'=>'Workshop'],0,1);
    } elseif ($catalog !== 'empty') {
        throw new RuntimeException('Unknown layout test data.');
    }
    $router=(static fn()=>(require dirname(__DIR__,2).'/bootstrap/app.php')->router())();
    $_SESSION=['_csrf_token'=>'fixture-blog-layout'];
    echo "{\"ready\":true}\n";flush();
    while(($line=fgets(STDIN))!==false){
        $input=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        $customer=$input['customer']??1;
        $auth->current=($input['signedOut']??false)?null:['id'=>$input['actor']??$customer,'customer_id'=>$customer,'name'=>'Sample Blog owner','roles'=>$input['roles']??['customer']];
        if($input['largeRevision']??false){
            $source->blog()->saveLayout(1,10,0,'feature',false,1);
            $pdo->exec('UPDATE website_blog_layouts SET revision=9007199254740993 WHERE website_id=20');
        }
        if($input['failAudit']??false)$pdo->exec("CREATE TRIGGER fail_inline_layout BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'fixture-private-audit-failure'); END");
        try{$response=$router->dispatch(new App\Http\Request($input['method']??'GET',$input['path']??'/services/10/builder/blog-layout',$input['query']??[],$input['form']??[],'',$input['server']??[]),$app);}
        finally{if($input['failAudit']??false)$pdo->exec('DROP TRIGGER fail_inline_layout');}
        $read=static fn(string $key):mixed=>(new ReflectionProperty(App\Http\Response::class,$key))->getValue($response);
        echo json_encode(['status'=>$read('status'),'headers'=>$read('headers'),'body'=>$read('body'),'state'=>[
            'layouts'=>$pdo->query('SELECT revision,layout,show_details FROM website_blog_layouts ORDER BY revision')->fetchAll(PDO::FETCH_ASSOC),
            'layoutAudits'=>(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.layout_saved'")->fetchColumn(),
            'articleRevisions'=>(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn(),
            'jobs'=>(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn(),
            'published'=>scandir($fixture->root.'/published'),
        ]],JSON_THROW_ON_ERROR)."\n";flush();
    }
}finally{$fixture->cleanup();}
