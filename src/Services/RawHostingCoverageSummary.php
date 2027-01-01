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
    public static function lines(array $invoice, ?PDO $pdo = null): array
    {
        $period = self::period($invoice, $pdo);
        if ($period === null) {
            return [];
        }
        $lines = [
            'Recorded hosting period: ' . $period['label'],
            'Coverage starts: ' . $period['startsAt'],
            'Coverage ends (exclusive): ' . $period['endsAt'],
        ];
        if (isset($period['waiver'])) {
            $waiver = $period['waiver'];
            $lines[] = 'Additional hosting at no charge';
            $lines[] = 'Starts: ' . $waiver['startsAt'];
            $lines[] = 'Ends (exclusive): ' . $waiver['endsAt'];
            $lines[] = 'Calculated prorate: ' . $waiver['amount'] . ' USD';
            $lines[] = 'Waived: ' . $waiver['amount'] . ' USD';
            $lines[] = 'Due for this partial month: $0.00 USD';
        }
        return $lines;
    }

    /**
     * The latest verified paid period for one directly authorized customer website.
     * Never present an unpaid frozen quote or mutable subscription dates as paid coverage.
     * @return array{invoiceId:int,label:string,startsAt:string,endsAt:string,firstMonthCents?:int,waiver?:array{startsAt:string,endsAt:string,amount:string}}|null
     */
    public static function latestForWebsite(PDO $pdo, int $customerId, int $serviceId): ?array
    {
        return self::read($pdo, $customerId, $serviceId, false);
    }

    /** Read a currently covering paid period only if the recorded rows are unambiguous.
     * @return array{invoiceId:int,label:string,startsAt:string,endsAt:string,waiver?:array{startsAt:string,endsAt:string,amount:string}}|null
     */
    public static function currentForWebsite(PDO $pdo, int $customerId, int $serviceId, DateTimeImmutable $now): ?array
    {
        $window = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        $period = self::read($pdo, $customerId, $serviceId, false, $window);
        return $period !== null && self::position($period, $now) === 'current' ? $period : null;
    }

    /** @param array{invoiceId:int,label:string,startsAt:string,endsAt:string,waiver?:array{startsAt:string,endsAt:string,amount:string}} $period */
    public static function position(array $period, DateTimeImmutable $now): ?string
    {
        $start = self::recordedTime($period['startsAt']);
        $end = self::recordedTime($period['endsAt']);
        if ($start === null || $end === null || $start >= $end) { return null; }
        return $now < $start ? 'upcoming' : ($now < $end ? 'current' : 'ended');
    }

    /** Parse only the UTC format printed on these receipts, including fractional seconds. */
    public static function recordedTime(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && str_ends_with($value, ' UTC') ? self::utc(substr($value, 0, -4)) : null;
    }

    /** The exact paid upfront invoice, without asserting a period has begun. */
    public static function pendingInitialInvoiceForWebsite(PDO $pdo, int $customerId, int $serviceId, bool $builder = false): ?int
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
                  AND (SELECT COUNT(*) FROM service_events m WHERE m.service_id=s.id AND m.event_type IN ('raw_hosting_prepaid','builder_hosting_prepaid'))=1
                  AND EXISTS (SELECT 1 FROM service_events flag WHERE flag.service_id=s.id AND HEX(flag.event_type)=HEX(:marker))
                  AND NOT EXISTS (SELECT 1 FROM raw_hosting_invoice_coverage period WHERE period.subscription_id=sub.id)
                  AND " . self::RECORDED_PAYMENT_MATCH_SQL);
            if ($query === false || !$query->execute(['service'=>$serviceId,'customer'=>$customerId,
                'marker'=>$builder ? BuilderWorkspaceOrder::PREPAID : 'raw_hosting_prepaid'])) { return null; }
            $matches = $query->fetchAll(PDO::FETCH_COLUMN);
            return count($matches) === 1 ? CustomerSupportGrants::id($matches[0]) : null;
        } catch (PDOException) {
            return null;
        }
    }

    /**
     * Look up this invoice only, even when a newer paid period exists.
     * @return array{invoiceId:int,label:string,startsAt:string,endsAt:string,waiver?:array{startsAt:string,endsAt:string,amount:string}}|null
     */
    public static function forInvoice(PDO $pdo, int $customerId, int $invoiceId): ?array
    {
        return self::read($pdo, $customerId, $invoiceId, true);
    }

    /**
     * A saved raw-hosting renewal quote, not paid coverage or a payment action.
     * Recheck the linked service, ledger and unpaid state together.
     * @return array{label:string,startsAt:string,endsAt:string}|null
     */
    public static function openRenewalForInvoice(PDO $pdo, int $customerId, int $invoiceId, int $serviceId): ?array
    {
        if (min($customerId, $invoiceId, $serviceId) < 1) { return null; }
        try {
            $query = $pdo->prepare("SELECT c.period_kind,c.starts_at_utc,c.ends_at_utc,c.amount_cents,
                    i.total_amount,sub.current_period_ends_at,sub.next_invoice_at
                FROM raw_hosting_invoice_coverage c
                JOIN invoices i ON i.id=c.invoice_id
                JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
                JOIN subscriptions sub ON sub.id=c.subscription_id AND sub.customer_id=i.customer_id
                JOIN services s ON s.id=sub.service_id AND s.customer_id=i.customer_id
                JOIN order_items oi ON oi.order_id=o.id AND oi.service_id=s.id
                WHERE i.id=? AND i.customer_id=? AND s.id=?
                  AND i.status IN ('unpaid','overdue') AND i.paid_at IS NULL AND i.currency='USD'
                  AND c.period_kind IN ('bridge','monthly') AND c.currency=i.currency
                  AND o.order_type='renewal' AND o.paid_at IS NULL
                  AND (o.status='pending' OR (i.status='overdue' AND o.status='overdue'))
                  AND o.currency=i.currency AND o.total_amount=i.total_amount
                  AND oi.quantity=1 AND oi.unit_amount=i.total_amount AND oi.total_amount=i.total_amount
                  AND s.service_type='website_hosting' AND sub.currency=i.currency
                  AND sub.billing_interval='month' AND sub.interval_count=1 AND sub.activated_at IS NOT NULL
                  AND (sub.last_invoice_id IS NULL OR sub.last_invoice_id<i.id)
                  AND (SELECT COUNT(*) FROM service_events m WHERE m.service_id=s.id AND m.event_type IN ('raw_hosting_prepaid','builder_hosting_prepaid'))=1
                  AND (SELECT COUNT(*) FROM order_items item WHERE item.order_id=o.id)=1
                  AND NOT EXISTS(SELECT 1 FROM payments p WHERE p.invoice_id=i.id)
                  AND NOT EXISTS(SELECT 1 FROM invoices other
                    JOIN orders oo ON oo.id=other.order_id AND oo.customer_id=other.customer_id
                    JOIN order_items item ON item.order_id=oo.id AND item.service_id=s.id
                    WHERE other.customer_id=i.customer_id AND other.id<>i.id AND other.status IN ('unpaid','overdue'))
                LIMIT 2");
            if ($query === false || !$query->execute([$invoiceId, $customerId, $serviceId])) { return null; }
            /** @var list<array<mixed>> $rows */
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1) { return null; }
            $row = $rows[0];
            $amount = UsdAmount::minorUnits($row['total_amount'], 'USD');
            if ($amount < 1 || (string) $row['amount_cents'] !== (string) $amount) { return null; }
            $start = self::utc($row['starts_at_utc']);
            $end = self::utc($row['ends_at_utc']);
            if ($start === null || $end === null || $end <= $start
                || $start != self::utc($row['current_period_ends_at']) || $start != self::utc($row['next_invoice_at'])) {
                return null;
            }
            return ['label'=>$row['period_kind'] === 'bridge' ? 'Prorated renewal' : 'Monthly renewal',
                'startsAt'=>self::formatUtc($start), 'endsAt'=>self::formatUtc($end)];
        } catch (RuntimeException) {
            return null;
        }
    }

    /** @return array{invoiceId:int,label:string,startsAt:string,endsAt:string,firstMonthCents?:int,waiver?:array{startsAt:string,endsAt:string,amount:string}}|null */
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
                "SELECT i.id,i.status,i.paid_at,i.total_amount,i.currency,c.subscription_id,c.period_kind,c.starts_at_utc,c.ends_at_utc,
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
                   AND (SELECT COUNT(*) FROM service_events m WHERE m.service_id=s.id AND m.event_type IN ('raw_hosting_prepaid','builder_hosting_prepaid'))=1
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
        $period = self::period($invoice, $pdo);
        if ($period === null || $invoiceId === null) { return null; }
        // Only the website overview needs the original price. period() has
        // already matched these cents to the order, payment and frozen line.
        if (!$byInvoice && $at === null && $invoice['period_kind'] === 'first') {
            $period['firstMonthCents'] = (int) $invoice['coverage_cents'];
        }
        return ['invoiceId'=>$invoiceId] + $period;
    }

    /** @param array<mixed> $invoice
     * @return array{label:string,startsAt:string,endsAt:string,waiver?:array{startsAt:string,endsAt:string,amount:string}}|null
     */
    private static function period(array $invoice, ?PDO $pdo): ?array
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
        $period = ['label'=>$label, 'startsAt'=>self::formatUtc($start), 'endsAt'=>self::formatUtc($end)];
        if ($pdo !== null && $invoice['period_kind'] === 'first') {
            try {
                $free = RawHostingBridgeWaiver::verified($pdo, (int) $invoice['subscription_id'],
                    (int) $invoice['id'], $start, $end, $amount);
                if ($free !== null) {
                    $period['waiver'] = [
                        'startsAt'=>$free['startsAt'] . ' UTC',
                        'endsAt'=>$free['endsAt'] . ' UTC',
                        'amount'=>sprintf('$0.%02d', $free['cents']),
                    ];
                }
            } catch (PDOException) {
                // An unavailable waiver record cannot invalidate a paid receipt.
            }
        }
        return $period;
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
