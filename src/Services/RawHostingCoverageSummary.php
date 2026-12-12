<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use RuntimeException;

/** Read only the verified invoice’s frozen period; never estimate dates from payments or subscriptions. */
final class RawHostingCoverageSummary
{
    // Shared by the invoice attachment and the website/invoice views. An
    // invoice-only match does not establish the exact purchased service term.
    public const RECORDED_PAYMENT_MATCH_SQL = "(o.status='paid' AND o.paid_at IS NOT NULL
        AND o.currency=i.currency AND o.total_amount=i.total_amount
        AND (SELECT COUNT(*)=1 AND COUNT(CASE WHEN oi.quantity=1
            AND oi.unit_amount=i.total_amount AND oi.total_amount=i.total_amount THEN 1 END)=1
            FROM order_items oi WHERE oi.order_id=o.id)
        AND (SELECT COUNT(*)=1 AND COUNT(CASE WHEN p.gateway='stripe' AND p.paid_at IS NOT NULL
            AND p.amount=i.total_amount THEN 1 END)=1 FROM payments p WHERE p.invoice_id=i.id))";

    /**
     * @param array<mixed> $invoice
     * @return list<string>
     */
    public static function lines(array $invoice): array
    {
        $period = self::period($invoice);
        return $period === null ? [] : [
            'Recorded hosting period: ' . $period['label'],
            'Coverage starts: ' . $period['startsAt'],
            'Coverage ends (exclusive): ' . $period['endsAt'],
        ];
    }

    /**
     * The latest verified paid period for one directly authorized customer website.
     * Never present an unpaid frozen quote or mutable subscription dates as paid coverage.
     * @return array{invoiceId:int,label:string,startsAt:string,endsAt:string}|null
     */
    public static function latestForWebsite(PDO $pdo, int $customerId, int $serviceId): ?array
    {
        return self::read($pdo, $customerId, $serviceId, false);
    }

    /** Read a currently covering paid period only if the recorded rows are unambiguous.
     * @return array{invoiceId:int,label:string,startsAt:string,endsAt:string}|null
     */
    public static function currentForWebsite(PDO $pdo, int $customerId, int $serviceId, DateTimeImmutable $now): ?array
    {
        $window = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        $period = self::read($pdo, $customerId, $serviceId, false, $window);
        return $period !== null && self::position($period, $now) === 'current' ? $period : null;
    }

    /** @param array{invoiceId:int,label:string,startsAt:string,endsAt:string} $period */
    public static function position(array $period, DateTimeImmutable $now): ?string
    {
        if (!str_ends_with($period['startsAt'], ' UTC') || !str_ends_with($period['endsAt'], ' UTC')) {
            return null;
        }
        $start = self::utc(substr($period['startsAt'], 0, -4));
        $end = self::utc(substr($period['endsAt'], 0, -4));
        if ($start === null || $end === null || $start >= $end) { return null; }
        return $now < $start ? 'upcoming' : ($now < $end ? 'current' : 'ended');
    }

    /** The exact paid upfront invoice, without asserting a period has begun. */
    public static function pendingInitialInvoiceForWebsite(PDO $pdo, int $customerId, int $serviceId): ?int
    {
        if ($customerId < 1 || $serviceId < 1) { return null; }
        try {
            $query = $pdo->prepare("SELECT i.id
                FROM services s JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=s.customer_id
                JOIN invoices i ON i.id=sub.last_invoice_id AND i.customer_id=s.customer_id
                JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
                JOIN order_items oi ON oi.order_id=o.id AND oi.service_id=s.id
                WHERE s.id=:service AND s.customer_id=:customer AND s.service_type='website_hosting'
                  AND s.billing_status IN ('paid','current') AND s.status NOT IN ('terminated','cancelled')
                  AND sub.status='pending_activation' AND sub.billing_interval='month' AND sub.interval_count=1
                  AND sub.activated_at IS NULL AND sub.current_period_starts_at IS NULL
                  AND sub.current_period_ends_at IS NULL AND sub.next_invoice_at IS NULL
                  AND sub.current_amount=i.total_amount AND sub.currency=i.currency
                  AND i.status='paid' AND i.paid_at IS NOT NULL AND i.currency='USD' AND i.total_amount>0
                  AND o.order_type='initial' AND o.status='paid' AND o.paid_at IS NOT NULL
                  AND o.currency=i.currency AND o.total_amount=i.total_amount
                  AND oi.quantity=1 AND oi.unit_amount=i.total_amount AND oi.total_amount=i.total_amount
                  AND (SELECT COUNT(*) FROM order_items line WHERE line.order_id=o.id)=1
                  AND (SELECT COUNT(*) FROM service_events m WHERE m.service_id=s.id AND m.event_type='raw_hosting_prepaid')=1
                  AND NOT EXISTS (SELECT 1 FROM raw_hosting_invoice_coverage period WHERE period.subscription_id=sub.id)
                  AND " . self::RECORDED_PAYMENT_MATCH_SQL);
            if ($query === false || !$query->execute(['service'=>$serviceId,'customer'=>$customerId])) { return null; }
            $matches = $query->fetchAll(PDO::FETCH_COLUMN);
            return count($matches) === 1 ? CustomerSupportGrants::id($matches[0]) : null;
        } catch (PDOException) {
            return null;
        }
    }

    /**
     * Look up this invoice only, even when a newer paid period exists.
     * @return array{invoiceId:int,label:string,startsAt:string,endsAt:string}|null
     */
    public static function forInvoice(PDO $pdo, int $customerId, int $invoiceId): ?array
    {
        return self::read($pdo, $customerId, $invoiceId, true);
    }

    /** @return array{invoiceId:int,label:string,startsAt:string,endsAt:string}|null */
    private static function read(PDO $pdo, int $customerId, int $id, bool $byInvoice, ?string $at = null): ?array
    {
        if ($customerId < 1 || $id < 1) {
            return null;
        }
        $scope = $byInvoice ? 'i.id=:id' : 's.id=:id';
        $params = ['id'=>$id,'customer'=>$customerId];
        $limit = '1';
        if ($at !== null) {
            $scope .= ' AND c.starts_at_utc<=:observed_start AND c.ends_at_utc>:observed_end';
            $params += ['observed_start'=>$at,'observed_end'=>$at];
            $limit = '2';
        }
        try {
            $query = $pdo->prepare(
                "SELECT i.id,i.status,i.paid_at,i.total_amount,i.currency,c.period_kind,c.starts_at_utc,c.ends_at_utc,
                    c.amount_cents AS coverage_cents,c.currency AS coverage_currency,
                    " . self::RECORDED_PAYMENT_MATCH_SQL . " AS coverage_paid_match
                 FROM raw_hosting_invoice_coverage c
                 JOIN invoices i ON i.id=c.invoice_id
                 JOIN subscriptions sub ON sub.id=c.subscription_id AND sub.customer_id=i.customer_id
                 JOIN services s ON s.id=sub.service_id AND s.customer_id=sub.customer_id
                 JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
                 WHERE " . $scope . " AND s.customer_id=:customer AND s.service_type='website_hosting'
                   AND i.status='paid' AND i.paid_at IS NOT NULL
                   AND ((o.order_type='initial' AND c.period_kind='first')
                       OR (o.order_type='renewal' AND c.period_kind IN ('bridge','monthly')))
                   AND s.id=(SELECT MIN(oi.service_id) FROM order_items oi WHERE oi.order_id=o.id HAVING COUNT(*)=1)
                   AND (SELECT COUNT(*) FROM service_events m WHERE m.service_id=s.id AND m.event_type='raw_hosting_prepaid')=1
                 ORDER BY c.starts_at_utc DESC,c.id DESC LIMIT " . $limit
            );
            if ($query === false || !$query->execute($params)) {
                return null;
            }
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1) { return null; }
            $invoice = $rows[0];
        } catch (PDOException) {
            // Optional pilot ledger, not a prerequisite for reading the service or invoice.
            return null;
        }
        if (!is_array($invoice)) {
            return null;
        }
        $invoiceId = CustomerSupportGrants::id($invoice['id'] ?? null);
        $period = self::period($invoice);
        return $period === null || $invoiceId === null ? null : ['invoiceId'=>$invoiceId] + $period;
    }

    /** @param array<mixed> $invoice
     * @return array{label:string,startsAt:string,endsAt:string}|null
     */
    private static function period(array $invoice): ?array
    {
        $label = match ($invoice['period_kind'] ?? null) {
            'first' => 'First prepaid period',
            'bridge' => 'Prorated period to the next billing month',
            'monthly' => 'Monthly period',
            default => null,
        };
        if ($label === null || ($invoice['status'] ?? null) !== 'paid' || empty($invoice['paid_at'])
            || !in_array($invoice['coverage_paid_match'] ?? null, [1, '1', true], true)
            || ($invoice['coverage_currency'] ?? null) !== 'USD' || ($invoice['currency'] ?? null) !== 'USD') {
            return null;
        }
        try {
            $amount = UsdAmount::minorUnits($invoice['total_amount'] ?? null, 'USD');
        } catch (RuntimeException) {
            return null;
        }
        if ((string)($invoice['coverage_cents'] ?? '') !== (string)$amount) {
            return null;
        }

        $start = self::utc($invoice['starts_at_utc'] ?? null);
        $end = self::utc($invoice['ends_at_utc'] ?? null);
        if ($start === null || $end === null || $start >= $end) {
            return null;
        }
        return ['label'=>$label, 'startsAt'=>self::formatUtc($start), 'endsAt'=>self::formatUtc($end)];
    }

    private static function utc(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{6})?\z/D', $value) !== 1) {
            return null;
        }
        $pattern = str_contains($value, '.') ? 'Y-m-d H:i:s.u' : 'Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat('!' . $pattern, $value, new DateTimeZone('UTC'));
        return $date !== false && $date->format($pattern) === $value ? $date : null;
    }

    private static function formatUtc(DateTimeImmutable $value): string
    {
        return $value->format($value->format('u') === '000000' ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u') . ' UTC';
    }
}
