<?php

declare(strict_types=1);

use Tests\Support\AnnualDomainFixture;

function test_registration_renewal(
    AnnualDomainFixture $journey, PDO $db, int $owner, int $actor, string $receipt, array $post
): void {
    $visit = $journey->visit(...);
    $service = (int) basename($receipt);
    $endpoint = $receipt . '/renewal';
    $other = (int) $db->query("SELECT service_id FROM domain_registration_terms
        WHERE customer_id=$owner AND domain_name='north.net'")->fetchColumn();
    $invariants = static function () use ($db): array {
        $rows = [];
        foreach (['domain_registration_terms','services','domains','orders','order_items','payments','invoices',
                  'subscriptions','jobs','standalone_domain_links','websites','dns_records','mailboxes'] as $table) {
            $rows[$table] = $db->query("SELECT * FROM $table ORDER BY 1")->fetchAll();
        }
        return $rows;
    };
    $history = static fn (): array => $db->query("SELECT * FROM standalone_renewal_choices
        WHERE service_id=$service ORDER BY revision")->fetchAll(PDO::FETCH_ASSOC);
    $before = $invariants();
    $reviewedTerms = static function (string $html): string {
        test_assert_same(1, preg_match('/name="reviewed_terms" value="([a-f0-9]{64})"/', $html, $match));
        return $match[1];
    };
    $opened = $visit($receipt)['html'];
    test_assert_true(str_contains($opened, 'one more year at $22.49 USD'));
    $terms = $reviewedTerms($opened);
    $on = $post + ['revision'=>'0', 'choice'=>'automatic', 'confirm'=>'yes', 'reviewed_terms'=>$terms];
    $off = ['choice'=>'manual', 'revision'=>'1'] + $on;

    // Even at revision zero, a confirmation is scoped to the registration
    // and saved rate the owner actually saw. Query data cannot fill the form.
    $otherTerms = $reviewedTerms($visit('/domains/' . $other)['html']);
    test_assert_true($terms !== $otherTerms);
    foreach ([$otherTerms, '', [$terms]] as $wrong) {
        test_assert_same(409, $visit($endpoint, ['reviewed_terms'=>$wrong] + $on)['status']);
    }
    test_assert_same(409, $visit($endpoint . '?reviewed_terms=' . $terms, array_diff_key($on, ['reviewed_terms'=>1]))['status']);
    $db->exec("UPDATE domain_registration_terms SET renewal_amount=49.95 WHERE service_id=$service");
    try {
        $changed = $visit($endpoint, $on);
        test_assert_same(409, $changed['status']);
        test_assert_true(str_contains($changed['html'], $receipt . '#renewal'));
        test_assert_true(!str_contains($changed['html'], $terms));
        $fresh = $visit($receipt)['html'];
        test_assert_true(str_contains($fresh, 'one more year at $49.95 USD'));
        test_assert_true($terms !== $reviewedTerms($fresh));
        test_assert_same([], $history());
    } finally {
        $db->exec("UPDATE domain_registration_terms SET renewal_amount=22.49 WHERE service_id=$service");
    }
    test_assert_same($terms, $reviewedTerms($visit($receipt)['html']));
    test_assert_same($before, $invariants());
    echo "[PASS] Renewal consent rejects a changed price and another registration at the same revision. Reopening shows current terms.\n";
    test_assert_same(403, $visit($endpoint, ['_csrf'=>'bad'] + $on)['status']);
    $_SESSION['admin_customer_preview'] = true;
    test_assert_same(403, $visit($endpoint, $on)['status']);
    unset($_SESSION['admin_customer_preview']);
    test_assert_same(422, $visit($endpoint.'?confirm=yes', array_diff_key($on, ['confirm'=>1]))['status']);
    foreach ([['choice'=>['manual']], ['choice'=>'yes'], ['revision'=>['0']], ['revision'=>'00']] as $invalid) {
        test_assert_same(422, $visit($endpoint, $invalid + $on)['status']);
    }
    test_assert_same(409, $visit($endpoint, ['choice'=>'manual'] + $on)['status']);
    $db->exec("CREATE TRIGGER test_renewal_audit BEFORE INSERT ON audit_logs FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='TEST_RENEWAL_ROLLBACK'");
    try {
        $failed = $visit($endpoint, $on);
        test_assert_same(503, $failed['status']);
        test_assert_true(str_contains($failed['html'], $receipt . '#renewal'));
        test_assert_true(!str_contains($failed['html'], 'TEST_RENEWAL_ROLLBACK'));
        test_assert_same([], $history());
    } finally {
        $db->exec('DROP TRIGGER test_renewal_audit');
    }

    // The catalog listing has already been retired. Only the accepted annual rate applies.
    $result = $visit($endpoint, $on + ['renewal_amount'=>'0.01','service_id'=>$other,'actor_user_id'=>1]);
    test_assert_same(303, $result['status']);
    test_assert_same($receipt . '#renewal', $result['headers']['Location']);
    test_assert_same(409, $visit($endpoint, $on)['status']);
    $changes = $history();
    test_assert_same(1, count($changes));
    $change = $changes[0];
    test_assert_same($actor, (int) $change['actor_user_id']);
    test_assert_same($owner, (int) $change['customer_id']);
    test_assert_same('22.49', $change['renewal_amount']);
    test_assert_same('USD', $change['currency']);
    test_assert_same(1, (int) $change['term_years']);
    test_assert_same('standalone-choice-v1', $change['terms_version']);
    test_assert_true(!empty($change['accepted_at']));
    test_assert_same('automatic', $change['renewal_choice']);
    $active = $visit($receipt)['html'];
    test_assert_true(str_contains($active, 'Switch to manual renewal'));
    test_assert_true(str_contains($active, 'Renewal at checkout</dt><dd>Manual'));
    // A mismatched record cannot fall back to checkout and silently re-enable an old choice.
    $db->exec("UPDATE standalone_renewal_choices SET renewal_amount=99.90 WHERE service_id=$service");
    try {
        $unavailable = $visit($receipt);
        test_assert_same(200, $unavailable['status']);
        test_assert_true(str_contains($unavailable['html'], 'Check renewal settings again'));
        test_assert_true(str_contains($unavailable['html'], '$22.49 USD'));
        test_assert_true(!str_contains($unavailable['html'], 'Save renewal choice'));
        test_assert_same(409, $visit($endpoint, $off)['status']);
    } finally {
        $db->exec("UPDATE standalone_renewal_choices SET renewal_amount=22.49 WHERE service_id=$service");
    }

    $clock = $journey->app->db()->pdo();
    $expiry = (int) $clock->query("SELECT UNIX_TIMESTAMP(expires_at) FROM domain_registration_terms
        WHERE service_id=$service")->fetchColumn();
    try {
        $clock->exec('SET SESSION timestamp=' . ($expiry - 30 * 86400 - 1));
        test_assert_true(!str_contains($visit($receipt)['html'], 'ends within 30 days'));
        $clock->exec('SET SESSION timestamp=' . ($expiry - 30 * 86400));
        test_assert_true(str_contains($visit('/domains')['html'], 'Expires soon'));
        test_assert_true(str_contains($visit($receipt)['html'], 'ends within 30 days'));
        $clock->exec("SET SESSION timestamp=$expiry");
        test_assert_true(str_contains($visit($receipt)['html'], 'This test term has ended'));
        test_assert_same(303, $visit($endpoint, $off)['status']);
        test_assert_true(!str_contains($visit($receipt)['html'], 'Switch to automatic renewal'));
        test_assert_same(409, $visit($endpoint, ['revision'=>'2'] + $on)['status']);
    } finally {
        $clock->exec('SET SESSION timestamp=DEFAULT');
    }
    test_assert_same(409, $visit($endpoint, $on)['status']);
    test_assert_same(['automatic','manual'], array_column($history(), 'renewal_choice'));
    test_assert_same($change, $history()[0]);
    test_assert_same(0, (int) $db->query("SELECT COUNT(*) FROM standalone_renewal_choices WHERE service_id=$other")->fetchColumn());
    test_assert_true(str_contains($visit('/domains/'.$other)['html'], 'Switch to manual renewal'));
    test_assert_same(2, (int) $db->query("SELECT COUNT(*) FROM audit_logs
        WHERE entity_id=$service AND action='domain.renewal_choice_saved'")->fetchColumn());
    test_assert_same($before, $invariants());
    echo "[PASS] Per-domain renewal updates keep the original annual rate and receipt. Stale tabs, failed audits and expiry cannot re-enable renewal.\n";
}
