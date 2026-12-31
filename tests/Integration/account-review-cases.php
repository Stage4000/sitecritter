<?php
declare(strict_types=1);

use App\Http\Request;
use App\Http\Response;

// Reuse the migrated profile fixture. User 1 is now an admin, 2 and 3 belong to different customers.
$accountRouter = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
$review = static function (int $user, array $query = [], array $state = []) use ($accountRouter, $app): array {
    $_SESSION = $state + ['auth_user_id' => $user, 'auth_generation' => 0];
    $response = $accountRouter->dispatch(new Request('GET', '/account/review', $query, [], '', []), $app);
    return array_map(static fn (string $name) => (new ReflectionProperty(Response::class, $name))->getValue($response),
        ['status', 'body', 'headers']);
};

[$status, $html, $headers] = $review(2);
test_assert_same(200, $status);
test_assert_true(str_contains($html, 'No services are recorded'));
test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
test_assert_same('no-referrer', $headers['Referrer-Policy']);

$pdo->exec("INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES (1,'Review','website_hosting',NOW(),NOW());
    INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES (1,1,'Review',10,NOW(),NOW());
    INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
        (11,1,1,'Review <North>','website_hosting','suspended','overdue',NOW(),NOW()),
        (12,1,1,'Team email','email_service','suspended','paid',NOW(),NOW()),
        (13,2,1,'Private South','website_hosting','active','paid',NOW(),NOW());
    UPDATE services SET parent_service_id=11 WHERE id=12;
    INSERT INTO domains(id,customer_id,service_id,domain_name,created_at,updated_at) VALUES
        (11,1,11,'north.example.invalid',NOW(),NOW()),(13,2,13,'south.example.invalid',NOW(),NOW());
    INSERT INTO mailboxes(service_id,domain_id,local_part,email_address,password_hash,created_at,updated_at) VALUES
        (12,11,'first','first@north.example.invalid','synthetic-local',NOW(),NOW()),
        (12,13,'other','other@south.example.invalid','synthetic-neighbor',NOW(),NOW());
    INSERT INTO orders(id,customer_id,status,total_amount,currency,created_at,updated_at) VALUES
        (11,1,'overdue',17.25,'CAD',NOW(),NOW()),(13,2,'pending',380,'USD',NOW(),NOW());
    INSERT INTO invoices(id,customer_id,order_id,status,total_amount,currency,due_at,created_at,updated_at) VALUES
        (71,1,11,'overdue',17.25,'CAD','2026-11-02',NOW(),NOW()),(72,2,13,'unpaid',380,'USD',NOW(),NOW(),NOW()),
        (73,1,13,'unpaid',388,'USD',NOW(),NOW(),NOW());
    INSERT INTO subscriptions(service_id,customer_id,status,current_amount,next_invoice_at,created_at,updated_at)
        VALUES(11,1,'active',17.25,'2027-03-01',NOW(),NOW()), (12,2,'active',38,'2028-11-29',NOW(),NOW());
    INSERT INTO backups(id,service_id,status,created_at,completed_at,storage_path,content_summary_json)
        VALUES (1,11,'completed','2026-01-01','2026-01-02','PRIVATE-BACKUP-LOCATION','{}'),
            (2,11,'failed','2026-01-03',NULL,NULL,NULL),
            (3,13,'completed','2026-01-03','2026-01-04',NULL,'{}')");
$pdo->prepare('UPDATE backups SET content_summary_json=? WHERE id=1')->execute([
    json_encode(['coverage'=>['scope'=>'builder_metadata','builder_metadata'=>true]], JSON_THROW_ON_ERROR),
]);

[$status, $html] = $review(2, ['customer_id'=>'2', 'page'=>'9999']);
test_assert_same(200, $status);
foreach (['Review &lt;North&gt;', 'Access on hold', '/services/11#backups', '1 inbox depends', 'Team email', '1 Mar 2027',
    'Builder content and settings only', '2 Jan 2026', 'Invoice #71', 'CAD 17.25', '1 pending order · 1 open invoice'] as $expected) {
    test_assert_true(str_contains($html, $expected), 'Expected ' . $expected);
}
foreach (['<North>', 'Private South', 'Invoice #72', 'Invoice #73', '4 Jan 2026', '29 Nov 2028', '2 inboxes depend',
    'PRIVATE-BACKUP-LOCATION', 'synthetic-local', 'synthetic-neighbor', '@north.example.invalid', 'south.example.invalid'] as $excluded) {
    test_assert_same(false, str_contains($html, $excluded));
}
[$status, $other] = $review(3);
test_assert_same(200, $status);
test_assert_true(str_contains($other, 'Private South') && !str_contains($other, 'Team email'));
test_assert_same(false, $pdo->inTransaction());
$pdo->exec("UPDATE backups SET completed_at='2025-01-01' WHERE id=1");
test_assert_true(str_contains($review(2)[1], 'Backup date unconfirmed'));
$passed[] = 'Service review follows the owned mailbox chain and matching invoice order, preserves a held service and checks backup scope';

foreach ([[1,[],403], [2,['admin_customer_preview'=>['customer_id'=>1]],403],
    [2,['customer_support_session'=>['customer_id'=>1]],403], [2,['auth_generation'=>5],302]] as [$who,$state,$expected]) {
    [$status, $body] = $review($who, [], $state);
    test_assert_same($expected, $status);
    test_assert_same(false, str_contains($body, 'Team email'));
}
$pdo->exec("UPDATE customers SET status='suspended' WHERE id=1");
test_assert_same(403, $review(2)[0]);
$pdo->exec("UPDATE customers SET status='active' WHERE id=1");
test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn());
// Simulate one unavailable inventory source after the service counts have already succeeded.
$pdo->exec('RENAME TABLE backups TO unavailable_backups');
[$status, $body] = $review(2);
test_assert_same(503, $status);
test_assert_same(false, str_contains($body, 'No services are recorded'));
test_assert_same(false, str_contains($body, 'Team email'));
test_assert_same(false, $pdo->inTransaction());
$passed[] = 'Stale login, staff, switched identity, suspension and interrupted data reads return no partial inventory';
