<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SyntheticMail.php';
require_once dirname(__DIR__).'/Support/FormsDeliveryFixture.php';
return [
    'Forms settings can only offer return navigation to the exact owned receipt' => static function (): void {
        [$fixture,$real,$pdo,$request]=forms_delivery_fixture();
        try {
            $real->forms()->submit(20,$fixture->contactPageId,$request);
            $id=(int)$pdo->query('SELECT id FROM website_form_submissions')->fetchColumn();
            $before=$pdo->query('SELECT total_changes()')->fetchColumn();
            $pdo->exec('PRAGMA query_only=ON');
            test_assert_same(true,$real->forms()->hasOwnedReceipt(1,10,20,$id));
            foreach ([[2,10,20,$id],[1,11,20,$id],[1,10,21,$id],[1,10,20,$id+1]] as $scope) {
                test_assert_same(false,$real->forms()->hasOwnedReceipt(...$scope));
            }
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
        } finally { $fixture->cleanup(); }
    },
    'Actual email settings controller enforces refreshed identity CSRF optimistic revision and preserves invalid edits' => static function():void {
        [$fixture,$real,$pdo,$request]=forms_delivery_fixture();try {
            forms_settings_actors($pdo);
            $auth=new class extends App\Services\AuthService {
                public ?array $fresh=['id'=>1,'customer_id'=>1,'roles'=>['customer']];public int $refreshes=0;
                public function __construct(){}public function refreshUser():?array{$this->refreshes++;return $this->fresh;}
            };
            $app=new class($auth,$real->formDelivery()) extends App\Application {
                public array $captured=[];public function __construct(private readonly App\Services\AuthService $fake,private readonly App\Services\FormsDeliveryService $delivery){parent::__construct([]);}
                public function auth():App\Services\AuthService{return $this->fake;}public function formDelivery():App\Services\FormsDeliveryService{return $this->delivery;}
                public function render(string $template,array $data=[],int $status=200):App\Http\Response{$this->captured=[$template,$data,$status];return new App\Http\Response('fixture',$status);}
            };
            $controller=new App\Controllers\SiteWorkspaceController($app);$_SESSION['_csrf_token']='synthetic-csrf';
            $post=static fn(array $body)=>new App\Http\Request('POST','/services/10/forms/email-settings',[],array_merge(['settings_identity'=>'1:1:10:20'],$body),'',[],[],['id'=>'10']);
            $controller->saveEmailSettings($post(['recipient'=>'recipient@example.test','enabled'=>'1','revision'=>'0','_csrf'=>'wrong']));test_assert_same(422,$app->captured[2]);test_assert_same(true,$app->captured[1]['savePaused']);test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_settings')->fetchColumn());
            test_assert_same(false, $app->captured[1]['recipientInvalid']);
            $controller->saveEmailSettings($post(['recipient'=>'', 'enabled'=>'1', 'revision'=>'0', '_csrf'=>'synthetic-csrf']));
            test_assert_same(422, $app->captured[2]);
            test_assert_same(true, $app->captured[1]['recipientInvalid']);
            test_assert_same('Enter an email address to receive alerts, or turn email alerts off.', $app->captured[1]['notice']);
            test_assert_same(true, $app->captured[1]['values']['enabled']);
            test_assert_same(0, (int)$pdo->query('SELECT COUNT(*) FROM form_delivery_settings')->fetchColumn());
            $controller->saveEmailSettings($post(['recipient'=>'recipient@example.test','enabled'=>'1','revision'=>'0','_csrf'=>'synthetic-csrf']));test_assert_same(1,(int)$pdo->query('SELECT revision FROM form_delivery_settings')->fetchColumn());
            $controller->saveEmailSettings($post(['recipient'=>'changed@example.test','enabled'=>'1','revision'=>'0','_csrf'=>'synthetic-csrf']));test_assert_same(409,$app->captured[2]);test_assert_same(true,$app->captured[1]['savePaused']);test_assert_same('changed@example.test',$app->captured[1]['values']['recipient']);
            test_assert_same(false, $app->captured[1]['recipientInvalid']);
            $controller->saveEmailSettings($post(['recipient'=>"bad\r\naddress",'enabled'=>'1','revision'=>'1','_csrf'=>'synthetic-csrf']));test_assert_same(422,$app->captured[2]);test_assert_same(1,(int)$pdo->query('SELECT revision FROM form_delivery_settings')->fetchColumn());
            test_assert_same(false,$app->captured[1]['savePaused']);
            test_assert_same(true, $app->captured[1]['recipientInvalid']);
            test_assert_same('Enter one valid email address, such as name@example.com.', $app->captured[1]['notice']);
            $pdo->exec("CREATE TRIGGER reject_settings_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'synthetic settings failure'); END");
            $controller->saveEmailSettings($post(['recipient'=>'retained@example.test','enabled'=>'1','revision'=>'1','_csrf'=>'synthetic-csrf']));
            test_assert_same(503,$app->captured[2]);test_assert_same(true,$app->captured[1]['savePaused']);
            test_assert_same('retained@example.test',$app->captured[1]['values']['recipient']);
            test_assert_same('recipient@example.test',$pdo->query('SELECT recipient FROM form_delivery_settings')->fetchColumn());
            $pdo->exec('DROP TRIGGER reject_settings_audit');
            $auth->fresh=['id'=>2,'customer_id'=>2,'roles'=>['customer']];$controller->saveEmailSettings($post(['recipient'=>'foreign@example.test','enabled'=>'1','revision'=>'1','_csrf'=>'synthetic-csrf']));test_assert_same(404,$app->captured[2]);
            $auth->fresh=null;$before=$pdo->query('SELECT total_changes()')->fetchColumn();$controller->saveEmailSettings($post(['_csrf'=>'synthetic-csrf']));test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());test_assert_same(11,$auth->refreshes);
        }finally{$fixture->cleanup();}
    },
    'Email settings responses keep private recipients out of cacheable representations' => static function():void {
        [$fixture,$real,$pdo,$request]=forms_delivery_fixture();
        try {
            forms_settings_actors($pdo);
            $auth=new class extends App\Services\AuthService {
                public ?array $fresh=['id'=>1,'customer_id'=>1,'roles'=>['customer']];
                public function __construct() {}
                public function refreshUser(): ?array { return $this->fresh; }
            };
            $app=new class($auth,$real->formDelivery()) extends App\Application {
                public function __construct(private readonly App\Services\AuthService $fake,private readonly App\Services\FormsDeliveryService $delivery) { parent::__construct([]); }
                public function auth(): App\Services\AuthService { return $this->fake; }
                public function formDelivery(): App\Services\FormsDeliveryService { return $this->delivery; }
                public function render(string $template,array $data=[],int $status=200): App\Http\Response {
                    return new App\Http\Response((string)($data['values']['recipient'] ?? ''),$status);
                }
            };
            $controller=new App\Controllers\SiteWorkspaceController($app);
            $path='/services/10/forms/email-settings';
            $_SESSION['_csrf_token']='synthetic-csrf';
            $get=new App\Http\Request('GET',$path,[],[],'',[],[],['id'=>'10']);
            $post=static fn(string $recipient,string $revision,string $accept='text/html')=>new App\Http\Request('POST',$path,[],
                ['settings_identity'=>'1:1:10:20','_csrf'=>'synthetic-csrf','recipient'=>$recipient,'enabled'=>'1','revision'=>$revision],
                '',['HTTP_ACCEPT'=>$accept],[],['id'=>'10']);
            $property=static fn(string $name,App\Http\Response $response):mixed=>(new ReflectionProperty(App\Http\Response::class,$name))->getValue($response);
            $private=static function(App\Http\Response $response,int $status,string $cache='private, no-store, max-age=0') use($property):array {
                $headers=$property('headers',$response);
                test_assert_same($status,$property('status',$response));
                test_assert_same($cache,$headers['Cache-Control']);
                test_assert_same('no-referrer',$headers['Referrer-Policy']);
                test_assert_same('Accept',$headers['Vary']);
                return $headers;
            };
            $saved=$controller->saveEmailSettings($post('saved@example.test','0'));
            test_assert_same($path,$private($saved,302)['Location']);
            $page=$controller->emailSettings($get);
            $private($page,200);
            test_assert_same('saved@example.test',$property('body',$page));
            $conflict=$controller->saveEmailSettings($post('keep@example.test','0'));
            $private($conflict,409);
            test_assert_same('keep@example.test',$property('body',$conflict));
            $json=$controller->saveEmailSettings($post('keep@example.test','0','application/json'));
            test_assert_same('application/json; charset=utf-8',$private($json,409,'no-store')['Content-Type']);
            test_assert_true(str_contains($property('body',$json),'saved@example.test'));
            $auth->fresh=['id'=>2,'customer_id'=>2,'roles'=>['customer']];
            $foreign=$controller->emailSettings($get);
            $private($foreign,404);
            test_assert_same('',$property('body',$foreign));
            test_assert_same('saved@example.test',$pdo->query('SELECT recipient FROM form_delivery_settings')->fetchColumn());
        } finally { $fixture->cleanup(); }
    },
    'Actual retry controller requires CSRF current customer and safe intent state' => static function():void {
        [$fixture,$real,$pdo,$request]=forms_delivery_fixture();try {
            $job=forms_delivery_queued($real,$fixture,$request);$worker=new App\Services\FormsDeliveryService($real,\Tests\Support\SyntheticMail::forms(['transport'=>'mail','from_address'=>'invalid'],static function(){throw new RuntimeException('Unexpected sender invocation');}));$worker->handle($job);
            $auth=new class extends App\Services\AuthService {public function __construct(){}public function refreshUser():?array{return ['id'=>1,'customer_id'=>1,'roles'=>['customer']];}};
            $app=new class($auth,$real->formDelivery()) extends App\Application {
                public function __construct(private readonly App\Services\AuthService $fake,private readonly App\Services\FormsDeliveryService $delivery){parent::__construct([]);}public function auth():App\Services\AuthService{return $this->fake;}public function formDelivery():App\Services\FormsDeliveryService{return $this->delivery;}
            };
            $controller=new App\Controllers\SiteWorkspaceController($app);$_SESSION['_csrf_token']='synthetic-csrf';
            $post=static fn(string $csrf)=>new App\Http\Request('POST','/services/10/forms/1/retry-email',[],['_csrf'=>$csrf,'revision'=>'1'],'',[],[],['id'=>'10','submissionId'=>'1']);
            $controller->retryEmail($post('wrong'));test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            $controller->retryEmail($post('synthetic-csrf'));test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            $controller->retryEmail($post('synthetic-csrf'));test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
];
