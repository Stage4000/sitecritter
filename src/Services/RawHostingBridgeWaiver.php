<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;

/** Reconcile a free partial month against its independently verified first paid receipt. */
final class RawHostingBridgeWaiver
{
    /** @return array{startsAt:string,endsAt:string,cents:int}|null */
    public static function verified(
        PDO $pdo,
        int $subscriptionId,
        int $firstInvoiceId,
        DateTimeImmutable $availableAt,
        DateTimeImmutable $paidThrough,
        int $monthlyCents
    ): ?array {
        if ($subscriptionId < 1 || $firstInvoiceId < 1 || $monthlyCents < RawHostingPurchasePolicy::MIN_CARD_CENTS) {
            return null;
        }
        $schedule = RawHostingBillingCalendar::schedule($availableAt, $monthlyCents);
        $cents = $schedule['bridge_cents'];
        if ($schedule['first_end'] != $paidThrough || $paidThrough >= $schedule['bridge_end']
            || !RawHostingBillingCalendar::waivesPeriod('bridge', $cents)) {
            return null;
        }

        $start = $schedule['first_end']->format('Y-m-d H:i:s');
        $end = $schedule['bridge_end']->format('Y-m-d H:i:s');
        $check = $pdo->prepare("SELECT 1 FROM raw_hosting_bridge_waivers w
            WHERE w.subscription_id=? AND w.first_invoice_id=? AND w.currency='USD'
              AND w.starts_at_utc=? AND w.ends_at_utc=? AND w.calculated_cents=? AND w.waived_cents=?
              AND NOT EXISTS (SELECT 1 FROM raw_hosting_invoice_coverage c
                  WHERE c.subscription_id=w.subscription_id AND c.starts_at_utc=w.starts_at_utc)");
        $check->execute([$subscriptionId, $firstInvoiceId, $start, $end, $cents, $cents]);
        return $check->fetchColumn() === false ? null : ['startsAt'=>$start, 'endsAt'=>$end, 'cents'=>$cents];
    }
}
