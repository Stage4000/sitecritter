<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class StripeReconciliationEvidence
{
    /**
     * Read only the exact alert-bound audit evidence, not arbitrary audit payloads.
     * The calling operator alert detail has already enforced direct super-admin access.
     * @return array{auditId:int,invoiceId:int,settled:string,additional:string,amountMinor:int,currency:string,recordedAt:string}|null
     */
    public static function forAlert(PDO $pdo, int $alertId): ?array
    {
        if ($alertId < 1) {
            return null;
        }
        /** @var mixed $driver */
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $cast = match ($driver) {
            'mysql' => 'CHAR',
            'sqlite' => 'TEXT',
            default => null,
        };
        if ($cast === null) {
            return null;
        }
        $statement = $pdo->prepare("SELECT id,entity_type,entity_id,action,context_json,created_at FROM audit_logs
            WHERE entity_type = 'invoice' AND action = 'billing.stripe_additional_payment'
              AND CAST(CASE WHEN LENGTH(context_json) <= 4096 AND JSON_VALID(context_json)
                  THEN JSON_EXTRACT(context_json, '$.operator_alert_id') ELSE NULL END AS $cast) = ?
            ORDER BY id DESC LIMIT 2");
        $statement->execute([(string) $alertId]);
        /** @var list<array<mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            return null;
        }
        $row = $rows[0];
        $auditId = OperatorAlertProjection::positive($row['id'] ?? null);
        $invoiceId = OperatorAlertProjection::positive($row['entity_id'] ?? null);
        $recordedAt = OperatorAlertProjection::utc($row['created_at'] ?? null);
        /** @var mixed $context */
        $context = is_string($row['context_json'] ?? null) ? json_decode($row['context_json'], true, 8) : null;
        if (($row['action'] ?? null) !== 'billing.stripe_additional_payment' || ($row['entity_type'] ?? null) !== 'invoice'
            || $auditId === null || $invoiceId === null || $recordedAt === null || !is_array($context)
            || ($context['operator_alert_id'] ?? null) !== $alertId
            || !is_string($context['settled_session'] ?? null) || !is_string($context['additional_session'] ?? null)
            || !self::session($context['settled_session']) || !self::session($context['additional_session'])
            || $context['settled_session'] === $context['additional_session']
            || !is_int($context['amount_minor'] ?? null) || $context['amount_minor'] < 1
            || !is_string($context['currency'] ?? null) || strtolower($context['currency']) !== 'usd'
            || !self::matchesPaidInvoice($pdo, $invoiceId, $context['settled_session'], $context['additional_session'], $context['amount_minor'])) {
            return null;
        }
        return ['auditId'=>$auditId, 'invoiceId'=>$invoiceId, 'settled'=>$context['settled_session'],
            'additional'=>$context['additional_session'], 'amountMinor'=>$context['amount_minor'],
            'currency'=>strtoupper($context['currency']), 'recordedAt'=>$recordedAt];
    }

    private static function matchesPaidInvoice(PDO $pdo, int $invoiceId, string $settled, string $additional, int $amountMinor): bool
    {
        // The saved alert can survive a database restore. Do not present its
        // provider references unless the original settlement still agrees.
        $query = $pdo->prepare("SELECT i.total_amount, i.currency, i.paid_at AS invoice_paid_at,
                p.amount, p.reference, p.paid_at AS payment_paid_at
            FROM invoices i JOIN payments p ON p.invoice_id=i.id
            WHERE i.id=? AND i.status='paid' AND p.gateway='stripe'
                AND NOT EXISTS(SELECT 1 FROM payments extra WHERE extra.invoice_id=i.id AND HEX(extra.reference)=HEX(?))
            ORDER BY p.id ASC LIMIT 2");
        if ($query === false || !$query->execute([$invoiceId, $additional])) {
            return false;
        }
        /** @var list<array<mixed>> $rows */
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            return false;
        }
        $saved = $rows[0];
        if (($saved['reference'] ?? null) !== $settled
            || OperatorAlertProjection::utc($saved['invoice_paid_at'] ?? null) === null
            || OperatorAlertProjection::utc($saved['payment_paid_at'] ?? null) === null) {
            return false;
        }
        try {
            return UsdAmount::minorUnits($saved['total_amount'] ?? null, $saved['currency'] ?? null) === $amountMinor
                && UsdAmount::minorUnits($saved['amount'] ?? null, $saved['currency'] ?? null) === $amountMinor;
        } catch (RuntimeException) {
            return false;
        }
    }

    private static function session(string $value): bool
    {
        return !str_contains(strtolower($value), '_secret_') && preg_match('/^cs_[A-Za-z0-9_]{1,240}$/D', $value) === 1;
    }
}
