<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Services\AuthService;

return [
    'Mailbox auto-replies require exact body authorization and commit settings with safe history before publishing metadata' => static function (): void {
        $session = $_SESSION ?? [];
        $root = sys_get_temp_dir() . '/sc-responder-fixture-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        $metadata = $root . '/mailbox.json';
        file_put_contents($metadata, 'old-fixture-metadata');
        try {
            $app = new class (['db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'',
                'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
                'paths'=>['mail'=>sys_get_temp_dir()]]) extends Application {
                public function auth(): AuthService
                {
                    return new class ($this) extends AuthService {
                        public function user(): ?array { return ['id'=>7,'customer_id'=>1,'roles'=>['customer'],'is_active'=>1]; }
                    };
                }
            };
            $pdo = $app->db()->pdo();
            $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-12-09 01:00:00');
            $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,parent_service_id INTEGER);
                CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT);
                CREATE TABLE mailboxes(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,local_part TEXT,email_address TEXT,
                    responder_enabled INTEGER,responder_subject TEXT,responder_message TEXT,updated_at TEXT,mailbox_path TEXT,
                    display_name TEXT,quota_mb INTEGER,status TEXT,provisioned_at TEXT);
                CREATE TABLE service_events(service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
                CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
                INSERT INTO services VALUES(10,1,'website_hosting',NULL),(11,1,'email_service',10),(20,2,'website_hosting',NULL);
                INSERT INTO domains VALUES(30,10,1,'owned.example.test'),(31,20,2,'other.example.test');");
            $pdo->prepare("INSERT INTO mailboxes VALUES(40,11,30,'hello','hello@owned.example.test',0,NULL,NULL,
                '2026-12-08',?,'Fixture',1024,'active','2026-12-07')")->execute([$root]);
            $route='/services/11/mailboxes/40/responder';
            $app->router()->add('POST','/services/{id}/mailboxes/{mailboxId}/responder',[CustomerController::class,'updateMailboxResponder']);
            $send=static function(array $body,array $query=[]) use($app,$route): string {
                $response=$app->router()->dispatch(new Request('POST',$route,$query,$body,'',[]),$app);
                $headers=(new ReflectionProperty($response,'headers'))->getValue($response);
                return $headers['Location'];
            };
            $_SESSION=['_csrf_token'=>str_repeat('e',64)];
            $token=['_csrf'=>$_SESSION['_csrf_token']];
            $save=$token+['responder_enabled'=>'1','responder_subject'=>'Out today','responder_message'=>'PRIVATE_FIXTURE_REPLY'];
            $row=static fn():array=>$pdo->query('SELECT responder_enabled,responder_subject,responder_message FROM mailboxes WHERE id=40')->fetch(PDO::FETCH_ASSOC);
            $before=$row();
            $send([], $save);
            test_assert_same($before,$row());
            $send($token, $save);
            test_assert_same($before,$row());
            $send(array_replace($save,['responder_subject'=>["Out today"]]));
            test_assert_same($before,$row());
            $pdo->exec('UPDATE services SET parent_service_id=20 WHERE id=11');
            $send($save);
            test_assert_same($before,$row());
            $pdo->exec('UPDATE services SET parent_service_id=10 WHERE id=11');
            $pdo->exec("CREATE TRIGGER fail_responder_audit BEFORE INSERT ON audit_logs
                BEGIN SELECT RAISE(ABORT,'PRIVATE_DB_ERROR'); END");
            test_assert_same('/services/11#business-email',$send($save));
            test_assert_same('The autoresponder save could not be confirmed. Review the saved settings before saving again.',
                $_SESSION['customer_mail_feedback']['message']);
            test_assert_same($before,$row());
            test_assert_same('old-fixture-metadata',file_get_contents($metadata));
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            test_assert_true(!$pdo->inTransaction());

            $pdo->exec('DROP TRIGGER fail_responder_audit');
            test_assert_same('/services/11#mailbox-address-40',$send($save));
            test_assert_same(['responder_enabled'=>1,'responder_subject'=>'Out today','responder_message'=>'PRIVATE_FIXTURE_REPLY'],$row());
            test_assert_same('Out today',json_decode(file_get_contents($metadata),true,512,JSON_THROW_ON_ERROR)['responder_subject']);
            $send($save);
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            $event=$pdo->query('SELECT message FROM service_events')->fetchColumn();
            $audit=$pdo->query('SELECT context_json FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);
            test_assert_same(['{"service_id":11,"enabled":true}'],$audit);
            test_assert_true(!str_contains($event,'PRIVATE_FIXTURE_REPLY')&&!str_contains(json_encode($_SESSION,JSON_THROW_ON_ERROR),'PRIVATE_FIXTURE_REPLY'));
        } finally {
            $_SESSION=$session;
            unlink($metadata);
            rmdir($root);
        }
    },
];
