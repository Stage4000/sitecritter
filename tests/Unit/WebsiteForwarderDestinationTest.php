<?php
declare(strict_types=1);

use App\Services\NativeMailboxAliasLookup;
use App\Services\WebsiteForwarderDestination;

function linked_forwarder_destination_db(): PDO
{
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->sqliteCreateFunction('NOW', static fn (): string => '2026-12-07 00:00:00');
    $db->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, service_type TEXT, status TEXT, parent_service_id INTEGER, parent_hold_service_id INTEGER,suspension_reason TEXT);
        CREATE TABLE domains(id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER, domain_name TEXT, status TEXT);
        CREATE TABLE mailboxes(id INTEGER PRIMARY KEY, service_id INTEGER, domain_id INTEGER, email_address TEXT UNIQUE,local_part TEXT,
            status TEXT, service_hold INTEGER, provisioned_at TEXT, mailbox_path TEXT, quota_mb INTEGER);
        CREATE TABLE mail_forwarders(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,source_address TEXT UNIQUE,
            destination_address TEXT,status TEXT,created_at TEXT,updated_at TEXT);
        INSERT INTO services VALUES
          (10,1,'website_hosting','active',NULL,NULL,NULL),(11,1,'email_service','active',10,NULL,NULL),(12,1,'email_service','active',10,NULL,NULL),
          (20,2,'website_hosting','active',NULL,NULL,NULL),(21,2,'email_service','active',20,NULL,NULL);
        INSERT INTO domains VALUES(30,10,1,'one.example.test','active'),(31,10,1,'two.example.test','dns_ready'),(32,20,2,'other.example.test','active');
        INSERT INTO mailboxes VALUES
          (50,11,30,'front@one.example.test','front','active',0,'2026-12-01','/synthetic',512),
          (51,11,31,'sales@two.example.test','sales','active',0,'2026-12-01','/synthetic',2048),
          (52,12,30,'sibling@one.example.test','sibling','active',0,'2026-12-01','/synthetic',512),
          (53,21,32,'other@other.example.test','other','active',0,'2026-12-01','/synthetic',512),
          (54,11,30,'held@one.example.test','held','active',1,'2026-12-01','/synthetic',512),
          (55,11,30,'pending@one.example.test','pending','active',0,NULL,NULL,512);");
    $cols=array_column($db->query('PRAGMA table_info(services)')->fetchAll(PDO::FETCH_ASSOC),'name');
    if (!in_array('suspension_reason',$cols,true)) { $db->exec('ALTER TABLE services ADD COLUMN suspension_reason TEXT NULL'); }
    $db->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY,status TEXT); INSERT INTO customers VALUES(1,'active'),(2,'active')");
    return $db;
}

return [
    'linked forwarder creation binds both domains and findable active inbox in the native authority' => static function (): void {
        $db = linked_forwarder_destination_db();
        $source = 'sales@one.example.test';
        $target = 'sales@two.example.test';
        $save = static fn (string $address, string $dest, int $customer = 1, int $sourceDomain = 30): int =>
            WebsiteForwarderDestination::insert($db, $customer, 11, $sourceDomain, $address, $dest);
        foreach ([
            [$source, 'person@gmail.com'], [$source, 'nobody@one.example.test'],
            [$source, 'sibling@one.example.test'], [$source, 'other@other.example.test'],
            [$source, 'held@one.example.test'], [$source, 'pending@one.example.test'],
            ['front@one.example.test',$target], [$source,$source], [$source,$target,2],
            [$source,$target,1,32],
        ] as $input) {
            test_assert_throws(static fn () => $save(...$input), DomainException::class);
        }
        foreach (["UPDATE services SET parent_hold_service_id=10 WHERE id=11",
            "UPDATE services SET status='suspended' WHERE id=10",
            "UPDATE services SET suspension_reason='separate saved hold' WHERE id=10",
            "UPDATE services SET suspension_reason='separate saved hold' WHERE id=11",
            "UPDATE domains SET status='pending_dns' WHERE id=30",
            "UPDATE domains SET status='pending_dns' WHERE id=31",
            "UPDATE mailboxes SET local_part='corrupt' WHERE id=51"] as $fault) {
            $db->exec($fault);
            test_assert_throws(static fn () => $save($source,$target), DomainException::class);
            $db->exec("UPDATE services SET status='active',parent_hold_service_id=NULL,suspension_reason=NULL;
                UPDATE domains SET status='active'; UPDATE mailboxes SET local_part='sales' WHERE id=51");
        }
        test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM mail_forwarders')->fetchColumn());
        $id = $save($source,$target);
        test_assert_true($id > 0);
        test_assert_same(['relativeMaildir'=>'service-11/domains/two.example.test/mailboxes/sales/Maildir','quotaMb'=>2048],
            (new NativeMailboxAliasLookup($db))->plan($source,1,11));
        test_assert_same(null,(new NativeMailboxAliasLookup($db))->plan($source,2,11));
        test_assert_same(6,(int)$db->query('SELECT COUNT(*) FROM mailboxes')->fetchColumn());
        $db->exec("INSERT INTO mail_forwarders VALUES
         (10,11,31,'sales@two.example.test','front@one.example.test','active','2026-12-01','2026-12-01')");
        test_assert_throws(static fn () => $save('another@one.example.test',$target), DomainException::class);
    },
    'linked forwarder choices show only the current saved eligible same-service inbox addresses' => static function (): void {
        $db = linked_forwarder_destination_db();
        $parent = ['id'=>10,'customer_id'=>1,'service_type'=>'website_hosting','status'=>'active','parent_hold_service_id'=>null];
        $service = ['id'=>11,'customer_id'=>1,'service_type'=>'email_service','status'=>'active','parent_service_id'=>10,
            'parent_hold_service_id'=>null,'parent_service'=>$parent,
            'domains'=>$db->query('SELECT * FROM domains WHERE service_id=10')->fetchAll(PDO::FETCH_ASSOC),
            'mailboxes'=>$db->query('SELECT * FROM mailboxes')->fetchAll(PDO::FETCH_ASSOC)];
        test_assert_same(['front@one.example.test','sales@two.example.test'], WebsiteForwarderDestination::savedOptions($service));
        $service['mail_forwarders'] = [['status'=>'active','source_address'=>'front@one.example.test']];
        test_assert_same(['sales@two.example.test'], WebsiteForwarderDestination::savedOptions($service));
        $service['suspension_reason'] = 'synthetic hold';
        test_assert_same([],WebsiteForwarderDestination::savedOptions($service));
        $service['suspension_reason'] = '  ';
        test_assert_same(['sales@two.example.test'],WebsiteForwarderDestination::savedOptions($service));
        $service['parent_service']['suspension_reason'] = 'synthetic hold';
        test_assert_same([],WebsiteForwarderDestination::savedOptions($service));
        $service['parent_service']['suspension_reason'] = null;
        $service['parent_service']['status'] = 'suspended';
        test_assert_same([],WebsiteForwarderDestination::savedOptions($service));
    },

    'replacement choices use saved eligible inboxes and exclude current destination and source' => static function (): void {
        $db = linked_forwarder_destination_db();
        $parent = ['id'=>10,'customer_id'=>1,'service_type'=>'website_hosting','status'=>'active','parent_hold_service_id'=>null];
        $service = ['id'=>11,'customer_id'=>1,'service_type'=>'email_service','status'=>'active','parent_service_id'=>10,
            'parent_hold_service_id'=>null,'parent_service'=>$parent,
            'domains'=>$db->query('SELECT * FROM domains WHERE service_id=10')->fetchAll(PDO::FETCH_ASSOC),
            'mailboxes'=>$db->query('SELECT * FROM mailboxes')->fetchAll(PDO::FETCH_ASSOC)];
        $forwarder = ['id'=>70,'service_id'=>11,'domain_id'=>30,'source_address'=>'alias@one.example.test',
            'destination_address'=>'front@one.example.test','status'=>'paused'];
        test_assert_same(['sales@two.example.test'], WebsiteForwarderDestination::replacementOptions($service,$forwarder));
        test_assert_same([], WebsiteForwarderDestination::replacementOptions($service,array_replace($forwarder,['source_address'=>'sales@two.example.test','domain_id'=>31])));
        foreach ([['service_id'=>16],['status'=>'unknown'],['domain_id'=>999],['source_address'=>'alias@foreign.example.test']] as $fault) {
            test_assert_same([],WebsiteForwarderDestination::replacementOptions($service,array_replace($forwarder,$fault)));
        }
        $service['parent_service']['status']='suspended';
        test_assert_same([],WebsiteForwarderDestination::replacementOptions($service,$forwarder));
    },
];
