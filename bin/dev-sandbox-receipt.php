<?php

declare(strict_types=1);

use App\Support\DevelopmentObservation;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}

try {
    // Private input only. Never take identifiers or billing data in argv.
    if (($argc ?? 0) !== 1 || stream_isatty(STDIN)) {
        throw new RuntimeException();
    }
    $input = stream_get_contents(STDIN, 160);
    if (!is_string($input)
        || !preg_match('/\A([1-9][0-9]{0,18}) ([1-9][0-9]{0,18}) ([1-9][0-9]{0,9}) ([0-9a-f]{64})(?:\r?\n)?\z/', $input, $fields)
        || (string) (int) $fields[1] !== $fields[1] || (string) (int) $fields[2] !== $fields[2]) {
        throw new RuntimeException();
    }

    [, $invoiceId, $customerId, $usdCents, $eventDigest] = $fields;
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $db = DevelopmentObservation::connect($app);

    // One consistent read. Count every payment and relevant audit row before
    // checking the match. A restored database may also contain a second
    // claim on the same Checkout or event outside the requested invoice.
    // Keep the exclusions inside CASE so no conflicting row is filtered out.
    $query = $db->prepare(<<<'SQL'
        SET STATEMENT max_statement_time=5 FOR
        SELECT COUNT(*) = 1 AND COUNT(CASE WHEN
            BINARY i.status='paid' AND i.paid_at IS NOT NULL AND BINARY i.currency='USD' AND i.total_amount * 100 = ?
            AND BINARY o.status='paid' AND o.paid_at IS NOT NULL AND BINARY o.currency='USD' AND o.total_amount=i.total_amount
            AND p.amount=i.total_amount AND BINARY p.gateway='stripe' AND BINARY p.reference=BINARY s.session_id
            AND s.session_id REGEXP '^cs_[a-zA-Z0-9_]{1,240}$'
            AND BINARY a.action='billing.invoice_paid' AND BINARY a.entity_type='invoice' AND a.actor_user_id IS NULL
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(a.context_json,'$.order_id'))=BINARY CAST(o.id AS CHAR)
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(a.context_json,'$.order_type'))=BINARY o.order_type
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(a.context_json,'$.sandbox_event_sha256'))=BINARY ?
            AND NOT EXISTS (
                SELECT 1 FROM payments other_payment
                WHERE other_payment.id<>p.id AND other_payment.gateway='stripe'
                  AND BINARY other_payment.reference=BINARY p.reference
            )
            AND NOT EXISTS (
                SELECT 1 FROM audit_logs other_receipt
                WHERE other_receipt.id<>a.id AND other_receipt.entity_type='invoice'
                  AND other_receipt.action='billing.invoice_paid'
                  AND BINARY JSON_UNQUOTE(JSON_EXTRACT(other_receipt.context_json,'$.sandbox_event_sha256'))=BINARY ?
            )
            THEN 1 END) = 1
        FROM invoices i
        JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
        JOIN invoice_stripe_checkout_attempts s ON s.invoice_id=i.id AND s.customer_id=i.customer_id
        JOIN payments p ON p.invoice_id=i.id
        JOIN audit_logs a ON a.entity_type='invoice' AND a.entity_id=i.id
            AND a.action IN ('billing.invoice_paid','billing.stripe_additional_payment')
        WHERE i.id=? AND i.customer_id=?
          AND (SELECT COUNT(*) FROM information_schema.tables
               WHERE table_schema=DATABASE() AND engine='InnoDB' AND table_type='BASE TABLE'
                 AND table_name IN ('orders','invoices','payments','invoice_stripe_checkout_attempts','audit_logs'))=5
        SQL);
    $query->execute([(int) $usdCents, $eventDigest, $eventDigest, (int) $invoiceId, (int) $customerId]);
    $result = $query->fetchColumn();
    if (!in_array($result, [0, 1, '0', '1'], true)) {
        throw new RuntimeException();
    }
    $matched = (int) $result === 1;
    echo json_encode([
        'format' => 1,
        'observed_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        'settlement_receipt' => $matched ? 'matched' : 'unverified',
        'provider_delivery_verified' => false,
        'service_transition_verified' => false,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    exit($matched ? 0 : 3);
} catch (Throwable) {
    fwrite(STDERR, "Receipt observation unavailable. Check the development target, private input and database.\n");
    exit(2);
}
