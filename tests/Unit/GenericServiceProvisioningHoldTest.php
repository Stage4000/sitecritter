<?php

declare(strict_types=1);

use App\Application;

return [
    'Generic provisioning only activates an eligible exact service and commits its notice with state' => static function (): void {
        $app = new Application(['db'=>['dsn'=>'sqlite::memory:', 'user'=>'', 'pass'=>'',
            'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]], 'queue'=>[]]);
        $db = $app->db()->pdo();
        $db->sqliteCreateFunction('NOW', static fn (): string => '2026-12-11 12:00:00', 0);
        $id = 'INTEGER PRIMARY KEY';
        $db->exec("CREATE TABLE services(id INT PRIMARY KEY,customer_id INT,plan_id INT,service_type VARCHAR(40),status VARCHAR(30),
                billing_status VARCHAR(30),parent_hold_service_id INT,suspension_reason TEXT,updated_at DATETIME)");
        $db->exec('CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(80))');
        $db->exec('CREATE TABLE products(id INT PRIMARY KEY,name VARCHAR(80))');
        $db->exec('CREATE TABLE plans(id INT PRIMARY KEY,product_id INT,name VARCHAR(80),builder_enabled INT)');
        $db->exec("CREATE TABLE service_events(id $id,service_id INT,event_type VARCHAR(80),message TEXT,created_at DATETIME)");
        $db->exec('CREATE TABLE audit_logs(actor_user_id INT,action VARCHAR(80),entity_type VARCHAR(40),entity_id INT,context_json TEXT,created_at DATETIME)');
        $db->exec("CREATE TABLE notifications(id $id,customer_id INT,channel VARCHAR(20),event_type VARCHAR(80),subject TEXT,message TEXT,status VARCHAR(30),context_json TEXT,created_at DATETIME)");
        $db->exec("CREATE TABLE jobs(id $id,type VARCHAR(50),payload_json TEXT,status VARCHAR(30),max_attempts INT,attempts INT,available_at DATETIME,created_by INT,created_at DATETIME,updated_at DATETIME)");
        $db->exec("INSERT INTO customers VALUES(2,'Fixture owner'),(3,'Other fixture owner')");
        $db->exec("INSERT INTO products VALUES(1,'Standalone service')");
        $db->exec("INSERT INTO plans VALUES(1,1,'Standalone plan',0)");
        $db->exec("INSERT INTO services VALUES(10,2,1,'domain_registration','queued','paid',90,NULL,NULL)");
        $job = ['payload'=>['service_id'=>10,'expected_customer_id'=>2]];
        $state = static fn (): array => $db->query('SELECT status,customer_id,billing_status,parent_hold_service_id,suspension_reason FROM services')->fetch(PDO::FETCH_ASSOC);
        $events = static fn (): array => $db->query('SELECT event_type FROM service_events ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $notices = static fn (): array => $db->query('SELECT event_type FROM notifications ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $app->provisioning()->handle($job);
        test_assert_same(['status'=>'queued','customer_id'=>2,'billing_status'=>'paid','parent_hold_service_id'=>90,'suspension_reason'=>null],$state());
        test_assert_same([], $events());
        test_assert_same([], $notices());

        foreach ([
            ["parent_hold_service_id=NULL,suspension_reason='operator hold'", 'paid','queued'],
            ["suspension_reason=NULL,billing_status='unpaid'", 'unpaid','queued'],
            ["billing_status='paid',status='suspending'", 'paid','suspending'],
            ["status='suspended'", 'paid','suspended'],
            ["status='cancelled'", 'paid','cancelled'],
        ] as [$set,$billing,$status]) {
            $db->exec('UPDATE services SET ' . $set . ' WHERE id=10');
            $app->provisioning()->handle($job);
            test_assert_same($status,$state()['status']);
            test_assert_same($billing,$state()['billing_status']);
            test_assert_same([], $events());
            test_assert_same([], $notices());
        }

        $db->exec("UPDATE services SET status='queued',customer_id=3 WHERE id=10");
        test_assert_throws(static fn ()=>$app->provisioning()->handle($job), App\Hosting\HostingIntentChanged::class, 'tenant binding');
        test_assert_same(3,$state()['customer_id']);
        test_assert_same([], $events());

        $db->exec("UPDATE services SET customer_id=2,billing_status='current' WHERE id=10");
        // A missing outbox aborts readiness. The trusted queue will retry;
        // neither a success event nor a customer notice survives the aborted write.
        $db->exec('DROP TABLE jobs');
        test_assert_throws(static fn ()=>$app->provisioning()->handle($job),PDOException::class);
        test_assert_same('queued',$state()['status']);
        test_assert_same([], $events());
        test_assert_same([], $notices());
        $db->exec("CREATE TABLE jobs(id $id,type VARCHAR(50),payload_json TEXT,status VARCHAR(30),max_attempts INT,attempts INT,available_at DATETIME,created_by INT,created_at DATETIME,updated_at DATETIME)");
        $app->provisioning()->handle($job);
        $app->provisioning()->handle($job);
        test_assert_same('active',$state()['status']);
        test_assert_same('current',$state()['billing_status']);
        test_assert_same(['provisioning','active'],$events());
        test_assert_same(['service.active'],$notices());
        test_assert_same(1,(int)$db->query("SELECT COUNT(*) FROM jobs WHERE type='notification.deliver'")->fetchColumn());
        test_assert_same(1,(int)$db->query("SELECT COUNT(*) FROM audit_logs WHERE action='provisioning.generic_completed'")->fetchColumn());
    },
];
