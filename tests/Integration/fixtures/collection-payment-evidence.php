<?php
declare(strict_types=1);

use App\Application;

// BillingSuspensionAdmissionTest owns this freshly migrated disposable database.
// Exercise the actual sweep without running a worker or dispatching external mail.
return static function (Application $app, PDO $pdo, callable $seed): void {
    foreach (range(41, 47) as $id) {
        $seed($id, $id % 2 + 1);
    }
    $pdo->exec("UPDATE invoices SET status='unpaid' WHERE id BETWEEN 41 AND 43;
        UPDATE orders SET status='pending' WHERE id BETWEEN 41 AND 43;
        UPDATE services SET billing_status='current' WHERE id BETWEEN 41 AND 43;
        UPDATE invoices SET paid_at=NOW() WHERE id IN (41,44);
        UPDATE orders SET paid_at=NOW() WHERE id IN (42,45);
        UPDATE orders SET status='paid' WHERE id=47;
        UPDATE services SET suspension_reason='Manual review' WHERE id=46;
        INSERT INTO payments(invoice_id,amount,gateway,reference,paid_at,created_at)
            VALUES(43,1,'manual','synthetic-partial',NOW(),NOW()),(46,9,'stripe','synthetic-full',NOW(),NOW())");
    $rows = static fn(string $sql): array => $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    // The alert and its private audit reference must roll back as a pair.
    $pdo->exec("CREATE TRIGGER reject_collection_log BEFORE INSERT ON audit_logs
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic audit problem'");
    try {
        test_assert_throws(fn () => $app->billing()->handleCollectionsSweep(), PDOException::class, 'Synthetic audit problem');
        test_assert_same([], $rows('SELECT id FROM operator_alerts'));
        test_assert_same(false, $pdo->inTransaction());
    } finally {
        $pdo->exec('DROP TRIGGER reject_collection_log');
    }

    $app->billing()->handleCollectionsSweep();
    $app->billing()->handleCollectionsSweep();
    test_assert_same([], $rows("SELECT id,status FROM invoices WHERE id BETWEEN 41 AND 43 AND status<>'unpaid'"),
        'An invoice with a payment trace must not enter collections.');
    test_assert_same([], $rows("SELECT id,status FROM services WHERE id BETWEEN 41 AND 47 AND status<>'active'"),
        'Payment evidence must stop a new suspension even if the invoice already says overdue.');
    test_assert_same([], $rows("SELECT event_type FROM service_events WHERE service_id BETWEEN 41 AND 47"));
    test_assert_same([], $rows('SELECT id FROM notifications'));
    test_assert_same([], $rows('SELECT type FROM jobs'));
    test_assert_same([], $rows("SELECT id FROM services WHERE id BETWEEN 41 AND 43 AND billing_status<>'current'"));
    test_assert_same([], $rows("SELECT id FROM orders WHERE id BETWEEN 41 AND 43 AND status<>'pending'"));
    $events = $rows("SELECT entity_id,context_json FROM audit_logs WHERE action='billing.collection_review'
        AND entity_type='invoice' ORDER BY entity_id");
    test_assert_same(range(41, 47), array_map('intval', array_column($events, 'entity_id')));
    $references = [];
    foreach ($events as $event) {
        $context = json_decode($event['context_json'], true, 8, JSON_THROW_ON_ERROR);
        test_assert_same(['operator_alert_id'], array_keys($context));
        $references[] = $context['operator_alert_id'];
    }
    sort($references);
    $alerts = $rows("SELECT id,title,message,context_json FROM operator_alerts
        WHERE source='billing_collection_review' AND status='open' AND severity='warning' ORDER BY id");
    test_assert_same($references, array_map('intval', array_column($alerts, 'id')));
    test_assert_same(7, count(array_unique($references)));
    test_assert_true(!str_contains(json_encode($alerts, JSON_THROW_ON_ERROR), 'synthetic-'));
    test_assert_same('Manual review', $pdo->query('SELECT suspension_reason FROM services WHERE id=46')->fetchColumn());
    test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());

    // Simulate an independent correction of an erroneous timestamp. It is the
    // saved ledger, never the alert decision, that governs a later sweep.
    $pdo->exec("UPDATE orders SET paid_at=NULL WHERE id=42;
        UPDATE invoices SET due_at=DATE_SUB(NOW(),INTERVAL 1 DAY) WHERE id=42");
    $app->billing()->handleCollectionsSweep();
    $app->billing()->handleCollectionsSweep();
    test_assert_same('overdue', $pdo->query('SELECT status FROM invoices WHERE id=42')->fetchColumn());
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn());
    test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.suspend'")->fetchColumn());
    test_assert_same(7, (int) $pdo->query('SELECT COUNT(*) FROM operator_alerts')->fetchColumn());
    echo "[PASS] Conflicting payment evidence stops notices and suspension with one transactional review per invoice\n";
};
