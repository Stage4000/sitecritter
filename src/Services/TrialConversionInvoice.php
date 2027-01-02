<?php

declare(strict_types=1);

namespace App\Services;

/** Shared read model for the customer and Super Admin trial records. */
final class TrialConversionInvoice
{
    // e is the original enrollment and s its customer- and plan-bound website.
    // Keep i for the staff record, but only o confirms the original conversion.
    // A later renewal can have the same owner, website and monthly price.
    // Check the conversion audit written in the same transaction as the invoice.
    public const JOINS = <<<'SQL'
        LEFT JOIN invoices i ON e.status='converted'
            AND i.id=e.converted_invoice_id AND i.customer_id=e.customer_id
        LEFT JOIN orders o ON o.id=i.order_id AND o.customer_id=e.customer_id
            AND BINARY o.order_type='renewal'
            AND BINARY o.currency='USD' AND BINARY i.currency='USD'
            AND BINARY e.currency='USD'
            AND (
                SELECT COUNT(*)=1 AND COUNT(CASE WHEN line.service_id=s.id
                    AND line.quantity=1 AND line.unit_amount=e.paid_amount
                    AND line.total_amount=e.paid_amount THEN 1 END)=1
                FROM order_items line WHERE line.order_id=o.id
            )
            AND (
                SELECT COUNT(*)=1 AND COUNT(CASE WHEN audit.actor_user_id IS NULL
                    AND OCTET_LENGTH(audit.context_json)<=2048 AND JSON_VALID(audit.context_json)
                    AND BINARY JSON_EXTRACT(audit.context_json,'$.customer_id')=BINARY CAST(e.customer_id AS CHAR)
                    AND BINARY JSON_EXTRACT(audit.context_json,'$.invoice_id')=BINARY CAST(i.id AS CHAR)
                    AND BINARY JSON_UNQUOTE(JSON_EXTRACT(audit.context_json,'$.terms_sha256'))=BINARY e.terms_sha256
                    THEN 1 END)=1
                FROM audit_logs audit
                WHERE audit.entity_type='service' AND audit.entity_id=s.id
                  AND audit.action='billing.signup_trial_converted'
            )
        SQL;
}
