<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderWorkspaceOrder;
use App\Services\CustomerSupportGrants;
use App\Services\RawHostingPurchasePolicy;
use App\Services\RecurringPrice;
use App\Services\UsdAmount;
use RuntimeException;

/**
 * Read-only explanation of the initial order. The payment decision stays with checkout.
 * @psalm-api Used by the direct customer's dashboard.
 */
final readonly class InitialOrderTerms
{
    private function __construct(
        public string $monthly,
        public int $inboxes = 0,
        public ?string $unit = null,
    ) {}

    /**
     * Match once across the full register before any search or pagination. A new
     * subscription has no last_invoice_id until payment, so require one initial
     * invoice and one subscription on that exact billed service.
     *
     * @param array<mixed> $invoices
     * @param array<int,array<mixed>|null> $services
     * @param array<mixed> $subscriptions
     * @return array<int,self>
     */
    public static function forInvoices(array $invoices, array $services, array $subscriptions): array
    {
        $contracts = [];
        foreach ($subscriptions as $row) {
            if (!is_array($row)) {
                continue;
            }
            $service = CustomerSupportGrants::id($row['service_id'] ?? null);
            if ($service !== null) {
                $contracts[$service] = array_key_exists($service, $contracts) ? null : $row;
            }
        }
        $orders = [];
        foreach ($invoices as $row) {
            if (!is_array($row) || ($row['order_type'] ?? null) !== 'initial') {
                continue;
            }
            $service = CustomerSupportGrants::id($row['billed_service_id'] ?? null);
            if ($service !== null && isset($contracts[$service])) {
                $orders[$service] = array_key_exists($service, $orders) ? null : $row;
            }
        }
        $result = [];
        foreach ($orders as $service => $invoice) {
            if (!is_array($invoice) || !DashboardOrderProgress::canTrack($invoice, $services)) {
                continue;
            }
            $number = CustomerSupportGrants::id($invoice['id'] ?? null);
            $billedService = $services[$service] ?? null;
            $contract = $contracts[$service] ?? null;
            if ($number === null || $billedService === null || $contract === null) {
                continue;
            }
            $terms = self::match($invoice, $billedService, $contract);
            if ($terms !== null) {
                $result[$number] = $terms;
            }
        }
        return $result;
    }

    /**
     * @param array<mixed> $invoice
     * @param array<mixed> $service
     * @param array<mixed> $contract
     */
    private static function match(array $invoice, array $service, array $contract): ?self
    {
        $owner = CustomerSupportGrants::id($invoice['customer_id'] ?? null);
        if ($owner === null || $owner !== CustomerSupportGrants::id($contract['customer_id'] ?? null)
            || $owner !== CustomerSupportGrants::id($service['customer_id'] ?? null)
            || !in_array($invoice['status'] ?? null, ['unpaid', 'overdue'], true)
            || ($invoice['currency'] ?? null) !== 'USD' || ($contract['currency'] ?? null) !== 'USD'
            || ($service['status'] ?? null) !== 'awaiting_payment'
            || ($contract['service_status'] ?? null) !== 'awaiting_payment'
            || ($contract['status'] ?? null) !== 'pending_activation'
            || isset($contract['last_invoice_id']) || isset($contract['activated_at'])
            || ($contract['billing_interval'] ?? null) !== 'month'
            || !in_array($contract['interval_count'] ?? null, [1, '1'], true)
            || !isset($contract['current_amount'])) {
            return null;
        }
        try {
            $due = UsdAmount::decimal($invoice['total_amount'] ?? null);
            $monthly = UsdAmount::decimal($invoice['verified_monthly_amount'] ?? $due);
            if (!empty($invoice['subscription_terms_review']) || $monthly !== UsdAmount::decimal($contract['current_amount'])) {
                return null;
            }
            if (BuilderWorkspaceOrder::isContract($contract) && $service['service_type'] === 'website_hosting') {
                BuilderWorkspaceOrder::assertPrice($contract);
                return UsdAmount::minorUnits($due) >= RawHostingPurchasePolicy::MIN_CARD_CENTS ? new self($monthly) : null;
            }
            if (($contract['billing_model'] ?? null) === RecurringPrice::EMAIL && $service['service_type'] === 'email_service') {
                $line = RecurringPrice::forRenewal($contract);
                return new self($monthly, $line['quantity'], $line['unit']);
            }
        } catch (RuntimeException) {
            // A malformed historical snapshot must not hide an invoice or imply today's rate.
        }
        return null;
    }
}
