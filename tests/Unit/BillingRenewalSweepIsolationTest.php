<?php

declare(strict_types=1);

use App\Application;

return [
    'Renewal sweep rolls back one failed subscription without starving other renewal lanes' => static function (): void {
        $app = new Application(['db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'',
            'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
            'billing'=>['raw_hosting_recurring_enabled'=>true]]);
        $pdo=$app->db()->pdo();
        $fixed=static fn (): string=>'2026-12-11 12:00:00';
        $pdo->sqliteCreateFunction('NOW',$fixed,0);
        $pdo->sqliteCreateFunction('UTC_TIMESTAMP',$fixed,0);
        $pdo->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY,status TEXT);
            CREATE TABLE products(id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE plans(id INTEGER PRIMARY KEY,product_id INT,name TEXT,raw_hosting_pilot INT);
            CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INT,plan_id INT,name TEXT,service_type TEXT,
                status TEXT,billing_status TEXT,updated_at TEXT);
            CREATE TABLE subscriptions(id INTEGER PRIMARY KEY,service_id INT,customer_id INT,status TEXT,next_invoice_at TEXT,
                current_period_ends_at TEXT,activated_at TEXT,last_invoice_id INT,current_amount TEXT,currency TEXT);
            CREATE TABLE orders(id INTEGER PRIMARY KEY,customer_id INT,order_type TEXT,status TEXT,total_amount TEXT,
                currency TEXT,paid_at TEXT,created_at TEXT,updated_at TEXT);
            CREATE TABLE order_items(id INTEGER PRIMARY KEY,order_id INT,service_id INT,description TEXT,unit_amount TEXT,
                quantity INT,total_amount TEXT,created_at TEXT);
            CREATE TABLE invoices(id INTEGER PRIMARY KEY,customer_id INT,order_id INT,status TEXT,total_amount TEXT,currency TEXT,
                due_at TEXT,paid_at TEXT,stripe_checkout_exposure INT,created_at TEXT,updated_at TEXT);
            CREATE TABLE invoice_items(id INTEGER PRIMARY KEY,invoice_id INT,description TEXT,amount TEXT,created_at TEXT);
            CREATE TABLE service_events(service_id INT,event_type TEXT,message TEXT,created_at TEXT);
            CREATE TABLE raw_hosting_invoice_coverage(subscription_id INT,invoice_id INT,starts_at_utc TEXT,ends_at_utc TEXT,
                period_kind TEXT,amount_cents INT,currency TEXT);
            CREATE TABLE payments(invoice_id INT,gateway TEXT,amount TEXT);
            CREATE TABLE notifications(id INTEGER PRIMARY KEY,customer_id INT,channel TEXT,event_type TEXT,subject TEXT,message TEXT,
                status TEXT,context_json TEXT,created_at TEXT);
            CREATE TABLE audit_logs(actor_user_id INT,action TEXT,entity_type TEXT,entity_id INT,context_json TEXT,created_at TEXT);
            CREATE TABLE jobs(id INTEGER PRIMARY KEY,type TEXT,payload_json TEXT,status TEXT,attempts INT,max_attempts INT,
                available_at TEXT,created_by INT,created_at TEXT,updated_at TEXT);
            INSERT INTO customers VALUES (1,'active'),(2,'active'),(3,'active'),(4,'active');
            INSERT INTO products VALUES(1,'Website');
            INSERT INTO plans VALUES(1,1,'Standard',0),(2,1,'Raw',1);
            INSERT INTO services VALUES
              (10,1,1,'First','website_hosting','active','current',NULL),
              (20,2,1,'Middle','website_hosting','active','current',NULL),
              (30,3,1,'Last','website_hosting','active','current',NULL),
              (40,4,2,'Raw','website_hosting','active','current',NULL);
            INSERT INTO subscriptions VALUES
              (10,10,1,'active','2026-12-01 00:00:00','2026-12-01 00:00:00','2026-11-01 00:00:00',NULL,'8.00','USD'),
              (20,20,2,'active','2026-12-02 00:00:00','2026-12-02 00:00:00','2026-11-02 00:00:00',NULL,'9.00','USD'),
              (30,30,3,'active','2026-12-03 00:00:00','2026-12-03 00:00:00','2026-11-03 00:00:00',NULL,'10.00','USD'),
              (40,40,4,'active','2026-12-04 00:00:00','2026-12-04 00:00:00','2026-11-04 00:00:00',99,'11.00','USD');
            INSERT INTO raw_hosting_invoice_coverage VALUES(40,99,'2026-11-04 00:00:00','2026-12-04 00:00:00','first',1100,'USD');
            CREATE TRIGGER refuse_middle BEFORE INSERT ON service_events
                WHEN NEW.service_id=20 BEGIN SELECT RAISE(ABORT,'synthetic late write failure'); END;");
        $seen=static fn():array=>$pdo->query("SELECT oi.service_id FROM order_items oi JOIN orders o ON o.id=oi.order_id
            JOIN invoices i ON i.order_id=o.id JOIN invoice_items ii ON ii.invoice_id=i.id
            WHERE o.order_type='renewal' ORDER BY oi.service_id")->fetchAll(PDO::FETCH_COLUMN);
        $run=static function () use ($app): string {
            try { $app->billing()->handleRenewalSweep([]); }
            catch (RuntimeException $error) { return $error->getMessage(); }
            return '';
        };
        $failure=$run();
        test_assert_same([10,30],$seen());
        test_assert_true(str_contains($failure,'standard renewals require review: 1 (first service #20)'));
        test_assert_true(str_contains($failure,'raw hosting renewals require review: 1 (first service #40)'));
        test_assert_true(!str_contains($failure,'synthetic late write failure'));
        foreach (['orders','order_items','invoices','invoice_items','service_events','notifications','jobs'] as $table) {
            test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn(),$table);
        }
        test_assert_same('current',$pdo->query('SELECT billing_status FROM services WHERE id=20')->fetchColumn());
        test_assert_same($failure,$run());
        test_assert_same([10,30],$seen());

        $pdo->exec('DROP TRIGGER refuse_middle');
        test_assert_true(str_contains($run(),'raw hosting renewals require review: 1'));
        test_assert_same([10,20,30],$seen());
        foreach (['orders','invoices','notifications','jobs'] as $table) {
            test_assert_same(3,(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn(),$table);
        }
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    },
];
