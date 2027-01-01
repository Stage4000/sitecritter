<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderWorkspaceOrder;
use App\Services\CustomerSupportGrants;
use App\Services\RawHostingBillingCalendar;
use App\Services\RawHostingCoverageSummary;
use App\Services\RawHostingPurchasePolicy;
use App\Services\UsdAmount;
use App\Support\SavedTimestamp;
use DateTimeImmutable;
use RuntimeException;

/**
 * Read-only illustration of the purchased terms. Cannot establish payment, a waiver or service availability.
 * @psalm-api Used by the customer service detail and subscription record views.
 */
final readonly class FirstHostingMonth
{
    private function __construct(
        public DateTimeImmutable $partialStart,
        public DateTimeImmutable $regularStart,
        public int $monthlyCents,
        public int $partialCents
    ) {}

    /** @param array<mixed> $row Customer's subscription with its invoice and service already scoped. */
    public static function fromSubscription(array $row): ?self
    {
        $invoice = CustomerSupportGrants::id($row['bound_last_invoice_id'] ?? null);
        if (!BuilderWorkspaceOrder::isContract($row)
            || ($row['status'] ?? null) !== 'active' || ($row['service_status'] ?? null) !== 'active'
            || !in_array($row['billing_status'] ?? null, ['paid', 'current'], true)
            || CustomerSupportGrants::id($row['service_id'] ?? null) === null
            || $invoice === null || $invoice !== CustomerSupportGrants::id($row['last_invoice_id'] ?? null)) {
            return null;
        }
        try {
            BuilderWorkspaceOrder::assertPrice($row);
            $cents = UsdAmount::minorUnits($row['current_amount'] ?? null);
        } catch (RuntimeException) {
            return null;
        }
        $start = SavedTimestamp::parse($row['activated_at'] ?? null);
        $end = SavedTimestamp::parse($row['current_period_ends_at'] ?? null);
        if ($start === null || $end === null || $start != SavedTimestamp::parse($row['current_period_starts_at'] ?? null)
            || $end != SavedTimestamp::parse($row['next_invoice_at'] ?? null)) {
            return null;
        }
        return self::calculate($start, $end, $cents);
    }

    /** @param array<mixed> $period Verified first receipt from RawHostingCoverageSummary. */
    public static function fromReceipt(array $period): ?self
    {
        $cents = $period['firstMonthCents'] ?? null;
        if (!is_int($cents) || isset($period['waiver'])) {
            return null;
        }
        $start = RawHostingCoverageSummary::recordedTime($period['startsAt'] ?? null);
        $end = RawHostingCoverageSummary::recordedTime($period['endsAt'] ?? null);
        return $start !== null && $end !== null ? self::calculate($start, $end, $cents) : null;
    }

    private static function calculate(DateTimeImmutable $start, DateTimeImmutable $end, int $monthly): ?self
    {
        if ($monthly < RawHostingPurchasePolicy::MIN_CARD_CENTS) {
            return null;
        }
        $schedule = RawHostingBillingCalendar::schedule($start, $monthly);
        if ($schedule['first_end'] != $end) {
            return null;
        }
        return new self($schedule['first_end'], $schedule['bridge_end'], $monthly, $schedule['bridge_cents']);
    }

    public function hasPartialMonth(): bool
    {
        return $this->partialStart < $this->regularStart;
    }

    public function freePartialMonth(): bool
    {
        return $this->hasPartialMonth() && RawHostingBillingCalendar::waivesPeriod('bridge', $this->partialCents);
    }
}
