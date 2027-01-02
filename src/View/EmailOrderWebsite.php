<?php

declare(strict_types=1);

namespace App\View;

use App\Services\CustomerSupportGrants;

/**
 * Identify the website selected for a business email order.
 * @psalm-api Called by the catalog and the dashboard invoice actions partial.
 */
final readonly class EmailOrderWebsite
{
    private function __construct(public int $number, public ?string $domain) {}

    /** @param array<mixed> $service */
    public static function option(array $service, bool $multiple): string
    {
        $label = (string) $service['name'] . ' / ' . (string) $service['plan_name'];
        $domain = trim((string) ($service['primary_domain'] ?? ''));
        // Native selects truncate the end first. Keep the directory number visible.
        $prefix = $multiple ? '#' . (int) $service['id'] . ' · ' : '';
        return $prefix . ($domain === '' ? '' : $domain . ' · ') . $label;
    }

    /**
     * Reuse the full owner-scoped service index, even on filtered invoices.
     * Never infer a website from a similar name, a query string or a plan.
     * @param array<mixed> $invoice
     * @param array<int,array<mixed>|null> $services
     */
    public static function forInvoice(array $invoice, array $services): ?self
    {
        if (!DashboardOrderProgress::canTrack($invoice, $services)) {
            return null;
        }
        $owner = CustomerSupportGrants::id($invoice['customer_id'] ?? null);
        $email = $services[(int) $invoice['billed_service_id']] ?? null;
        $number = CustomerSupportGrants::id($email['parent_service_id'] ?? null);
        $website = $number === null ? null : ($services[$number] ?? null);
        if ($owner === null || $number === null || ($email['service_type'] ?? null) !== 'email_service'
            || ($website['service_type'] ?? null) !== 'website_hosting' || isset($website['parent_service_id'])
            || CustomerSupportGrants::id($email['customer_id'] ?? null) !== $owner
            || CustomerSupportGrants::id($website['customer_id'] ?? null) !== $owner) {
            return null;
        }
        $domain = trim((string) ($website['primary_domain'] ?? ''));
        return new self($number, $domain === '' ? null : $domain);
    }
}
