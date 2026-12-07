<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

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
            || !self::session($context['settled_session'] ?? null) || !self::session($context['additional_session'] ?? null)
            || $context['settled_session'] === $context['additional_session']
            || !is_int($context['amount_minor'] ?? null) || $context['amount_minor'] < 1
            || !is_string($context['currency'] ?? null) || preg_match('/^[a-zA-Z]{3}$/D', $context['currency']) !== 1) {
            return null;
        }
        return ['auditId'=>$auditId, 'invoiceId'=>$invoiceId, 'settled'=>$context['settled_session'],
            'additional'=>$context['additional_session'], 'amountMinor'=>$context['amount_minor'],
            'currency'=>strtoupper($context['currency']), 'recordedAt'=>$recordedAt];
    }

    /**
     * @phpstan-assert-if-true string $value
     * @psalm-assert-if-true non-empty-string $value
     */
    private static function session(mixed $value): bool
    {
        return is_string($value) && !str_contains(strtolower($value), '_secret_') && preg_match('/^cs_[A-Za-z0-9_]{1,240}$/D', $value) === 1;
    }
}
