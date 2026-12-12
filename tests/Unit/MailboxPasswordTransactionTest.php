<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Services\AuthService;

return [
    'customer password POST rotates the exact owned mailbox and rolls back on a late audit error' => static function (): void {
        $app = new class (['db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'',
            'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]) extends Application {
            public int $fixtureCustomerId = 1;

            public function auth(): AuthService
            {
                $customerId = $this->fixtureCustomerId;
                return new class ($this, $customerId) extends AuthService {
                    public function __construct(Application $app, private readonly int $customerId) { parent::__construct($app); }
                    public function user(): ?array { return ['id'=>7, 'customer_id'=>$this->customerId, 'roles'=>['customer'], 'is_active'=>1]; }
                };
            }
        };
        $pdo = $app->db()->pdo();
        $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-12-09 01:00:00');
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,parent_service_id INTEGER);
            CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT);
            CREATE TABLE mailboxes(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,local_part TEXT,email_address TEXT,
                password_hash TEXT,updated_at TEXT,status TEXT,service_hold INTEGER);
            CREATE TABLE service_events(service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
            CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
            INSERT INTO services VALUES (10,1,'website_hosting',NULL),(11,1,'email_service',10),(20,2,'website_hosting',NULL),
                (21,2,'email_service',20),(31,1,'email_service',NULL);
            INSERT INTO domains VALUES (30,10,1,'owned.example.test'),(31,20,2,'neighbor.example.test'),(32,31,1,'legacy.example.test');");
        $seed = $pdo->prepare("INSERT INTO mailboxes VALUES(:id,:service,:domain,'hello',:address,:hash,'2026-12-08','suspended',1)");
        $original = 'original fixture password';
        $replacement = str_repeat('é',36); // Exactly 72 bytes, not 72 glyphs.
        $oldHash = password_hash($original, PASSWORD_DEFAULT);
        foreach ([[40,11,30,'hello@owned.example.test'],[41,21,31,'hello@neighbor.example.test'],[42,31,32,'hello@legacy.example.test']] as [$id,$service,$domain,$address]) {
            $seed->execute(compact('id','service','domain','address') + ['hash'=>$oldHash]);
        }
        $hashes = static fn (): array => $pdo->query('SELECT password_hash FROM mailboxes ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $events = static fn (): array => $pdo->query('SELECT service_id,event_type FROM service_events')->fetchAll(PDO::FETCH_ASSOC);
        $audits = static fn (): array => $pdo->query('SELECT actor_user_id,action,entity_id,context_json FROM audit_logs')->fetchAll(PDO::FETCH_ASSOC);
        $app->router()->add('POST', '/services/{id}/mailboxes/{mailboxId}/password', [CustomerController::class,'updateMailboxPassword']);
        $post = static function (int $serviceId, int $mailboxId, array $body, array $query = []) use ($app): string {
            $request = new Request('POST', '/services/' . $serviceId . '/mailboxes/' . $mailboxId . '/password', $query, $body, '', []);
            $response = $app->router()->dispatch($request, $app);
            $headers = (new ReflectionProperty($response, 'headers'))->getValue($response);
            return (string) $headers['Location'];
        };
        $savedSession = $_SESSION ?? [];
        try {
            $_SESSION = ['_csrf_token'=>str_repeat('a', 64)];
            $valid = ['_csrf'=>$_SESSION['_csrf_token'],'password'=>$replacement,'mailbox_search'=>'hello','mailbox_page'=>'2'];
            foreach ([str_repeat('x',73), str_repeat('é',37), "fixture\0password", 'short'] as $invalid) {
                $post(11,40,array_replace($valid,['password'=>$invalid]));
                test_assert_same('danger',$_SESSION['customer_mail_feedback']['type']);
                test_assert_true(str_contains($_SESSION['customer_mail_feedback']['message'],'between 10 and 72 bytes'));
                test_assert_same([$oldHash,$oldHash,$oldHash],$hashes());
                test_assert_same([],$events());
                test_assert_same([],$audits());
            }
            $app->router()->add('POST', '/services/{id}/mailboxes', [CustomerController::class,'createMailbox']);
            foreach ([[],['password'=>str_repeat('x',73)],['password'=>['not a password']]] as $input) {
                $app->router()->dispatch(new Request('POST','/services/11/mailboxes',['password'=>$replacement],
                    ['_csrf'=>$valid['_csrf']] + $input,'',[]), $app);
                test_assert_same('danger',$_SESSION['customer_mail_feedback']['type']);
                test_assert_true(str_contains($_SESSION['customer_mail_feedback']['message'],'between 10 and 72 bytes'));
            }
            $post(11, 40, array_replace($valid, ['_csrf'=>'wrong']));
            test_assert_same('danger', $_SESSION['customer_mail_feedback']['type']);
            $post(11, 40, ['_csrf'=>$valid['_csrf']], ['password'=>$replacement]);
            test_assert_same('Enter a new mailbox password.', $_SESSION['customer_mail_feedback']['message']);
            $post(11, 41, $valid);
            test_assert_same('Mailbox not found for this service.', $_SESSION['customer_mail_feedback']['message']);
            $app->fixtureCustomerId = 2;
            $post(11, 40, $valid);
            test_assert_same('Service not found.', $_SESSION['customer_mail_feedback']['message']);
            $app->fixtureCustomerId = 1;
            foreach ([
                "UPDATE domains SET domain_name='moved.example.test' WHERE id=30",
                "UPDATE domains SET customer_id=2 WHERE id=30",
                "UPDATE services SET customer_id=2 WHERE id=10",
            ] as $stale) {
                $pdo->exec($stale);
                $post(11, 40, $valid);
                test_assert_same('Mailbox not found for this service.', $_SESSION['customer_mail_feedback']['message']);
                $pdo->exec("UPDATE domains SET domain_name='owned.example.test', customer_id=1 WHERE id=30;
                    UPDATE services SET customer_id=1 WHERE id=10");
            }
            test_assert_same([$oldHash,$oldHash,$oldHash], $hashes());
            test_assert_same([], $events());
            test_assert_same([], $audits());

            $pdo->exec("CREATE TRIGGER fail_password_audit BEFORE INSERT ON audit_logs
                BEGIN SELECT RAISE(ABORT,'PRIVATE synthetic mailbox audit failure'); END");
            $post(11, 40, $valid);
            test_assert_same('The mailbox password change could not be confirmed. Try again shortly.', $_SESSION['customer_mail_feedback']['message']);
            test_assert_same([$oldHash,$oldHash,$oldHash], $hashes());
            test_assert_same([], $events());
            test_assert_same([], $audits());
            test_assert_same(false, $pdo->inTransaction());
            $pdo->exec('DROP TRIGGER fail_password_audit');

            $redirect = $post(11, 40, $valid);
            test_assert_same('/services/11?mailbox_search=hello&mailbox_page=2#mailbox-address-40', $redirect);
            test_assert_same('Mailbox password updated.', $_SESSION['customer_mail_feedback']['message']);
            $changed = $hashes();
            test_assert_true(password_verify($replacement, $changed[0]));
            test_assert_true(!password_verify($original, $changed[0]));
            test_assert_same([$oldHash,$oldHash], array_slice($changed, 1));
            test_assert_same('suspended', $pdo->query('SELECT status FROM mailboxes WHERE id=40')->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT service_hold FROM mailboxes WHERE id=40')->fetchColumn());
            test_assert_same([['service_id'=>11,'event_type'=>'mailbox_password_updated']], $events());
            test_assert_same([['actor_user_id'=>7,'action'=>'email.mailbox_password_updated','entity_id'=>40,
                'context_json'=>'{"service_id":11,"customer_id":1}']], $audits());

            $post(31, 42, $valid);
            test_assert_same('success', $_SESSION['customer_mail_feedback']['type']);
            test_assert_true(password_verify($replacement, $hashes()[2]));
            test_assert_true(!str_contains(json_encode([$events(),$audits(),$_SESSION], JSON_THROW_ON_ERROR), $replacement));
        } finally {
            $_SESSION = $savedSession;
        }
    },
];
