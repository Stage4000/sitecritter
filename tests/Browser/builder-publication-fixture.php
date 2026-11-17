<?php
declare(strict_types=1);
use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BuilderRedirectPublication;
use Tests\Support\BuilderPublicationFixture;
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
$fixture = new BuilderPublicationFixture();
try {
    $service = in_array('--apache', $argv, true) ? 1 : 10;
    $config = $fixture->app->config();
    if ($service === 1) {
        $fixture->app->db()->pdo()->exec('UPDATE services SET id=1 WHERE id=10; UPDATE websites SET service_id=1 WHERE id=20; UPDATE domains SET service_id=1 WHERE service_id=10');
        $config['builder']['release_bindings'][1] = $config['builder']['release_bindings'][10]; unset($config['builder']['release_bindings'][10]);
        $fixture->app->builder()->saveDraft(1,1,$fixture->source->homePageId,['title'=>'Release fixture home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'Release fixture home','hero_body'=>'Welcome to this sample site.'],null);
        $fixture->app->builder()->saveDraft(1,1,$fixture->source->contactPageId,['title'=>'Previous contact destination','slug'=>'/contact','hero_heading'=>'Previous contact destination','hero_body'=>'Find the sample office at this address.'],null);
        $fixture->app->builder()->createPage(1,1,['title'=>'Previous about copy','slug'=>'/about','hero_heading'=>'Previous about copy','hero_body'=>'This is the original revision of the About page.'],null);
    }
    $auth = new class extends AuthService {
        public ?int $customer = 1;
        public function __construct() {}
        public function user(): ?array {return $this->customer === null ? null : ['id'=>1,'customer_id'=>$this->customer,'name'=>'Sample owner','roles'=>['customer']];}
        public function refreshUser(): ?array {return $this->user();}
        public function hasRole(string $role): bool {return $role==='customer';}
    };
    $app = new class($config,$fixture->app,$auth) extends Application {
        public function __construct(array $config,private Application $source,private AuthService $identity){parent::__construct($config);}
        public function db(): App\Database\Database {return $this->source->db();}
        public function auth(): AuthService {return $this->identity;}
    };
    $router=$app->router();
    $router->get('/services/{id}/builder/releases',[App\Controllers\BuilderPublicationController::class,'show']);
    $router->post('/services/{id}/builder/releases',[App\Controllers\BuilderPublicationController::class,'update']);
    $router->get('/services/{id}/builder/pages/{pageId}',[App\Controllers\BuilderController::class,'editPage']);
    $router->post('/services/{id}/builder/pages/{pageId}',[App\Controllers\BuilderController::class,'updatePage']);
    $router->get('/services/{id}/builder/pages/{pageId}/preview',[App\Controllers\BuilderController::class,'previewPage']);
    $body=new ReflectionProperty(Response::class,'body');$status=new ReflectionProperty(Response::class,'status');$headers=new ReflectionProperty(Response::class,'headers');
    while(($line=fgets(STDIN))!==false){
        $input=json_decode($line,true,512,JSON_THROW_ON_ERROR);$_SESSION['_csrf_token']='publication-fixture-token';
        $auth->customer=array_key_exists('customer',$input)?$input['customer']:1;
        if(isset($input['active'])){$app->db()->pdo()->exec('UPDATE users SET is_active=' . ($input['active']?1:0));}
        $response=$router->dispatch(new Request($input['method']??'GET',$input['path']??'/services/10/builder/releases',[], $input['form']??[], '', []),$app);
        $publication=new BuilderRedirectPublication($app);
        $selected=$publication->selected(1,$service);
        echo json_encode(['status'=>$status->getValue($response),'body'=>$body->getValue($response),'location'=>$headers->getValue($response)['Location']??null,
            'selected'=>$selected,'revision'=>(int)$publication->context(1,$service)['redirect_state']['revision'],
            'pages'=>$app->builder()->websiteForCustomerService(1,$service)['website']['pages'],
            'audits'=>(int)$app->db()->pdo()->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()],JSON_THROW_ON_ERROR) . "\n";flush();
    }
} finally { $fixture->cleanup(); }
