<?php

declare(strict_types=1);

use App\Application;

/** @param array<string,string> $env */
return static function (Application $app, PDO $db, array $env): void {
    $observe = static function (string $input, int $expected, array $overrides = []) use ($env): void {
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/dev-sandbox-receipt.php'],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, $overrides + $env);
        test_assert_true(is_resource($process));
        try {
            fwrite($pipes[0], $input);
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) { fclose($pipe); }
            }
            $status = proc_close($process);
        }
        test_assert_same($expected, $status, "Receipt observer exited $status instead of $expected");
        if ($expected === 2) {
            test_assert_same('', $output);
            test_assert_same("Receipt observation unavailable. Check the development target, private input and database.\n", $error);
            return;
        }
        test_assert_same('', $error);
        $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        test_assert_same(1, preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/', $report['observed_utc']));
        test_assert_same(['format' => 1, 'observed_utc' => $report['observed_utc'],
            'settlement_receipt' => $expected === 0 ? 'matched' : 'unverified',
            'provider_delivery_verified' => false, 'service_transition_verified' => false], $report);
    };

    $invoice = settlement_renewal($db, settlement_suspended_service($db), 1);
    $session = 'cs_disposable_receipt';
    $db->prepare("INSERT INTO invoice_stripe_checkout_attempts
        (invoice_id,customer_id,attempt_key,fingerprint,started_epoch,session_id)
        VALUES (?,1,REPEAT('e',32),REPEAT('f',64),UNIX_TIMESTAMP(),?)")->execute([$invoice, $session]);
    $digest = hash('sha256', 'evt_disposable_receipt');
    $input = "$invoice 1 9000 $digest\n";
    $observe($input, 3);
    settlement_deliver($app, $invoice, 1, reference: $session);
    $observe($input, 3); // A paid invoice alone cannot establish the sandbox event.

    // This fixture's signed event has no ID. Supply the protected audit field
    // explicitly so the reader can be tested independently of receipt rollout.
    $audit = "action='billing.invoice_paid' AND entity_type='invoice' AND entity_id=$invoice";
    $db->prepare("UPDATE audit_logs SET context_json=JSON_SET(context_json,'$.sandbox_event_sha256',?) WHERE $audit")
        ->execute([$digest]);
    $observe($input, 0);
    settlement_deliver($app, $invoice, 1, reference: $session);
    $observe($input, 0);
    $observe("$invoice 2 9000 $digest", 3);
    $observe("$invoice 1 8999 $digest", 3);
    $observe("$invoice 1 9000 " . hash('sha256', 'evt_later'), 3);
    $observe("$invoice 1 9000 evt_disposable_receipt", 2);
    $observe($input . $input, 2);
    $observe("9999999999999999999 1 9000 $digest", 2);
    $observe($input, 2, ['APP_URL' => 'https://test.sitecritter.com.invalid']);
    $observe($input, 2, ['DB_DSN' => 'sqlite::memory:']);
    // Rehearse an inconsistent restore. An unrelated invoice may have the
    // same total, but must never claim this Checkout or first event.
    $other = settlement_renewal($db, 2, 2);
    $db->exec("INSERT INTO payments(invoice_id, amount, gateway, reference, paid_at, created_at)
        VALUES ($other, 90, 'stripe', 'cs_disposable_other', NOW(), NOW())");
    $otherDigest = hash('sha256', 'evt_disposable_other');
    $db->prepare("INSERT INTO audit_logs(action, entity_type, entity_id, context_json, created_at)
        SELECT 'billing.invoice_paid', 'invoice', id, JSON_OBJECT('order_id', order_id, 'order_type', 'renewal',
            'sandbox_event_sha256', ?), NOW() FROM invoices WHERE id=?")->execute([$otherDigest, $other]);
    $observe($input, 0);
    $reference = $db->prepare('UPDATE payments SET reference=? WHERE invoice_id=?');
    $reference->execute([$session, $other]);
    $observe($input, 3);
    $reference->execute([strtoupper($session), $other]);
    $observe($input, 0); // Provider references are case-sensitive.
    $receipt = $db->prepare("UPDATE audit_logs SET context_json=JSON_SET(context_json,'$.sandbox_event_sha256',?)
        WHERE entity_type='invoice' AND action='billing.invoice_paid' AND entity_id=?");
    $receipt->execute([$digest, $other]);
    $observe($input, 3);
    $receipt->execute([$otherDigest, $other]);
    $observe($input, 0);

    $db->exec("UPDATE payments SET reference=UPPER(reference) WHERE invoice_id=$invoice");
    $observe($input, 3);
    $db->exec("UPDATE payments SET reference=LOWER(reference) WHERE invoice_id=$invoice");
    $observe($input, 0);
    $db->exec("INSERT INTO payments(invoice_id, amount, gateway, reference, paid_at, created_at)
        VALUES ($invoice, 5, 'manual', 'other', NOW(), NOW())");
    $observe($input, 3);
    $db->exec("DELETE FROM payments WHERE invoice_id=$invoice AND gateway='manual'");
    $db->exec("INSERT INTO audit_logs(action, entity_type, entity_id, context_json, created_at)
        VALUES ('billing.invoice_paid', 'invoice', $invoice, '{}', NOW())");
    $observe($input, 3);
    $db->exec("DELETE FROM audit_logs WHERE $audit AND context_json='{}'");
    $observe($input, 0);
    settlement_deliver($app, $invoice, 1, reference: 'cs_disposable_unexpected_extra');
    $observe($input, 3);
    echo "[PASS] Development receipt observation checks one matching payment and audit without disclosing identifiers\n";
};
