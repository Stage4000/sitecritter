<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SiteConnectionFixture.php';

use Tests\Support\SiteConnectionFixture;

function savedEmailInventoryFixture(callable $verify): void
{
    $fixture = new SiteConnectionFixture();
    try {
        $pdo = $fixture->pdo;
        $pdo->exec("ALTER TABLE services ADD COLUMN parent_service_id INTEGER;
            ALTER TABLE services ADD COLUMN plan_id INTEGER;
            ALTER TABLE services ADD COLUMN purchased_mailbox_slots INTEGER;
            CREATE TABLE plans(id INTEGER PRIMARY KEY,email_accounts INTEGER,billing_model TEXT,billing_unit_amount TEXT);
            CREATE TABLE subscriptions(service_id INTEGER UNIQUE, customer_id INTEGER, billing_model TEXT,
                billing_unit_amount TEXT, billing_quantity INTEGER, billing_interval TEXT, interval_count INTEGER,
                current_amount TEXT, currency TEXT);
            INSERT INTO plans(id,email_accounts) VALUES(1,5);
            INSERT INTO services(id,customer_id,name,status,service_type,parent_service_id,plan_id,purchased_mailbox_slots)
                VALUES (20,1,'Synthetic inboxes','active','email_service',10,1,2),
                    (21,1,'Second inbox service','active','email_service',11,1,NULL),
                    (22,2,'Foreign inboxes','active','email_service',12,1,2),
                    (23,1,'Invalid parent','active','email_service',12,1,2);
            CREATE TABLE mailboxes(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,email_address TEXT,quota_mb INTEGER,
                status TEXT,password_hash TEXT,mailbox_path TEXT,responder_message TEXT,last_error TEXT);
            CREATE TABLE mail_forwarders(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,
                source_address TEXT,destination_address TEXT,status TEXT);
            INSERT INTO mailboxes VALUES(1,20,30,'hello@example.com',1024,'active','PRIVATE-PASSWORD-HASH','PRIVATE-PATH','PRIVATE-RESPONDER','PRIVATE-ERROR'),
                (2,22,32,'foreign@example.net',1024,'active','FOREIGN','FOREIGN','FOREIGN','FOREIGN'),
                (3,20,30,'second@example.com',1024,'suspended','PRIVATE','PRIVATE','PRIVATE','PRIVATE'),
                (4,21,31,'neighbor@example.org',1024,'active','PRIVATE','PRIVATE','PRIVATE','PRIVATE');
            INSERT INTO mail_forwarders VALUES(1,20,30,'sales@example.com','hello@example.com','active'),
                (2,20,30,'archive@example.com','archive@example.invalid','paused'),
                (3,22,32,'foreign-alias@example.net','foreign@example.net','active');");
        $send = static fn (int $id=20, array $query=[]): array => $fixture->dispatch(
            'GET','/services/'.$id,query:['download_email_inventory'=>'1'] + $query
        );
        $verify($fixture,$send);
    } finally { $fixture->close(); }
}

return [
    'Direct owner downloads exact saved mailbox and forwarder inventory without private internals' => static function (): void {
        savedEmailInventoryFixture(static function (SiteConnectionFixture $f, callable $send): void {
            $before=$f->pdo->query('SELECT total_changes()')->fetchColumn();
            $f->pdo->exec('PRAGMA query_only=ON');
            [$status,$headers,$body]=$send(20,['mailbox_page'=>99,'customer'=>2]);
            test_assert_same(200,$status);
            test_assert_same('private, no-store',$headers['Cache-Control']);
            test_assert_same('attachment; filename="sitecritter-saved-email-inventory.json"',$headers['Content-Disposition']);
            $data=json_decode($body,true,32,JSON_THROW_ON_ERROR);
            test_assert_same(20,$data['service_id']);
            test_assert_same(false,$data['verified_live']);
            test_assert_same(2,$data['saved_mailbox_allowance']);
            test_assert_same([
                ['address'=>'hello@example.com','quota_mb'=>1024,'status'=>'active'],
                ['address'=>'second@example.com','quota_mb'=>1024,'status'=>'suspended'],
            ],$data['mailboxes']);
            test_assert_same([
                ['from'=>'sales@example.com','to'=>'hello@example.com','status'=>'active'],
                ['from'=>'archive@example.com','to'=>'archive@example.invalid','status'=>'paused'],
            ],$data['forwarders']);
            foreach (['PRIVATE','foreign','neighbor'] as $private) {
                test_assert_true(!str_contains($body,$private));
            }
            [,,$legacy]=$send(21);
            test_assert_same(5,json_decode($legacy,true,32,JSON_THROW_ON_ERROR)['saved_mailbox_allowance']);
            test_assert_same($before,$f->pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0,$f->observer->calls);
        });
    },
    'A mailbox inventory requires matching saved terms and never exports an unpurchased catalog limit' => static function (): void {
        savedEmailInventoryFixture(static function (SiteConnectionFixture $f, callable $send): void {
            $f->pdo->exec("UPDATE plans SET billing_model='email_per_inbox_month', billing_unit_amount='8.00';
                INSERT INTO subscriptions VALUES(20,1,'email_per_inbox_month','1.50',2,'month',1,'3.00','USD')");
            [$status,,$body]=$send();
            test_assert_same(200,$status);
            test_assert_same(2,json_decode($body,true,32,JSON_THROW_ON_ERROR)['saved_mailbox_allowance']);
            foreach ([
                'UPDATE services SET purchased_mailbox_slots=NULL WHERE id=20',
                'UPDATE services SET purchased_mailbox_slots=3 WHERE id=20',
                'UPDATE subscriptions SET customer_id=2',
                "UPDATE subscriptions SET current_amount='1.50'",
                "UPDATE subscriptions SET billing_interval='year'",
                'UPDATE subscriptions SET billing_quantity=NULL',
                'DELETE FROM subscriptions; UPDATE services SET purchased_mailbox_slots=NULL WHERE id=20',
            ] as $mismatch) {
                $f->pdo->beginTransaction();
                $f->pdo->exec($mismatch);
                $before=$f->pdo->query('SELECT total_changes()')->fetchColumn();
                [$status,$headers,$body]=$send();
                test_assert_same(409,$status);
                test_assert_same('private, no-store',$headers['Cache-Control']);
                test_assert_true(!isset($headers['Content-Disposition']) && str_contains($body,'inbox count'));
                test_assert_true(!str_contains($body,'@') && !str_contains($body,'1.50'));
                test_assert_same($before,$f->pdo->query('SELECT total_changes()')->fetchColumn());
                $f->pdo->rollBack();
            }
            test_assert_same(409,$send(21)[0]);
            test_assert_same(404,$send(22)[0]);
        });
    },
    'Mailbox inventory denies other owners, a hosting root, a foreign parent, Admin and Support' => static function (): void {
        savedEmailInventoryFixture(static function (SiteConnectionFixture $f, callable $send): void {
            foreach ([10,22,23,9999] as $id) {
                [$status,$headers,$body]=$send($id);
                test_assert_same(404,$status);
                test_assert_true(!isset($headers['Content-Disposition']) && !str_contains($body,'example'));
            }
            foreach ([2,4,5,null] as $actor) {
                $f->actor=$actor;
                [$status,$headers,$body]=$send();
                test_assert_same($actor===null?302:404,$status);
                test_assert_true(!isset($headers['Content-Disposition']) && !str_contains($body,'example'));
            }
            $f->actor=1;
            $_SESSION['admin_customer_preview']=true;
            [$status,$headers,]=$send();
            test_assert_same(403,$status);
            test_assert_true(!isset($headers['Content-Disposition']));
        });
    },
    'Mailbox inventory refuses stale domains and over-limit collections without a partial file' => static function (): void {
        savedEmailInventoryFixture(static function (SiteConnectionFixture $f, callable $send): void {
            $pdo=$f->pdo;
            foreach (["UPDATE mailboxes SET domain_id=32 WHERE id=1","UPDATE mail_forwarders SET source_address='wrong@example.net' WHERE id=1"] as $stale) {
                $pdo->beginTransaction();
                $pdo->exec($stale);
                [$status,$headers,$body]=$send();
                test_assert_same(503,$status);
                test_assert_true(!isset($headers['Content-Disposition'])&&!str_contains($body,'example'));
                $pdo->rollBack();
            }
            $add=$pdo->prepare("INSERT INTO mail_forwarders VALUES (?,20,30,?,'hello@example.com','active')");
            for ($id=100;$id<1100;$id++) { $add->execute([$id,'route'.$id.'@example.com']); }
            [$status,$headers,$body]=$send();
            test_assert_same(413,$status);
            test_assert_true(!isset($headers['Content-Disposition'])&&!str_contains($body,'example'));
        });
    },
];
