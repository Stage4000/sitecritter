<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

function site_messages_fixture(): array
{
    $fixture = new Tests\Support\BuilderSocialLinksFixture();$app=$fixture->application();$pdo=$app->db()->pdo();
    $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN submitted_name TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_email TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_phone TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_message TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN created_at TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN ip_address TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN user_agent TEXT;');
    $insert=$pdo->prepare('INSERT INTO website_form_submissions VALUES(:id,20,:page,:name,:email,NULL,:message,:date,:ip,:agent)');
    for($i=1;$i<=57;$i++) { $insert->execute(['id'=>$i,'page'=>$fixture->contactPageId,'name'=>'Visitor '.$i,'email'=>'visitor@example.test','message'=>"First line\nSecond line",'date'=>'2026-10-31 02:00:00','ip'=>'PRIVATE-IP','agent'=>'PRIVATE-AGENT']); }
    return [$fixture,$app,$pdo];
}

return [
    'Standalone messages page through all 57 records without writes or builder enrollment' => static function (): void {
        [$fixture,$app,$pdo]=site_messages_fixture();try {
            $pdo->exec('UPDATE websites SET builder_enrolled=0');$before=$pdo->query('SELECT total_changes()')->fetchColumn();
            $ids=[];$cursor=null;$sizes=[];
            do { $context=$app->forms()->workspace(1,10,$cursor);$sizes[]=count($context['messages']);
                test_assert_same(false,$context['canEdit']);test_assert_same(['id','name'],array_keys($context['website']));
                foreach($context['messages'] as $message) { $ids[]=(int)$message['id'];test_assert_true(!isset($message['ip_address']) && !isset($message['user_agent'])); }
                $cursor=$context['nextBefore'];
            } while($cursor!==null);
            test_assert_same([25,25,7],$sizes);test_assert_same(range(57,1),$ids);test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(57,(int)$app->forms()->workspace(1,10,null,57)['message']['id']);
        } finally {$fixture->cleanup();}
    },
    'Messages refuse foreign revoked absent and malformed page ownership without exposing submissions' => static function (): void {
        [$fixture,$app,$pdo]=site_messages_fixture();try {
            test_assert_throws(static fn()=>$app->forms()->workspace(2,10),RuntimeException::class);
            test_assert_throws(static fn()=>$app->forms()->workspace(1,999),RuntimeException::class);
            test_assert_throws(static fn()=>$app->forms()->workspace(1,10,null,999),RuntimeException::class);
            test_assert_throws(static fn()=>$app->forms()->workspace(1,10,0),RuntimeException::class);
            $pdo->exec('UPDATE website_pages SET website_id=999');
            test_assert_same([],$app->forms()->workspace(1,10)['messages']);
            test_assert_same([],$app->forms()->recentForWebsite(20));
            test_assert_same([],$app->services()->forCustomer(1,10)['website']['recent_submissions']);
            test_assert_throws(static fn()=>$app->forms()->workspace(1,10,null,57),RuntimeException::class);
            $pdo->exec("UPDATE services SET status='suspended'");test_assert_same([],$app->forms()->workspace(1,10)['messages']);
            $pdo->exec('UPDATE services SET customer_id=2');test_assert_throws(static fn()=>$app->forms()->workspace(1,10),RuntimeException::class);$pdo->exec('UPDATE services SET customer_id=1');
            $pdo->exec("UPDATE services SET status='active'; DELETE FROM websites");test_assert_throws(static fn()=>$app->forms()->workspace(1,10),RuntimeException::class);
        } finally {$fixture->cleanup();}
    },
    'Messages HTML provides truthful readable navigation and escapes hostile stored text' => static function (): void {
        [$fixture,$app,$pdo]=site_messages_fixture();try {
            $pdo->exec("UPDATE website_form_submissions SET submitted_name='<script>name</script>',submitted_email='javascript:alert(1)',submitted_message='<b>hello</b>' WHERE id=57");
            $context=$app->forms()->workspace(1,10,58,57);extract($context);
            ob_start();require dirname(__DIR__,2).'/views/customer/message-detail.php';$html=ob_get_clean();
            test_assert_true(!str_contains($html,'<script>') && !str_contains($html,'<b>hello</b>'));
            test_assert_true(str_contains($html,'&lt;b&gt;hello&lt;/b&gt;') && str_contains($html,'white-space: pre-wrap'));
            test_assert_true(!str_contains($html,'mailto:') && !str_contains($html,'PRIVATE-IP'));
            test_assert_true(str_contains($html,'/forms?before=58') && str_contains($html,'Edit website'));
            test_assert_true(str_contains($html,'Email notifications are not available yet') && str_contains($html,'Saved in your inbox'));
            $pdo->exec('UPDATE websites SET builder_enrolled=0');$context=$app->forms()->workspace(1,10);extract($context);
            ob_start();require dirname(__DIR__,2).'/views/customer/messages-index.php';$html=ob_get_clean();
            test_assert_true(!str_contains($html,'Edit website'));test_assert_true(str_contains($html,'Older messages') && str_contains($html,'min-height: 44px'));
            $pdo->exec('DELETE FROM website_form_submissions');$context=$app->forms()->workspace(1,10);extract($context);
            ob_start();require dirname(__DIR__,2).'/views/customer/messages-index.php';$html=ob_get_clean();test_assert_true(str_contains($html,'No messages yet') && str_contains($html,'Website overview'));
        } finally {$fixture->cleanup();}
    },
    'Authorized controller renders list and detail from real scoped fixture and preserves cursor' => static function (): void {
        [$fixture,$real,$pdo]=site_messages_fixture();try {
            $auth=new class extends App\Services\AuthService {
                public function __construct() {}
                public function user(): ?array {return ['id'=>1,'customer_id'=>1];}
                public function hasRole(string $role): bool {return false;}
            };
            $app=new class($auth,$real->forms()) extends App\Application {
                public array $captured=[];
                public function __construct(private readonly App\Services\AuthService $fake,private readonly App\Services\FormService $formService) {parent::__construct([]);}
                public function auth(): App\Services\AuthService {return $this->fake;}
                public function forms(): App\Services\FormService {return $this->formService;}
                public function render(string $template,array $data=[],int $status=200): App\Http\Response {$this->captured=[$template,$data,$status];return new App\Http\Response('fixture',$status);}
            };
            $before=$pdo->query('SELECT total_changes()')->fetchColumn();$controller=new App\Controllers\SiteWorkspaceController($app);
            $controller->messages(new App\Http\Request('GET','/services/10/forms',[],[],'',[],[],['id'=>'10']));
            test_assert_same('customer/messages-index',$app->captured[0]);test_assert_same(25,count($app->captured[1]['messages']));
            $controller->message(new App\Http\Request('GET','/services/10/forms/32',['before'=>'33'],[],'',[],[],['id'=>'10','submissionId'=>'32']));
            test_assert_same('customer/message-detail',$app->captured[0]);test_assert_same(32,(int)$app->captured[1]['message']['id']);test_assert_same(33,$app->captured[1]['before']);
            $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
            $controller->message(new App\Http\Request('GET','/services/10/forms/32',[],[],'',[],[],['id'=>'10','submissionId'=>'32']));
            test_assert_same(['customer/messages-unavailable',[],404],$app->captured);test_assert_same((int)$before+1,(int)$pdo->query('SELECT total_changes()')->fetchColumn());
        }finally{$fixture->cleanup();}
    },
    'Message controller guards precede queries and malformed links show no raw error' => static function (): void {
        foreach([null,['id'=>1,'customer_id'=>1]] as $user) {
            $auth=new class($user) extends App\Services\AuthService {
                public function __construct(private readonly ?array $fake) {}
                public function user(): ?array {return $this->fake;}
                public function hasRole(string $role): bool {return false;}
            };
            $app=new class($auth) extends App\Application {
                public array $captured=[];
                public function __construct(private readonly App\Services\AuthService $fake) {parent::__construct([]);}
                public function auth(): App\Services\AuthService {return $this->fake;}
                public int $formCalls=0;
                public function forms(): App\Services\FormService {$this->formCalls++;throw new RuntimeException('DO-NOT-EXPOSE database failure');}
                public function render(string $template,array $data=[],int $status=200): App\Http\Response {$this->captured=[$template,$data,$status];return new App\Http\Response('fixture',$status);}
            };
            $controller=new App\Controllers\SiteWorkspaceController($app);
            $controller->messages(new App\Http\Request('GET','/services/10/forms',['before'=>['bad']],[],'',[],[],['id'=>'10']));
            test_assert_same($user===null ? [] : ['customer/messages-unavailable',[],404],$app->captured);
            test_assert_same(0,$app->formCalls);
            if($user!==null) {foreach(['0','-1','1e2','999999999999999999999999'] as $cursor) {
                $controller->messages(new App\Http\Request('GET','/services/10/forms',['before'=>$cursor],[],'',[],[],['id'=>'10']));test_assert_same(['customer/messages-unavailable',[],404],$app->captured);
            }test_assert_same(0,$app->formCalls);
                $controller->messages(new App\Http\Request('GET','/services/10/forms',[],[],'',[],[],['id'=>'10']));
                test_assert_same(1,$app->formCalls);test_assert_same(['customer/messages-unavailable',[],404],$app->captured);
            }
        }
    },
];
