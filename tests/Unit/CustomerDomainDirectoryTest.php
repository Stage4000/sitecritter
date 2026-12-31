<?php

declare(strict_types=1);

use App\Services\CustomerDomainDirectory;

function customer_domain_dates_fixture(): PDO
{
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, service_type TEXT, name TEXT);
        CREATE TABLE domains(id INTEGER PRIMARY KEY, customer_id INTEGER, service_id INTEGER, domain_name TEXT,
            registrar_provider TEXT, registrar_status TEXT, expires_at TEXT, registrar_last_error TEXT);
        INSERT INTO services VALUES (1,1,'website_hosting','Studio 10%_A!'), (2,2,'website_hosting','Foreign'),
            (3,1,'email_service','Mailbox'), (4,1,'website_hosting','Studio 1000A');
        INSERT INTO domains VALUES
            (1,1,1,'old.invalid','namesilo','expired','2028-02-28 23:59:59',NULL),
            (2,1,1,'today.invalid','namesilo','active','2028-02-29',NULL),
            (3,1,1,'last.invalid','namesilo','active','2028-03-30 23:59:59',NULL),
            (4,1,4,'later.invalid','namesilo','active','2028-03-31',NULL),
            (5,1,4,'broken.invalid','namesilo','active','2028-02-30',NULL),
            (6,1,4,'error.invalid','namesilo','active','2028-03-01','PRIVATE_RESPONSE'),
            (7,1,4,'pending.invalid','namesilo','pending','2028-03-01',NULL),
            (8,1,4,'outside.invalid',NULL,'external','2028-03-01',NULL),
            (9,2,2,'foreign.invalid','namesilo','active','2028-03-01',NULL),
            (10,1,2,'wrong-service.invalid','namesilo','active','2028-03-01',NULL),
            (11,2,1,'wrong-customer.invalid','namesilo','active','2028-03-01',NULL),
            (12,1,3,'email.invalid','namesilo','active','2028-03-01',NULL),
            (13,1,4,'conflicting.invalid','namesilo','expired','2028-09-20',NULL),
            (14,1,4,'unresolved.invalid','','active','2028-03-01',NULL),
            (15,1,4,'unknown.invalid','other','active','2028-03-01',NULL)");
    $db->exec('PRAGMA query_only=ON');
    return $db;
}

return [
    'Customer domain dates compare UTC calendar days and isolate failed or contradictory records' => static function (): void {
        $db = customer_domain_dates_fixture();
        $now = new DateTimeImmutable('2028-02-28T16:00:00-08:00');
        $all = CustomerDomainDirectory::listing($db, 1, $now);
        test_assert_same('2028-02-29', $all['today']);
        test_assert_same(['past'=>1, 'soon'=>2, 'review'=>6, 'later'=>1, 'external'=>1, 'all'=>11], $all['counts']);
        $ids = array_column($all['records'], 'id');
        test_assert_same([1,2,3,5,13,6,7,15,14,4,8], $ids);
        $rows = array_column($all['records'], null, 'id');
        test_assert_same(null, $rows[5]['date']);
        test_assert_same(null, $rows[8]['date']);
        test_assert_same(true, $rows[6]['failed']);
        test_assert_same('2028-03-01', $rows[6]['date']);
        test_assert_true(!str_contains(json_encode($all, JSON_THROW_ON_ERROR), 'PRIVATE_RESPONSE'));
        foreach (['past'=>[1], 'soon'=>[2,3], 'later'=>[4], 'external'=>[8]] as $name => $expected) {
            $filtered = CustomerDomainDirectory::listing($db, 1, $now, '', $name, 987);
            test_assert_same(1, $filtered['page']);
            test_assert_same($all['counts'], $filtered['counts']);
            test_assert_same($expected, array_column($filtered['records'], 'id'));
        }
        test_assert_same([9], array_column(CustomerDomainDirectory::listing($db, 2, $now)['records'], 'id'));
        test_assert_throws(static fn() => CustomerDomainDirectory::listing($db, 0, $now),
            RuntimeException::class, 'A customer account is required.');
    },
    'Domain calendar filters use literal text in counts and matches and never trust a supplied account' => static function (): void {
        $db = customer_domain_dates_fixture();
        $now = new DateTimeImmutable('2028-02-29T00:00:00Z');
        foreach (['10%_A!', '%', '_', '!', ' studio 10% '] as $query) {
            $matches = CustomerDomainDirectory::listing($db, 1, $now, $query);
            test_assert_same(3, $matches['counts']['all']);
            test_assert_same([1,2,3], array_column($matches['records'], 'id'));
        }
        $list = CustomerDomainDirectory::listing($db, 1, $now, 'ToDaY', ['other'], ['1']);
        test_assert_same('all', $list['filter']);
        test_assert_same([2], array_column($list['records'], 'id'));
        test_assert_same([], CustomerDomainDirectory::listing($db, 1, $now, 'foreign')['records']);
        test_assert_same([], CustomerDomainDirectory::listing($db, 1, $now, '!-!')['records']);
    },
];
