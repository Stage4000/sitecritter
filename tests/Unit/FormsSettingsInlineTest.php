<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/Support/FormsDeliveryFixture.php';
require_once dirname(__DIR__).'/Support/BuilderDraftControllerFixture.php';

function forms_settings_inline_test(callable $work): void
{
    [$fixture,$real,$pdo]=forms_delivery_fixture(false);
    try {
        forms_settings_actors($pdo);
        $auth=new class extends App\Services\AuthService {
            public ?array $fresh=['id'=>1,'customer_id'=>1,'roles'=>['customer']];
            public int $reads=0;
            public mixed $afterRead=null;
            public function __construct() {}
            public function refreshUser(): ?array { $this->reads++; if ($this->afterRead) ($this->afterRead)($this->reads); return $this->fresh; }
        };
        $app=new class($auth,$real->formDelivery()) extends App\Application {
            public function __construct(private App\Services\AuthService $fake,private App\Services\FormsDeliveryService $delivery) { parent::__construct([]); }
            public function auth(): App\Services\AuthService { return $this->fake; }
            public function formDelivery(): App\Services\FormsDeliveryService { return $this->delivery; }
        };
        $controller=new App\Controllers\SiteWorkspaceController($app);
        $_SESSION['_csrf_token']='synthetic-settings-token';
        $post=static function(array $changes=[]) use($controller): array {
            $body=array_merge(['_csrf'=>'synthetic-settings-token','settings_identity'=>'1:1:10:20','revision'=>'0','recipient'=>'owner@example.invalid'],$changes);
            $response=builder_draft_response($controller->saveEmailSettings(new App\Http\Request('POST','/services/10/forms/email-settings',[],$body,'',['HTTP_ACCEPT'=>'application/json'],[],['id'=>'10'])));
            $response['json']=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);
            test_assert_same('no-store',$response['headers']['Cache-Control']);
            return $response;
        };
        $work($post,$pdo,$auth,$real,$fixture);
    } finally { $fixture->cleanup(); }
}
return [
    'Forms JSON receipt is scoped normalized and only contains public preference fields' => static function():void {
        forms_settings_inline_test(static function($post,$pdo):void {
            $result=$post(['recipient'=>'  owner@example.invalid  ','enabled'=>'1']);
            test_assert_same(200,$result['status']);
            test_assert_same(['ok'=>true,'snapshot'=>['identity'=>'1:1:10:20','revision'=>'1','values'=>['recipient'=>'owner@example.invalid','enabled'=>true],'sending_active'=>false]],$result['json']);
            $audit=$pdo->query("SELECT context_json FROM audit_logs WHERE action='form.email_settings_saved'")->fetchColumn();
            test_assert_true(!str_contains((string)$audit,'owner@example.invalid'));
        });
    },
    'Forms repeated acknowledged settings do not advance revision audit or cancel a newer alert' => static function():void {
        forms_settings_inline_test(static function($post,$pdo,$auth,$real,$fixture):void {
            test_assert_same(200,$post(['enabled'=>'1'])['status']);
            $real->forms()->submit(20,$fixture->contactPageId,new App\Http\Request('POST','/forms/submit',[],['name'=>'Fixture','email'=>'visitor@example.invalid','message'=>'Synthetic message'],'',[]));
            $before=$pdo->query('SELECT * FROM form_delivery_intents')->fetchAll();
            test_assert_same('held',$before[0]['state']);
            $auditCount=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            test_assert_same('1',$post(['enabled'=>'1'])['json']['snapshot']['revision']);
            test_assert_same($before,$pdo->query('SELECT * FROM form_delivery_intents')->fetchAll());
            test_assert_same($auditCount,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            $stale=$post(['recipient'=>'other@example.invalid']);
            test_assert_same(409,$stale['status']);test_assert_same('1',$stale['json']['current']['revision']);
            test_assert_same('owner@example.invalid',$stale['json']['current']['values']['recipient']);
            test_assert_same('1',$post(['revision'=>'1','enabled'=>'1'])['json']['snapshot']['revision']);
        });
    },
    'Forms JSON rejects invalid CSRF malformed versions values and wrong form scope without writes' => static function():void {
        forms_settings_inline_test(static function($post,$pdo):void {
            foreach ([['_csrf'=>'wrong'],['settings_identity'=>'2:2:10:20'],['revision'=>'01'],['revision'=>'9223372036854775808'],['revision'=>[]],['recipient'=>[]],['enabled'=>'yes']] as $case) {
                test_assert_true($post($case)['status']>=400);
            }
            foreach ([
                '' => 'Enter an email address to receive alerts, or turn email alerts off.',
                'not an email address' => 'Enter one valid email address, such as name@example.com.',
            ] as $recipient => $message) {
                $invalid = $post(['recipient'=>$recipient,'enabled'=>'1']);
                test_assert_same(422,$invalid['status']);
                test_assert_same(['ok'=>false,'errors'=>['recipient'=>$message]],$invalid['json']);
            }
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_settings')->fetchColumn());
            test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='form.email_settings_saved'")->fetchColumn());
        });
    },
    'Forms JSON rechecks active actor customer roles and session inside the transaction' => static function():void {
        forms_settings_inline_test(static function($post,$pdo,$auth):void {
            foreach (["UPDATE users SET is_active=0 WHERE id=1","UPDATE users SET customer_id=2 WHERE id=1","DELETE FROM user_roles WHERE user_id=1","INSERT INTO user_roles VALUES (1,2)"] as $change) {
                $pdo->exec($change);test_assert_same(403,$post()['status']);
                $pdo->exec('UPDATE users SET is_active=1,customer_id=1 WHERE id=1; DELETE FROM user_roles WHERE user_id=1; INSERT INTO user_roles VALUES(1,1)');
            }
            $auth->afterRead=static function(int $reads)use($auth):void { if($reads%2===0) $auth->fresh=null; };
            test_assert_same(403,$post()['status']);
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_settings')->fetchColumn());
        });
    },
    'Forms JSON refuses a different logged-in account and a website ownership change' => static function():void {
        forms_settings_inline_test(static function($post,$pdo,$auth):void {
            $auth->fresh=['id'=>2,'customer_id'=>1,'roles'=>['customer']];test_assert_same(403,$post()['status']);
            $auth->fresh=['id'=>1,'customer_id'=>1,'roles'=>['admin','customer']];test_assert_same(403,$post()['status']);
            $auth->fresh=['id'=>1,'customer_id'=>1,'roles'=>[]];test_assert_same(403,$post()['status']);
            $auth->fresh=null;test_assert_same(401,$post()['status']);
            $auth->fresh=['id'=>1,'customer_id'=>2,'roles'=>['customer']];test_assert_same(404,$post()['status']);
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM form_delivery_settings')->fetchColumn());
        });
    },
    'Forms settings audit failure rolls back preferences and pending-alert cancellation' => static function():void {
        forms_settings_inline_test(static function($post,$pdo,$auth,$real,$fixture):void {
            $post(['enabled'=>'1']);
            $real->forms()->submit(20,$fixture->contactPageId,new App\Http\Request('POST','/forms/submit',[],['name'=>'Fixture','email'=>'visitor@example.invalid','message'=>'Synthetic message'],'',[]));
            $before=$pdo->query('SELECT * FROM form_delivery_intents')->fetchAll();
            $pdo->exec("CREATE TRIGGER reject_settings BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'synthetic-private-detail'); END");
            $result=$post(['revision'=>'1','recipient'=>'different@example.invalid']);
            test_assert_same(503,$result['status']);test_assert_true(!str_contains($result['body'],'synthetic-private-detail'));
            test_assert_same('owner@example.invalid',$pdo->query('SELECT recipient FROM form_delivery_settings')->fetchColumn());
            test_assert_same($before,$pdo->query('SELECT * FROM form_delivery_intents')->fetchAll());
        });
    },
    'Forms settings scope refuses a replaced website and preserves custom-site access' => static function():void {
        forms_settings_inline_test(static function($post,$pdo,$auth,$real):void {
            test_assert_throws(fn()=>$real->formDelivery()->saveSettings(1,10,'owner@example.invalid',false,0,1,21),App\Services\FormsSettingsAccessDenied::class);
            $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
            test_assert_same(200,$post()['status']);
        });
    },
];
