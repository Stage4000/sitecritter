<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Read-only destinations for one authorized service, based on its saved state.
 * @psalm-api Called from the staff directory and service detail views.
 */
final class AdminServiceReview
{
    /**
     * @param array<mixed> $service
     * @return array{section:'setup'|'readiness'|'invoices', label:string, href:string}|null
     */
    public static function shortcut(array $service, bool $billingQueue = false): ?array
    {
        $id = CustomerSupportGrants::id($service['id'] ?? null);
        if ($id === null) {
            return null;
        }

        // An old failed step is not proof that setup is still blocked.
        $status = is_string($service['status'] ?? null) ? $service['status'] : null;
        $needsBilling = $status === 'awaiting_payment'
            || in_array($service['billing_status'] ?? null, ['due', 'unpaid', 'overdue'], true);
        // For overlapping issues, follow the queue that staff deliberately selected.
        if (!$billingQueue || !$needsBilling) {
            if (in_array($status, ['failed', 'activation_failed', 'provisioning_failed', 'queued', 'provisioning', 'reactivating'], true)) {
                return ['section' => 'setup', 'label' => 'Review setup', 'href' => '/admin/services/' . $id . '#provisioning-steps'];
            }
            if ($status === 'runtime_ready') {
                return ['section' => 'readiness', 'label' => 'Review readiness', 'href' => '/admin/services/' . $id . '#service-readiness'];
            }
        }
        if ($needsBilling && ($url = self::invoices($service)) !== null) {
            return ['section' => 'invoices', 'label' => 'Review invoices', 'href' => $url];
        }

        return null;
    }

    /** @param array<mixed> $service */
    public static function invoices(array $service): ?string
    {
        $id = CustomerSupportGrants::id($service['id'] ?? null);
        $customer = CustomerSupportGrants::id($service['customer_id'] ?? null);
        if ($id === null || $customer === null) {
            return null;
        }

        return '/admin/customers/' . $customer . '?invoice_service=' . $id . '#customer-invoices';
    }
}
