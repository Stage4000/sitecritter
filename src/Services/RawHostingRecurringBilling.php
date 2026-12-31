<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/** Immutable hosting quotes for the private pilot and new paid Builder workspaces. */
final class RawHostingRecurringBilling
{
    /**
     * Return at most one payable period inside the sweep's service lock.
     * A waived period advances coverage here and never reaches invoice creation.
     * @param array<mixed> $sub
     * @return array{kind:'bridge'|'monthly',starts_at:string,ends_at:string,amount_cents:int,currency:string}|null
     */
    public static function due(PDO $pdo, array $sub): ?array
    {
        if (!$pdo->inTransaction() || !$sub['next_invoice_at'] || !$sub['activated_at']) return null;
        $clock = $pdo->query('SELECT UTC_TIMESTAMP()');
        $now = self::date($clock === false ? null : $clock->fetchColumn());
        if (self::date($sub['next_invoice_at']) > $now) return null;
        $start = self::date($sub['current_period_ends_at']);
        if ($start != self::date($sub['next_invoice_at'])) throw new RuntimeException('Raw renewal is not at its paid coverage edge.');
        $period = self::quoteAtEdge($pdo, $sub, $start);
        if ($period !== null && RawHostingBillingCalendar::waivesPeriod($period['kind'], $period['amount_cents'])) {
            self::coverFreeBridge($pdo, $sub, $period);
            $next = self::date($period['ends_at']);
            if ($next > $now) {
                return null;
            }

            // The worker may first observe a very short bridge after midnight.
            // Recheck the new edge under the same lock, including the saved waiver.
            $sub['current_period_starts_at'] = $period['starts_at'];
            $period = self::quoteAtEdge($pdo, $sub, $next);
        }
        if ($period !== null && $period['amount_cents'] < RawHostingPurchasePolicy::MIN_CARD_CENTS) {
            throw new RuntimeException('The raw hosting period is below the USD card minimum.');
        }
        return $period;
    }

    /**
     * @param array<mixed> $sub
     * @return array{kind:'bridge'|'monthly',starts_at:string,ends_at:string,amount_cents:int,currency:string}|null
     */
    private static function quoteAtEdge(PDO $pdo, array $sub, DateTimeImmutable $start): ?array
    {
        $date = $start->format('Y-m-d H:i:s');
        $existing = $pdo->prepare('SELECT 1 FROM raw_hosting_invoice_coverage WHERE subscription_id=? AND starts_at_utc=?');
        $existing->execute([$sub['id'], $date]);
        if ($existing->fetchColumn() !== false) return null;
        self::requirePreviousCoverage($pdo, $sub, $start);
        return self::period($pdo, $sub, $start);
    }

    /**
     * Preserve last_invoice_id as the actual receipt, including when the
     * partial month rounds to zero. Roll back all three writes together.
     * @param array<mixed> $sub
     * @param array{kind:'bridge'|'monthly',starts_at:string,ends_at:string,amount_cents:int,currency:string} $period
     */
    private static function coverFreeBridge(PDO $pdo, array $sub, array $period): void
    {
        $start = $period['starts_at'];
        $end = $period['ends_at'];
        $cents = $period['amount_cents'];
        $insert = $pdo->prepare("INSERT INTO raw_hosting_bridge_waivers
            (subscription_id,first_invoice_id,starts_at_utc,ends_at_utc,calculated_cents,waived_cents,currency,created_at_utc)
            VALUES (?,?,?,?,?,?,'USD',UTC_TIMESTAMP(6))");
        $insert->execute([$sub['id'], $sub['last_invoice_id'], $start, $end, $cents, $cents]);
        $advance = $pdo->prepare("UPDATE subscriptions
            SET current_period_starts_at=?,current_period_ends_at=?,next_invoice_at=?,updated_at=NOW()
            WHERE id=? AND service_id=? AND customer_id=? AND status='active' AND last_invoice_id=?
              AND current_period_starts_at=activated_at AND current_period_ends_at=? AND next_invoice_at=?");
        $advance->execute([$start, $end, $end, $sub['id'], $sub['service_id'], $sub['customer_id'],
            $sub['last_invoice_id'], $start, $start]);
        if ($advance->rowCount() !== 1) {
            throw new RuntimeException('The first hosting period changed before the waiver could be recorded.');
        }
        $event = $pdo->prepare("INSERT INTO service_events (service_id,event_type,message,created_at)
            VALUES (?,'renewal_bridge_waived',?,NOW())");
        $event->execute([$sub['service_id'], sprintf(
            'Partial hosting period from %s UTC until %s UTC covered at no charge.',
            $start, $end
        )]);
    }

    /**
     * @param array<mixed> $sub
     * @param array{kind:'bridge'|'monthly',starts_at:string,ends_at:string,amount_cents:int,currency:string} $period
     */
    public static function freeze(PDO $pdo, array $sub, int $invoice, array $period): void
    {
        if (!$pdo->inTransaction()) throw new RuntimeException('Raw quote requires a locked billing transaction.');
        $query = $pdo->prepare('INSERT INTO raw_hosting_invoice_coverage
            (subscription_id,invoice_id,starts_at_utc,ends_at_utc,period_kind,amount_cents,currency,created_at_utc)
            VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP(6))');
        $query->execute([$sub['id'], $invoice, $period['starts_at'], $period['ends_at'], $period['kind'], $period['amount_cents'], $period['currency']]);
    }

    /** @param array<mixed> $sub
     * @return array{starts_at:DateTimeImmutable,ends_at:DateTimeImmutable}
     */
    public static function settling(PDO $pdo, array $sub, int $invoice, int $customer): array
    {
        if (!$pdo->inTransaction()) throw new RuntimeException('Raw settlement requires a locked billing transaction.');
        $start = self::date($sub['current_period_ends_at']);
        self::requirePreviousCoverage($pdo, $sub, $start);
        $expected = self::period($pdo, $sub, $start);
        $q = $pdo->prepare("SELECT c.starts_at_utc,c.ends_at_utc,c.period_kind,c.amount_cents,c.currency,i.total_amount,i.currency AS invoice_currency
            FROM raw_hosting_invoice_coverage c JOIN invoices i ON i.id=c.invoice_id
            WHERE c.subscription_id=? AND c.invoice_id=? AND i.customer_id=? AND i.status='paid' AND i.paid_at IS NOT NULL");
        $q->execute([$sub['id'], $invoice, $customer]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || $start != self::date($sub['next_invoice_at'])
            || self::date($row['starts_at_utc']) != $start
            || self::date($row['ends_at_utc'])->format('Y-m-d H:i:s') !== $expected['ends_at']
            || $row['period_kind'] !== $expected['kind'] || (int) $row['amount_cents'] !== $expected['amount_cents']
            || $row['currency'] !== $expected['currency'] || $row['invoice_currency'] !== $expected['currency']
            || UsdAmount::minorUnits($row['total_amount'], $row['invoice_currency']) !== $expected['amount_cents']) {
            throw new RuntimeException('Raw renewal invoice does not match its frozen coverage.');
        }
        return ['starts_at'=>$start, 'ends_at'=>self::date($row['ends_at_utc'])];
    }

    /** @param array<mixed> $sub */
    private static function requirePreviousCoverage(PDO $pdo, array $sub, DateTimeImmutable $end): void
    {
        $builder = BuilderWorkspaceOrder::isContract($sub);
        if ($builder) BuilderWorkspaceOrder::assertPrice($sub);
        $prior = $pdo->prepare("SELECT c.starts_at_utc,c.ends_at_utc,c.period_kind,c.amount_cents,c.currency,i.total_amount
            FROM raw_hosting_invoice_coverage c
            JOIN invoices i ON i.id=c.invoice_id
            JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
            JOIN order_items oi ON oi.order_id=o.id AND oi.service_id=?
            JOIN payments p ON p.invoice_id=i.id
            WHERE c.subscription_id=? AND c.invoice_id=?
              AND i.customer_id=? AND i.status='paid' AND i.paid_at IS NOT NULL
              AND o.status='paid' AND o.paid_at IS NOT NULL
              AND ((c.period_kind='first' AND o.order_type='initial')
                OR (c.period_kind IN ('bridge','monthly') AND o.order_type='renewal'))
              AND o.currency=i.currency AND i.currency=c.currency
              AND o.total_amount=i.total_amount AND oi.quantity=1
              AND oi.unit_amount=i.total_amount AND oi.total_amount=i.total_amount
              AND p.gateway='stripe' AND p.paid_at IS NOT NULL AND p.amount=i.total_amount
              AND (SELECT COUNT(*) FROM service_events ev WHERE ev.service_id=oi.service_id AND ev.event_type=?)=1
              AND (SELECT COUNT(*) FROM service_events ev WHERE ev.service_id=oi.service_id
                AND ev.event_type IN ('raw_hosting_prepaid','builder_hosting_prepaid'))=1
              AND (SELECT COUNT(*) FROM order_items item_count WHERE item_count.order_id=o.id)=1
              AND (SELECT COUNT(*) FROM payments receipts WHERE receipts.invoice_id=i.id)=1");
        $prior->execute([$sub['service_id'], $sub['id'], $sub['last_invoice_id'], $sub['customer_id'],
            $builder ? BuilderWorkspaceOrder::PREPAID : 'raw_hosting_prepaid']);
        $row = $prior->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || $row['currency'] !== 'USD' || $sub['currency'] !== 'USD'
            || (int) $row['amount_cents'] !== UsdAmount::minorUnits($row['total_amount'], $row['currency'])) {
            throw new RuntimeException('Raw renewal requires the previous exact paid coverage.');
        }

        // Matching invoices alone cannot establish the prior period's calendar
        // or prorated price. Recompute it from the original prepaid contract.
        $start = self::date($row['starts_at_utc']);
        $paidEnd = self::date($row['ends_at_utc']);
        $currentStart = self::date($sub['current_period_starts_at']);
        $samePeriod = $start == $currentStart && $paidEnd == $end;
        try {
            if ($row['period_kind'] === 'first') {
                $monthly = UsdAmount::minorUnits($sub['current_amount'], $sub['currency']);
                $matches = $start == self::date($sub['activated_at'])
                    && RawHostingBillingCalendar::schedule($start, $monthly)['first_end'] == $paidEnd
                    && (int) $row['amount_cents'] === $monthly;
                if ($matches && !$samePeriod) {
                    // The first invoice remains the last payment during free
                    // coverage. Recheck its exact continuation on issue AND settlement.
                    $waiver = RawHostingBridgeWaiver::verified($pdo, (int) $sub['id'],
                        (int) $sub['last_invoice_id'], $start, $paidEnd, $monthly);
                    $matches = $waiver !== null && $waiver['startsAt'] === $currentStart->format('Y-m-d H:i:s')
                        && $waiver['endsAt'] === $end->format('Y-m-d H:i:s');
                }
            } else {
                $previous = self::period($pdo, $sub, $start);
                $matches = $samePeriod && $previous['kind'] === $row['period_kind']
                    && $previous['ends_at'] === $end->format('Y-m-d H:i:s')
                    && $previous['amount_cents'] === (int) $row['amount_cents'];
            }
        } catch (\InvalidArgumentException|RuntimeException $error) {
            throw new RuntimeException('Raw renewal requires the previous exact paid coverage.', 0, $error);
        }
        if (!$matches) {
            throw new RuntimeException('Raw renewal requires the previous exact paid coverage.');
        }
    }

    /** @param array<mixed> $sub
     * @return array{kind:'bridge'|'monthly',starts_at:string,ends_at:string,amount_cents:int,currency:string}
     */
    private static function period(PDO $pdo, array $sub, DateTimeImmutable $start): array
    {
        $first = $pdo->prepare("SELECT starts_at_utc,amount_cents,currency FROM raw_hosting_invoice_coverage
            WHERE subscription_id=? AND period_kind='first'");
        $first->execute([$sub['id']]);
        $rows = $first->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || $rows[0]['currency'] !== 'USD' || $sub['currency'] !== 'USD'
            || $sub['billing_interval'] !== 'month' || (int) $sub['interval_count'] !== 1
            || self::date($rows[0]['starts_at_utc']) != self::date($sub['activated_at'])) {
            throw new RuntimeException('Raw renewal has no exact initial monthly contract.');
        }
        $amount = (int) $rows[0]['amount_cents'];
        if ($amount < RawHostingPurchasePolicy::MIN_CARD_CENTS
            || $amount !== UsdAmount::minorUnits($sub['current_amount'], $sub['currency'])) {
            throw new RuntimeException('Raw renewal cannot silently change the original price.');
        }
        $period = RawHostingBillingCalendar::nextPeriod(self::date($rows[0]['starts_at_utc']), $start, $amount);
        return ['kind'=>$period['kind'], 'starts_at'=>$period['starts_at']->format('Y-m-d H:i:s'),
            'ends_at'=>$period['ends_at']->format('Y-m-d H:i:s'), 'amount_cents'=>$period['amount_cents'], 'currency'=>'USD'];
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        // All subscription values are DATETIME(0). The ledger is DATETIME(6)
        // but its raw coverage intentionally uses the same seconds precision.
        if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.000000)?\z/D', $value)) {
            throw new RuntimeException('Invalid raw coverage time.');
        }
        $second = substr($value, 0, 19);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $second, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d H:i:s') !== $second) throw new RuntimeException('Invalid raw coverage time.');
        return $date;
    }
}
