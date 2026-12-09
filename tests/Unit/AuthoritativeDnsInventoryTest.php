<?php

declare(strict_types=1);

use App\Services\AuthoritativeDnsInventory;

return [
    'DNS publication inventory reports exact saved record and zone binding references without publishing' => static function (): void {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE dns_zones(id INTEGER PRIMARY KEY, domain_id INT, customer_id INT, service_id INT, zone_name TEXT);
            CREATE TABLE domains(id INTEGER PRIMARY KEY, customer_id INT, service_id INT, domain_name TEXT, dns_target TEXT);
            CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INT, service_type TEXT);
            CREATE TABLE dns_records(id INTEGER PRIMARY KEY, zone_id INT, type TEXT, value TEXT);
            INSERT INTO services VALUES(10,5,'website_hosting'),(11,6,'website_hosting'),(12,5,'email_service');
            INSERT INTO domains VALUES(1,5,10,'pilot.invalid','203.0.113.10'),(2,5,10,'moved.invalid','10.19.1.9'),
                (3,5,12,'mail.invalid',NULL);
            INSERT INTO dns_zones VALUES(1,1,5,10,'pilot.invalid'),(2,2,6,11,'old.invalid'),(3,3,5,12,'mail.invalid');
            INSERT INTO dns_records VALUES(10,1,'A','10.19.1.9'),(11,1,'A','198.51.100.6'),(12,1,'AAAA','2001:db8::12'),
                (13,1,'AAAA','fd00::1'),(14,1,'AAAA','10.19.1.9'),(15,1,'TXT','203.0.113.4'),(16,3,'A','127.0.0.1')");
        $query = new AuthoritativeDnsInventory();
        $first = $query->page($db, 0, 1);
        test_assert_same(1, $first['zones_scanned']);
        test_assert_same(1, $first['next_after_zone_id']);
        test_assert_same([
            ['zone_id'=>1,'domain_id'=>1,'record_id'=>null,'issue'=>'website_target_placeholder_or_local_only'],
            ['zone_id'=>1,'domain_id'=>1,'record_id'=>11,'issue'=>'address_record_placeholder_or_local_only'],
            ['zone_id'=>1,'domain_id'=>1,'record_id'=>12,'issue'=>'address_record_placeholder_or_local_only'],
            ['zone_id'=>1,'domain_id'=>1,'record_id'=>14,'issue'=>'address_record_invalid'],
        ], $first['findings']);
        $second = $query->page($db, 1, 2);
        test_assert_same(2, $second['zones_scanned']);
        test_assert_same(null, $second['next_after_zone_id']);
        test_assert_same([
            ['zone_id'=>2,'domain_id'=>2,'record_id'=>null,'issue'=>'zone_binding_mismatch'],
            ['zone_id'=>3,'domain_id'=>3,'record_id'=>16,'issue'=>'address_record_placeholder_or_local_only'],
        ], $second['findings']);
        test_assert_true(!str_contains((string) json_encode($first), 'pilot.invalid'));
        test_assert_same(7, (int) $db->query('SELECT COUNT(*) FROM dns_records')->fetchColumn());
    },
    'An empty DNS inventory page reports no findings and no continuation' => static function (): void {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE dns_zones(id INT, domain_id INT, customer_id INT, service_id INT, zone_name TEXT);
            CREATE TABLE domains(id INT, customer_id INT, service_id INT, domain_name TEXT, dns_target TEXT);
            CREATE TABLE services(id INT, customer_id INT, service_type TEXT);
            CREATE TABLE dns_records(id INT, zone_id INT, type TEXT, value TEXT)');
        test_assert_same(['zones_scanned'=>0,'next_after_zone_id'=>null,'findings'=>[]], (new AuthoritativeDnsInventory())->page($db, 0));
    },
];
