<?php

declare(strict_types=1);

use Tests\Support\AnnualDomainFixture;

function test_domain_rates(AnnualDomainFixture $journey, PDO $db): void
{
    $visit = $journey->visit(...);
    $path = '/admin/products/94/renewal';
    $field = static function (string $html, string $key): string {
        test_assert_same(1, preg_match('/name="' . $key . '" value="([a-f0-9]{64})"/', $html, $match), $key);
        return $match[1];
    };
    $unchanged = static function () use ($db): array {
        $snapshot = [];
        foreach (['plans','products','orders','domain_registration_terms','standalone_renewal_choices',
                  'services','domains','subscriptions','payments','invoices','jobs'] as $table) {
            $snapshot[$table] = $db->query("SELECT * FROM $table ORDER BY 1,2")->fetchAll(PDO::FETCH_ASSOC);
        }
        return $snapshot;
    };
    $before = $unchanged();
    $customer = $_SESSION;
    test_assert_same(403, $visit($path)['status']);
    test_assert_same(403, $visit($path, ['_csrf'=>csrf_token()])['status']);
    $actor = $journey->signInCatalogAdmin();
    $catalog = $visit('/admin/products');
    test_assert_same(200, $catalog['status']);
    test_assert_true(str_contains($catalog['html'], 'href="' . $path . '"'));
    test_assert_same(404, $visit('/admin/products/60/renewal')['status']);
    $open = $visit($path);
    test_assert_same(200, $open['status']);
    test_assert_same('private, no-store, max-age=0', $open['headers']['Cache-Control']);
    test_assert_true(str_contains($open['html'], 'Unassigned'));
    $base = ['_csrf'=>csrf_token(), 'version'=>$field($open['html'], 'version'),
        'intent'=>'review', 'extension'=>'.COM', 'amount'=>'27.3'];
    foreach (['admin_customer_preview', 'customer_support_session'] as $mode) {
        $_SESSION[$mode] = true;
        test_assert_same(403, $visit($path)['status']);
        // The router retires an invalid support session on the first request.
        $_SESSION[$mode] = true;
        test_assert_same(403, $visit($path, $base)['status']);
        unset($_SESSION[$mode]);
    }
    test_assert_same(403, $visit($path, ['_csrf'=>'bad'] + $base)['status']);
    foreach ([['amount'=>'0'], ['amount'=>'1.234'], ['amount'=>'1000000'], ['amount'=>['4.00']],
              ['extension'=>'shop.com'], ['extension'=>'.a'], ['extension'=>'..net'], ['extension'=>['net']]] as $wrong) {
        test_assert_same(422, $visit($path, $wrong + $base)['status']);
    }
    $offer = static fn () => $db->query('SELECT suffix,plan_id,renewal_amount FROM annual_domain_offers ORDER BY suffix')->fetchAll(PDO::FETCH_ASSOC);
    $review = static function (array $input) use ($path, $field, $visit): array {
        $page = $visit($path, $input);
        test_assert_same(200, $page['status']);
        return ['intent'=>'save', 'review'=>$field($page['html'], 'review'), 'confirm'=>'yes'] + $input;
    };
    $initial = $offer();
    $save = $review($base);
    test_assert_same($initial, $offer());
    test_assert_same(422, $visit($path . '?confirm=yes', array_diff_key($save, ['confirm'=>1]))['status']);
    test_assert_same(409, $visit($path, ['amount'=>'31.00'] + $save)['status']);
    test_assert_same(409, $visit($path, ['extension'=>'studio'] + $save)['status']);
    test_assert_same(409, $visit($path, $review(['extension'=>'net'] + $base))['status']);
    test_assert_same($initial, $offer());

    // A registration edit in another tab cannot be paired with yesterday's confirmation.
    $db->exec('UPDATE plans SET billing_unit_amount=98.00 WHERE id=94');
    try {
        test_assert_same(409, $visit($path, $save)['status']);
        test_assert_same($initial, $offer());
    } finally {
        $db->exec('UPDATE plans SET billing_unit_amount=99.99 WHERE id=94');
    }
    $db->exec("CREATE TRIGGER reject_rate_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='FIXTURE_PRIVATE_RATE_FAILURE'");
    try {
        $failure = $visit($path, $save);
        test_assert_same(503, $failure['status']);
        test_assert_true(!str_contains($failure['html'], 'FIXTURE_PRIVATE_RATE_FAILURE'));
        test_assert_same($initial, $offer());
    } finally {
        $db->exec('DROP TRIGGER reject_rate_audit');
    }
    $saved = $visit($path, ['plan_id'=>'95','billing_unit_amount'=>'0.01'] + $save);
    test_assert_same(303, $saved['status']);
    test_assert_same($path, $saved['headers']['Location']);
    test_assert_same(409, $visit($path, $save)['status']);
    test_assert_same('27.30', $offer()[0]['renewal_amount']);
    test_assert_same($initial[0], $offer()[1]);
    $base['version'] = $field($visit($path)['html'], 'version');
    test_assert_same(409, $visit($path, ['extension'=>'other'] + $base)['status']);
    $update = $review(['amount'=>'28.75'] + $base);
    $db->exec('UPDATE platform_owner SET user_id=NULL, bound_at=NULL WHERE singleton=1');
    try {
        test_assert_same(403, $visit($path, $update)['status']);
        test_assert_same('27.30', $offer()[0]['renewal_amount']);
    } finally {
        $db->exec("UPDATE platform_owner SET user_id=$actor, bound_at=NOW() WHERE singleton=1");
    }
    test_assert_same(303, $visit($path, $update)['status']);
    test_assert_same('28.75', $offer()[0]['renewal_amount']);
    test_assert_same(409, $visit($path, $update)['status']);
    $events = $db->query("SELECT context_json FROM audit_logs WHERE action='catalog.product_renewal_saved'
        AND actor_user_id=$actor AND entity_type='plan' AND entity_id=94 ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    test_assert_same(2, count($events));
    test_assert_same(['suffix'=>'com', 'registration_usd'=>'99.99', 'previous_renewal_usd'=>'27.30', 'renewal_usd'=>'28.75'],
        json_decode($events[1], true, flags: JSON_THROW_ON_ERROR));
    $journey->app->audit()->log($actor, 'catalog.product_renewal_saved', 'plan', 94, [
        'suffix'=>'invalidrate', 'registration_usd'=>'83.28', 'previous_renewal_usd'=>null,
        'renewal_usd'=>['PRIVATE_RATE_FIXTURE'],
    ]);
    $history = $visit('/admin/audit?q=catalog.product_renewal_saved');
    foreach (['.invalidrate', '$83.28 USD', 'PRIVATE_RATE_FIXTURE'] as $private) {
        test_assert_true(!str_contains($history['html'], $private));
    }
    test_assert_same(200, $history['status']);
    foreach (['Previous renewal', '$27.30 USD', 'New annual renewal', '$28.75 USD', '.com'] as $expected) {
        test_assert_true(str_contains($history['html'], $expected), 'Missing audit field ' . $expected);
    }
    test_assert_same($before, $unchanged());
    $_SESSION = $customer;
    $quoted = $visit('/domains/search', ['_csrf'=>csrf_token(), 'name'=>'newquote.com']);
    test_assert_same(200, $quoted['status']);
    test_assert_true(str_contains($quoted['html'], '$99.99 USD') && str_contains($quoted['html'], '$28.75 USD'));
    test_assert_same($before, $unchanged());
    echo "[PASS] Annual catalog review protects extension ownership, historical terms and consent. New quotes and audited rates agree.\n";
}
