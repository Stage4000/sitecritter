<?php

declare(strict_types=1);

use Tests\Support\AnnualDomainFixture;

function test_registration_link(AnnualDomainFixture $journey, PDO $db, int $owner, string $receipt, array $post): void
{
    $visit = $journey->visit(...);
    $service = (int) basename($receipt);
    $endpoint = $receipt . '/website';
    $id = static fn (array $pair): string => $pair['host'] . '.' . $pair['site'];
    $other = $journey->website(2, 'PRIVATE OTHER WEBSITE');
    $account = $visit($receipt);
    test_assert_true(str_contains($account['html'], 'No active website is available'));
    test_assert_true(!str_contains($account['html'], 'PRIVATE OTHER WEBSITE'));

    $target = $journey->website($owner, 'Pine & Moss');
    $extra = $journey->website($owner, 'Earlier site');
    $host = $target['host'];
    $site = $target['site'];
    $db->prepare("INSERT INTO domains(customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
        VALUES (?,?,'primary.example.invalid',1,'dns_ready',NOW(),NOW())")->execute([$owner, $host]);
    $journey->app->serviceLifecycle()->markSuspended($extra['host'], 'synthetic hold');
    $choose = $visit($receipt)['html'];
    test_assert_true(str_contains($choose, 'Pine &amp; Moss') && !str_contains($choose, 'Earlier site'));
    test_assert_true(!str_contains($choose, 'PRIVATE OTHER WEBSITE'));

    $invariants = static function () use ($db, $service): array {
        $rows = [];
        foreach (['orders','order_items','domains','domain_registration_terms','dns_zones','dns_records','standalone_renewal_choices',
                  'invoices','payments','subscriptions','jobs','mailboxes'] as $table) {
            $rows[$table] = $db->query("SELECT * FROM $table ORDER BY 1")->fetchAll();
        }
        $rows['registration'] = $db->query("SELECT * FROM services WHERE id=$service")->fetch();
        return $rows;
    };
    $before = $invariants();
    $link = $post + ['intent'=>'link','revision'=>'0','website'=>$id($target),'confirm'=>'yes'];
    $unlink = $post + ['intent'=>'unlink','revision'=>'1','confirm'=>'yes'];
    test_assert_same(403, $visit($endpoint, ['_csrf'=>'wrong'] + $link)['status']);
    test_assert_same(422, $visit($endpoint, ['website'=>[]] + $unlink)['status']);
    test_assert_same(422, $visit($endpoint.'?confirm=yes', array_diff_key($link,['confirm'=>1]))['status']);
    test_assert_same(422, $visit($endpoint, ['website'=>[$id($target)]] + $link)['status']);
    foreach ([$id($other), $id($extra), $host.'.'.$other['site'], $service.'.'.$site] as $invalid) {
        $response = $visit($endpoint, ['website'=>$invalid] + $link);
        test_assert_same(409, $response['status']);
        test_assert_true(!str_contains($response['html'], 'PRIVATE OTHER WEBSITE'));
    }
    $clock = $journey->app->db()->pdo();
    try {
        $clock->exec('SET SESSION timestamp=' . (time() + 370 * 86400));
        test_assert_true(str_contains($visit($receipt)['html'], 'This test term has ended'));
        test_assert_same(409, $visit($endpoint, $link)['status']);
    } finally {
        $clock->exec('SET SESSION timestamp=DEFAULT');
    }
    $_SESSION['admin_customer_preview'] = true;
    test_assert_same(403, $visit($endpoint, $link)['status']);
    unset($_SESSION['admin_customer_preview']);
    $db->exec("CREATE TRIGGER test_link_receipt BEFORE INSERT ON audit_logs FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='PRIVATE LINK RECEIPT'");
    try {
        $failure = $visit($endpoint, $link);
        test_assert_same(503, $failure['status']);
        test_assert_true(str_contains($failure['html'], 'Review saved website link'));
        test_assert_true(!str_contains($failure['html'], 'PRIVATE LINK RECEIPT'));
        test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM standalone_domain_links')->fetchColumn());
    } finally {
        $db->exec('DROP TRIGGER test_link_receipt');
    }
    test_assert_same($before, $invariants());

    $result = $visit($endpoint, $link);
    test_assert_same(303, $result['status']);
    test_assert_same($receipt.'#website-link', $result['headers']['Location']);
    test_assert_same(409, $visit($endpoint, $link)['status']);
    test_assert_true(str_contains($visit($receipt)['html'], 'Linked for setup'));
    test_assert_true(str_contains($visit('/services/'.$host)['html'], 'Review cedar.com'));
    test_assert_true(!str_contains($visit('/services/'.$extra['host'])['html'], 'Review cedar.com'));
    $journey->app->serviceLifecycle()->markSuspended($host, 'synthetic hold');
    test_assert_true(str_contains($visit($receipt)['html'], 'Hosting is unavailable'));
    test_assert_same($before, $invariants());
    $journey->app->serviceLifecycle()->markReactivated($host);
    test_assert_true(str_contains($visit($receipt)['html'], 'Linked for setup'));
    $db->exec("UPDATE services SET status='cancelled' WHERE id=$host");
    test_assert_true(str_contains($visit($receipt)['html'], 'Hosting is unavailable'));
    test_assert_same(303, $visit($endpoint, $unlink)['status']);
    test_assert_true(str_contains($visit($receipt)['html'], 'No hosting linked'));
    test_assert_same(409, $visit($endpoint, ['revision'=>'2'] + $link)['status']);
    $journey->app->serviceLifecycle()->markReactivated($extra['host']);
    test_assert_same(303, $visit($endpoint, ['revision'=>'2','website'=>$id($extra)] + $link)['status']);
    test_assert_same(409, $visit($endpoint, $unlink)['status']);
    test_assert_true(str_contains($visit($receipt)['html'], 'Earlier site'));
    // Losing the saved website must not relink the name to a replacement
    // on the same hosting service. The owner can still clear the association.
    $db->exec('DELETE FROM websites WHERE id=' . $extra['site']);
    $db->exec("INSERT INTO websites(service_id,name,site_path,publish_status,theme_json,created_at,updated_at)
        VALUES (" . $extra['host'] . ",'Replacement','/fixture-not-served','draft','{}',NOW(),NOW())");
    $missing = $visit($receipt)['html'];
    test_assert_true(str_contains($missing, 'The original website is unavailable'));
    test_assert_true(!str_contains($missing, 'Replacement'));
    test_assert_true(!str_contains($visit('/services/'.$extra['host'])['html'], 'Review cedar.com'));
    test_assert_same(303, $visit($endpoint, ['revision'=>'3'] + $unlink)['status']);
    test_assert_same($before, $invariants());
    test_assert_same(4, (int) $db->query("SELECT COUNT(*) FROM audit_logs
        WHERE entity_id=$service AND action IN ('domain.website_linked','domain.website_unlinked')")->fetchColumn());
    echo "[PASS] Same-owner website link survives holds and cancellation. Stale tabs cannot unlink a different site. No purchase, DNS, primary, mail or term changes.\n";
}
