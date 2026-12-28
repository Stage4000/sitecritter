<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){exit(1);}
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/BlogFixture.php';
[$fixture,$real,$db]=blog_fixture();
try {
    $id=$real->blog()->saveDraft(1,10,null,['title'=>'Old <script>title</script>','body'=>"Old line\n".str_repeat('LongOldWord',50),'summary'=>'','category'=>'Old topic'],0,1);
    $real->blog()->saveDraft(1,10,$id,['title'=>'Current saved title','body'=>'Current saved body','summary'=>'Current summary','category'=>'0'],1,1);
    $foreign=($argv[2]??'')==='foreign';
    $auth=new class($foreign) extends App\Services\AuthService{
        public function __construct(private bool $foreign){}
        public function refreshUser():?array{return ['id'=>$this->foreign?2:1,'customer_id'=>$this->foreign?2:1,'roles'=>['customer']];}
    };
    $app=new class($auth,$real->blog()) extends App\Application {
        public function __construct(private App\Services\AuthService $fake,private App\Services\BlogService $blog){parent::__construct([]);}
        public function auth():App\Services\AuthService{return $this->fake;}
        public function blog():App\Services\BlogService{return $this->blog;}
        public function render(string $template,array $data=[],int $status=200):App\Http\Response{
            extract($data,EXTR_SKIP);ob_start();try{require dirname(__DIR__,2).'/views/'.$template.'.php';return new App\Http\Response((string)ob_get_contents(),$status);}finally{ob_end_clean();}
        }
    };
    $_SESSION=['_csrf_token'=>'comparison-fixture-token'];
    $before=(int)$db->query('SELECT total_changes()')->fetchColumn();
    $response=(new App\Controllers\BlogController($app))->version(new App\Http\Request('GET','/versions',[],[],'',[],[],['id'=>'10','articleId'=>(string)$id,'version'=>$argv[1]??'1']));
    if((int)$db->query('SELECT total_changes()')->fetchColumn()!==$before){throw new RuntimeException('GET comparison changed stored data.');}
    ob_start();$response->send();$html=(string)ob_get_clean();
    if (($argv[3] ?? '') === 'full-layout' && http_response_code() === 200) {
        $_SERVER['REQUEST_URI']='/services/10/articles/'.(int)$id.'/versions/'.($argv[1]??'1');
        $html=\App\View\DefaultLayout::render($real,$auth->refreshUser(),[],'SiteCritter','Saved version review',null,false,$html);
        test_assert_same($before,(int)$db->query('SELECT total_changes()')->fetchColumn());
    }
    echo json_encode(['html'=>$html,'status'=>http_response_code(),'stored_revision'=>(int)$db->query('SELECT revision FROM website_articles')->fetchColumn()],JSON_THROW_ON_ERROR);
} finally {$fixture->cleanup();}
