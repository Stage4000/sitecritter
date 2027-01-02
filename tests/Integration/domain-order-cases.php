<?php

declare(strict_types=1);

use App\Application;
use Tests\Support\AnnualDomainFixture;

require_once dirname(__DIR__) . '/Support/AnnualDomainFixture.php';

function test_annual_registration(Application $application, PDO $read): void
{
    $journey = new AnnualDomainFixture($application->config('db'));
    $visit = $journey->visit(...);
    $owner = $journey->register('Northline');
    $company = (int) $owner['customer_id'];
    $actor = (int) $owner['id'];
    $post = ['_csrf' => csrf_token()];
    $check = static fn (string $name): array => $visit('/domains/search', $post + ['name' => $name]);
    $review = static function (string $name) use ($check, $post): array {
        $page = $check($name);
        test_assert_same(200, $page['status'], 'Review');
        test_assert_same('private, no-store', $page['headers']['Cache-Control']);
        test_assert_true((bool) preg_match('/name="review" value="([a-f0-9]{32})"/', $page['html'], $token));
        return $post + ['review' => $token[1], 'renewal' => 'manual', 'accept' => 'yes'];
    };
    $catalog = $visit('/catalog');
    test_assert_true(str_contains($catalog['html'], 'Find a domain'));
    test_assert_true(str_contains($catalog['html'], '$22.49 USD'));
    test_assert_same(0, (int) $read->query("SELECT COUNT(*) FROM services WHERE customer_id=$company")->fetchColumn());
    $totals = static function () use ($read): array {
        $counts = [];
        foreach (['domains','orders','services','order_items','domain_registration_terms','invoices','subscriptions',
                  'payments','jobs','websites','dns_zones','dns_records','mailboxes','audit_logs'] as $table) {
            $counts[$table] = (int) $read->query("SELECT COUNT(*) FROM $table")->fetchColumn();
        }
        return $counts;
    };
    $before = $totals();
    foreach (['evergreen.com', 'EVERGREEN.COM.'] as $alias) {
        $result = $check($alias);
        test_assert_same(422, $result['status'], 'Managed alias must remain unavailable');
        test_assert_true(str_contains($result['html'], 'That name is unavailable.'));
        test_assert_true(!str_contains($result['html'], 'fixture-private-id'));
    }
    // Another owner's operation can be held after a quote, before local fulfillment.
    $pending = $review('orchard.net');
    $read->exec("INSERT INTO domain_registrar_operations
        (job_id,service_id,customer_id,domain_name,active_domain,context_json,context_sha256,
         state,latest_attempt_id,created_at,updated_at)
        VALUES (990,60,60,'orchard.net','orchard.net','{}',REPEAT('0',64),'held',991,NOW(),NOW())");
    foreach (['held','uncertain'] as $state) {
        $read->prepare('UPDATE domain_registrar_operations SET state=? WHERE job_id=990')->execute([$state]);
        $result = $check('orchard.net');
        test_assert_same(422, $result['status']);
        test_assert_true(str_contains($result['html'], 'That name is unavailable.'));
        test_assert_true(!str_contains($result['html'], 'custody@example.invalid'));
        test_assert_same(409, $visit('/domains/order', $pending)['status']);
        test_assert_same($before, $totals());
    }
    $read->exec("UPDATE domain_registrar_operations SET state='cancelled',active_domain=NULL WHERE job_id=990");
    test_assert_same(200, $check('orchard.net')['status']);
    echo "[PASS] Existing names and open registrar holds are unavailable on search and rechecked before recording.\n";
    foreach (['taken.com', 'site.bad', 'www.green.com', 'bad..com', 'a/b.com', 'https://test.net', 'xn--invalid.com'] as $name) {
        test_assert_same(422, $check($name)['status']);
    }
    test_assert_same(403, $visit('/domains/search?_csrf=ignored', ['name' => 'cedar.com'])['status']);
    $read->exec("UPDATE annual_domain_offers SET suffix='io' WHERE plan_id=95");
    test_assert_true(str_contains($check('cedar.io')['html'], 'Premium names'));
    $read->exec("UPDATE annual_domain_offers SET suffix='net' WHERE plan_id=95");
    $read->exec("UPDATE annual_domain_offers SET renewal_amount=0 WHERE plan_id=94");
    test_assert_same(422, $check('cedar.com')['status']);
    $read->exec("UPDATE annual_domain_offers SET renewal_amount=22.49 WHERE plan_id=94");
    $first = $review('Cedar.COM.');
    test_assert_same(422, $visit('/domains/order?accept=yes', array_diff_key($first, ['accept'=>1]))['status']);
    test_assert_same(422, $visit('/domains/order', ['renewal' => ['manual']] + $first)['status']);
    $read->exec("UPDATE users SET email='changed@example.invalid' WHERE id=$actor");
    $correct = $visit('/domains/order', ['accept' => ''] + $first);
    test_assert_same(409, $correct['status']);
    test_assert_true(!str_contains($correct['html'], 'northline@example.invalid'));
    test_assert_same(409, $visit('/domains/order', $first)['status']);
    $read->exec("UPDATE users SET email='northline@example.invalid' WHERE id=$actor");
    $read->exec('UPDATE annual_domain_offers SET renewal_amount=24.01 WHERE plan_id=94');
    test_assert_same(409, $visit('/domains/order', ['renewal'=>''] + $first)['status']);
    test_assert_same(409, $visit('/domains/order', $first)['status']);
    $read->exec('UPDATE annual_domain_offers SET renewal_amount=22.49 WHERE plan_id=94');
    $read->exec('UPDATE plans SET is_active=0 WHERE id=94');
    test_assert_same(409, $visit('/domains/order', $first)['status']);
    $read->exec('UPDATE plans SET is_active=1 WHERE id=94');
    $expired = $review('expired.com');
    $_SESSION['annual_domain_reviews'][$expired['review']]['issued'] -= 901;
    test_assert_same(409, $visit('/domains/order', $expired)['status']);
    $read->exec("UPDATE customers SET status='suspended' WHERE id=$company");
    test_assert_same(403, $visit('/domains/order', $first)['status']);
    $read->exec("UPDATE customers SET status='active' WHERE id=$company");
    $read->exec("INSERT INTO user_roles SELECT $actor,id,NOW() FROM roles WHERE name='support'");
    test_assert_same(403, $visit('/domains/order', $first)['status']);
    $read->exec("DELETE ur FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE r.name='support' AND ur.user_id=$actor");
    $_SESSION['admin_customer_preview'] = true;
    test_assert_same(403, $visit('/domains/order', $first)['status']);
    unset($_SESSION['admin_customer_preview']);
    foreach ([['env' => 'production'], ['registrar' => ['provider'=>'namesilo','order_rehearsal'=>true]],
              ['registrar' => ['provider'=>'simulated']]] as $override) {
        $off = new Application($override + $journey->app->config());
        test_assert_same(404, $visit('/domains/order', $first, $off)['status']);
        test_assert_same(404, $visit('/domains', [], $off)['status']);
        test_assert_true(!str_contains($visit('/catalog', [], $off)['html'], 'Find a domain'));
    }
    test_assert_same($before, $totals());
    echo "[PASS] Registration without a website reaches annual offers. Unavailable, stale and unauthorized reviews make no orders.\n";

    // Competing work on this customer must finish before a new registration.
    $connection = $journey->app->db()->pdo();
    $wait = (int) $connection->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();
    $read->beginTransaction();
    try {
        $read->query("SELECT id FROM customers WHERE id=$company FOR UPDATE")->fetchColumn();
        $connection->exec('SET SESSION innodb_lock_wait_timeout=1');
        $busy = $visit('/domains/order', $first);
        test_assert_same(503, $busy['status']);
        test_assert_true(str_contains($busy['html'], 'Check saved domains'));
        test_assert_true(!$connection->inTransaction());
    } finally {
        $read->rollBack();
        $connection->exec("SET SESSION innodb_lock_wait_timeout=$wait");
    }
    test_assert_same($before, $totals());
    echo "[PASS] A competing owner lock returns a safe retry without partial writes.\n";

    $read->exec("CREATE TRIGGER test_late_domain_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='TEST_AUDIT_ROLLBACK'");
    try {
        $failed = $visit('/domains/order', $first);
        test_assert_same(503, $failed['status']);
        test_assert_true(!str_contains($failed['html'], 'TEST_AUDIT_ROLLBACK'));
        test_assert_same($before, $totals());
    } finally {
        $read->exec('DROP TRIGGER test_late_domain_audit');
    }
    $stale = $review('cedar.com');
    $response = $visit('/domains/order', $first + ['name'=>'wrong.net', 'registration_amount'=>0, 'customer_id'=>1]);
    test_assert_same(303, $response['status']);
    $location = $response['headers']['Location'];
    test_assert_true((bool) preg_match('~^/domains/[1-9][0-9]*$~', $location));
    $expected = $before;
    foreach (['domains','orders','services','order_items','domain_registration_terms','audit_logs'] as $table) {
        $expected[$table]++;
    }
    test_assert_same($expected, $totals());
    test_assert_same($location, $visit('/domains/order', $first)['headers']['Location']);
    test_assert_same(409, $visit('/domains/order', ['renewal'=>'automatic'] + $first)['status']);
    test_assert_same(409, $visit('/domains/order', $stale)['status']);
    test_assert_same($expected, $totals());
    $saved = $read->query("SELECT t.*, d.is_primary, d.dns_target, s.parent_service_id, o.total_amount, o.status, o.paid_at
        FROM domain_registration_terms t JOIN services s ON s.id=t.service_id JOIN domains d ON d.id=t.domain_id
        JOIN orders o ON o.id=t.order_id WHERE t.customer_id=$company")->fetch();
    test_assert_same('cedar.com', $saved['domain_name']);
    test_assert_same((int) $saved['service_id'], (int) basename($location));
    test_assert_same(1, (int) $saved['term_years']);
    test_assert_same('18.99', $saved['registration_amount']);
    test_assert_same('22.49', $saved['renewal_amount']);
    test_assert_same('18.99', $saved['total_amount']);
    test_assert_same('manual', $saved['renewal_choice']);
    test_assert_same('simulated', $saved['status']);
    test_assert_same('unassigned', $saved['dns_authority']);
    test_assert_same(null, $saved['parent_service_id']);
    test_assert_same(null, $saved['dns_target']);
    test_assert_same(null, $saved['paid_at']);
    test_assert_same(0, (int) $saved['is_primary']);
    test_assert_same((new DateTimeImmutable($saved['registered_at']))->modify('+1 year')->format('Y-m-d H:i:s'), $saved['expires_at']);
    test_assert_same($location, $visit('/services/'.$saved['service_id'])['headers']['Location']);
    $home = $visit('/dashboard')['html'];
    test_assert_true(str_contains($home, 'Manage standalone domains'));
    test_assert_true(str_contains($home, 'View registration and renewal'));
    test_assert_true(!str_contains($home, 'Other services'));
    // Shadow the offers table on this disposable connection only. The owned
    // registration and its accepted annual terms are stored independently.
    $connection = $journey->app->db()->pdo();
    $connection->exec('CREATE TEMPORARY TABLE annual_domain_offers (fixture_only INT)');
    try {
        $held = $visit('/domains');
        test_assert_same(200, $held['status'], 'Saved registrations remain accessible without offer data');
        test_assert_same('private, no-store', $held['headers']['Cache-Control']);
        test_assert_true(str_contains($held['html'], 'cedar.com') && str_contains($held['html'], 'href="'.$location.'"'));
        test_assert_true(str_contains($held['html'], 'Try loading prices again'));
        test_assert_true(str_contains($held['html'], 'At checkout · $18.99 USD first year · $22.49 USD renewal'));
        $older = $visit('/domains?before=500');
        test_assert_true(str_contains($older['html'], 'href="/domains?before=500"'));
        $_SESSION['admin_customer_preview'] = true;
        test_assert_same(403, $visit('/domains')['status']);
        unset($_SESSION['admin_customer_preview']);
        test_assert_true(!str_contains($held['html'], 'action="/domains/search"'));
        test_assert_true(!str_contains($held['html'], 'custody@example.invalid'));
        test_assert_true(!str_contains($held['html'], 'annual_domain_offers'));
        $existing = $visit($location);
        test_assert_same(200, $existing['status']);
        test_assert_true(str_contains($existing['html'], '$18.99 USD') && str_contains($existing['html'], '$22.49 USD'));
        test_assert_same(503, $check('newoffer.com')['status']);
        test_assert_same($expected, $totals());
    } finally {
        $connection->exec('DROP TEMPORARY TABLE annual_domain_offers');
    }
    test_assert_true(str_contains($visit('/domains')['html'], 'action="/domains/search"'));
    $connection->exec('CREATE TEMPORARY TABLE domain_registration_terms (fixture_only INT)');
    try {
        $unknown = $visit('/domains');
        test_assert_same(503, $unknown['status']);
        test_assert_true(!str_contains($unknown['html'], 'No saved registrations'));
        test_assert_true(!str_contains($unknown['html'], 'action="/domains/search"'));
    } finally {
        $connection->exec('DROP TEMPORARY TABLE domain_registration_terms');
    }
    echo "[PASS] Saved domain terms remain available through an offer outage and recovery.\n";
    $read->exec('UPDATE plans SET billing_unit_amount=99.99 WHERE id=94');
    $read->exec('DELETE FROM annual_domain_offers WHERE plan_id=94');
    $receipt = $visit($location)['html'];
    test_assert_true(str_contains($receipt, '$18.99 USD') && str_contains($receipt, '$22.49 USD'));
    test_assert_same($location, $visit('/domains/order', $first)['headers']['Location']);
    $another = $review('north.net');
    test_assert_same(303, $visit('/domains/order', ['renewal'=>'automatic'] + $another)['status']);
    test_assert_same(['manual','automatic'], $read->query("SELECT renewal_choice FROM domain_registration_terms
        WHERE customer_id=$company ORDER BY service_id")->fetchAll(PDO::FETCH_COLUMN));
    $read->exec('DELETE FROM annual_domain_offers WHERE plan_id=95');
    $none = $visit('/domains')['html'];
    test_assert_true(str_contains($none, 'New orders are unavailable') && str_contains($none, 'cedar.com'));
    test_assert_true(!str_contains($none, 'action="/domains/search"'));
    test_assert_true(!str_contains($none, 'Try loading prices again'));
    test_assert_true(str_contains($none, 'At checkout · $18.99 USD first year · $22.49 USD renewal'));
    test_assert_true(!str_contains($none, '$99.99 USD'));
    test_assert_true(!str_contains($visit('/catalog')['html'], 'Find a domain'));
    $read->exec("INSERT INTO annual_domain_offers(suffix, plan_id, renewal_amount) VALUES ('net',95,24.95)");
    echo "[PASS] Late audit rollback, original receipt on replay, price retirement and renewal consent per domain.\n";

    require __DIR__ . '/domain-renewal-cases.php';
    test_registration_renewal($journey, $read, $company, $actor, $location, $post);
    test_assert_same($location, $visit('/domains/order', $first)['headers']['Location']);
    require __DIR__ . '/domain-website-link-cases.php';
    test_registration_link($journey, $read, $company, $location, $post);
    $other = $journey->register('Westwood');
    test_assert_same(404, $visit($location . '/renewal', ['_csrf'=>csrf_token(),'choice'=>'automatic','revision'=>'2','confirm'=>'yes'])['status']);
    test_assert_same(404, $visit($location . '/website', ['_csrf'=>csrf_token(),'intent'=>'unlink','revision'=>'1','confirm'=>'yes'])['status']);
    test_assert_same(404, $visit($location)['status']);
    test_assert_true(!str_contains($visit('/domains')['html'], 'north.net'));
    test_assert_same(409, $visit('/domains/order', ['_csrf'=>csrf_token()] + $another)['status']);
    test_assert_same(422, $visit('/domains/search', ['_csrf'=>csrf_token(),'name'=>'north.net'])['status']);
    test_assert_same(0, (int) $read->query('SELECT COUNT(*) FROM services WHERE customer_id='.(int) $other['customer_id'])->fetchColumn());
    echo "[PASS] Another customer cannot open, replay or acquire a saved registration.\n";
}
