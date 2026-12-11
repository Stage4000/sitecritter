<?php

declare(strict_types=1);

use App\Application;
use App\Services\NotificationService;
use App\Services\ProvisioningStepService;

return [
    'Email setup never clears a recorded hold and publishes only while eligible' => static function (): void {
        $root = sys_get_temp_dir() . '/sc-email-provision-' . bin2hex(random_bytes(8));
        mkdir($root,0700);
        $dsn = 'sqlite:' . $root . '/fixture.db';
        $opts = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION];
        try {
            $app = new class(['db'=>['dsn'=>$dsn,'user'=>'','pass'=>'','options'=>$opts],
                'paths'=>['mail'=>$root.'/mail']]) extends Application {
                public ?Closure $afterStorage = null;
                public array $notices = [];
                public function provisioningSteps(): ProvisioningStepService
                {
                    return new class($this, function (): void {
                        if ($this->afterStorage instanceof Closure) { ($this->afterStorage)(); }
                    }) extends ProvisioningStepService {
                        public function __construct(Application $fixture, private readonly Closure $afterStorage) { parent::__construct($fixture); }
                        public function start(int $serviceId, ?int $jobId, string $stepKey, string $message = '', array $context = []): int
                        {
                            return $stepKey === 'filesystem.ensure_mail_storage' ? 41 : 0;
                        }
                        public function complete(int $stepId, string $message = '', array $context = []): void
                        {
                            if ($stepId === 41) { ($this->afterStorage)(); }
                        }
                    };
                }
                public function notifications(): NotificationService
                {
                    return new class(function (string $type): void { $this->notices[] = $type; }) extends NotificationService {
                        public function __construct(private readonly Closure $notice) {}
                        public function notifyService(int $serviceId, string $type, string $title, string $message, array $payload = [], string $channel = 'email'): int
                        {
                            ($this->notice)($type);
                            return 1;
                        }
                    };
                }
            };
            $db = $app->db()->pdo();
            $db->sqliteCreateFunction('NOW', static fn (): string => '2026-12-11 11:00:00', 0);
            $other = new PDO($dsn,'','',$opts);
            $db->exec("CREATE TABLE services(id INT PRIMARY KEY,customer_id INT,plan_id INT,service_type TEXT,status TEXT,
                    billing_status TEXT,parent_hold_service_id INT,suspension_reason TEXT,updated_at TEXT);
                CREATE TABLE customers(id INT PRIMARY KEY,name TEXT);
                CREATE TABLE products(id INT PRIMARY KEY,name TEXT);
                CREATE TABLE plans(id INT PRIMARY KEY,product_id INT,name TEXT,builder_enabled INT);
                CREATE TABLE service_events(service_id INT,event_type TEXT,message TEXT,created_at TEXT);
                CREATE TABLE audit_logs(actor_user_id INT,action TEXT,entity_type TEXT,entity_id INT,context_json TEXT,created_at TEXT);
                INSERT INTO customers VALUES(2,'Fixture owner'),(3,'New owner');
                INSERT INTO products VALUES(1,'Mail'); INSERT INTO plans VALUES(1,1,'Mail plan',0);
                INSERT INTO services VALUES(10,2,1,'email_service','queued','paid',90,NULL,NULL)");
            $state = static fn () => $db->query('SELECT status,customer_id,parent_hold_service_id FROM services')->fetch(PDO::FETCH_ASSOC);
            $events = static fn () => $db->query('SELECT event_type FROM service_events ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN);
            $job = ['payload'=>['service_id'=>10,'expected_customer_id'=>2]];
            $app->provisioning()->handle($job);
            test_assert_same(['status'=>'queued','customer_id'=>2,'parent_hold_service_id'=>90],$state());
            test_assert_same([], $events());
            test_assert_true(!is_dir($root.'/mail'));

            $db->exec('UPDATE services SET parent_hold_service_id=NULL');
            $app->afterStorage = static function () use ($db,$other): void {
                test_assert_same(false,$db->inTransaction());
                $other->exec('UPDATE services SET parent_hold_service_id=90 WHERE id=10');
            };
            $app->provisioning()->handle($job);
            test_assert_same(['status'=>'provisioning','customer_id'=>2,'parent_hold_service_id'=>90],$state());
            test_assert_same(['provisioning'],$events());
            test_assert_same([], $app->notices);

            $db->exec("UPDATE services SET parent_hold_service_id=NULL");
            $app->afterStorage = static function () use ($other): void {
                $other->exec('UPDATE services SET customer_id=3,parent_hold_service_id=90 WHERE id=10');
                throw new RuntimeException('private fixture storage diagnostic');
            };
            test_assert_throws(static fn ()=>$app->provisioning()->handle($job), RuntimeException::class, 'private fixture');
            test_assert_same(['status'=>'provisioning','customer_id'=>3,'parent_hold_service_id'=>90],$state());
            test_assert_same(['provisioning'],$events());
            test_assert_same([], $app->notices);

            $db->exec('UPDATE services SET parent_hold_service_id=NULL,customer_id=2');
            $app->afterStorage = static fn (): never => throw new RuntimeException('private fixture storage diagnostic');
            test_assert_throws(static fn ()=>$app->provisioning()->handle($job), RuntimeException::class, 'private fixture');
            test_assert_same('failed',$state()['status']);
            test_assert_same(['service.failed'],$app->notices);
            test_assert_same('Email service setup could not be completed.',
                $db->query("SELECT message FROM service_events WHERE event_type='failed'")->fetchColumn());
            $app->afterStorage = null;
            $app->provisioning()->handle($job);
            $app->provisioning()->handle($job);
            test_assert_same(['status'=>'active','customer_id'=>2,'parent_hold_service_id'=>null],$state());
            test_assert_same(['provisioning','failed','provisioning','email_service_provisioned','active'],$events());
            test_assert_same(['service.failed','service.active'],$app->notices);
            test_assert_same(1,(int)$db->query("SELECT COUNT(*) FROM audit_logs WHERE action='provisioning.email_service_completed'")->fetchColumn());
        } finally {
            unset($other,$db,$app);
            $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($items as $file) {
                if ($file->isDir()) { rmdir($file->getPathname()); }
                else { unlink($file->getPathname()); }
            }
            rmdir($root);
        }
    },
];
