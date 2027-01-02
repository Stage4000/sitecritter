<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderEnrollmentPolicy;
use App\Services\CustomerSupportGrants;
use App\Services\DashboardInvoiceFilter;
use App\Services\InvoicePaymentEvidence;
use App\Services\SiteHealthChecklist;

/**
 * Presentation of one initial order from the customer's already scoped dashboard records.
 * @psalm-api Used by views/customer/dashboard.php and its invoice partials.
 */
final class DashboardOrderProgress
{
    /** @param array<mixed> $invoice */
    private function __construct(
        public readonly array $invoice,
        public readonly int $number,
        public readonly string $amount,
        public readonly string $stage,
        public readonly string $title,
        public readonly string $description,
        public readonly string $setupLabel,
        public readonly ?string $destination = null,
        public readonly ?string $action = null,
    ) {}

    /**
     * A return URL can locate a record. Only the saved invoice and its exact billed
     * service can establish payment and setup. Leave filtered registers in place.
     *
     * @param array<mixed> $rows
     * @param array<int,array<mixed>|null> $services Indexed by service ID.
     * @param array<mixed> $params
     * @param array<mixed> $return
     * @param array<mixed> $reviews
     */
    public static function select(
        array $rows, array $services, array $params, array $return, array $reviews, bool $checkoutEnabled
    ): ?self {
        $state = null;
        if (!isset($return['payment']) && !isset($return['checkout_invoice'])) {
            $search = $params['invoice_search'] ?? null;
            if (count($params) !== 1 || !is_string($search) || !str_starts_with($search, '#')) {
                return null;
            }
            $target = substr($search, 1);
        } else {
            if ($params !== [] || !is_string($return['checkout_invoice'] ?? null) || !is_string($return['payment'] ?? null)
                || !in_array($return['payment'], ['success', 'cancelled', 'pending'], true)) {
                return null;
            }
            $target = $return['checkout_invoice'];
            $state = $return['payment'];
        }
        $number = CustomerSupportGrants::id($target);
        if ($number === null) {
            return null;
        }

        $invoice = self::one($rows, $number);
        if ($invoice === null || !self::matchesService($invoice, $services)) {
            return null;
        }
        $id = (int) $invoice['billed_service_id'];
        $service = $services[$id];
        $amount = DashboardInvoiceFilter::invoiceAmount($invoice['total_amount'] ?? null, $invoice['currency'] ?? null);
        if (!is_string($service['status'] ?? null) || $amount === null) {
            return null;
        }

        if (in_array($invoice['status'], ['unpaid', 'overdue'], true)) {
            if (($reviews[$number] ?? null) === \App\Services\InvoiceChargeReview::CHECK_CHARGES) {
                return new self($invoice, $number, $amount, 'review', 'Check these charges with support',
                    'We couldn’t confirm the breakdown of this invoice. Keep the invoice number handy.', 'Waiting');
            }
            if (!empty($reviews[$number]) || InvoicePaymentEvidence::needsReview(
                $invoice['status'], $invoice['paid_at'] ?? null, $invoice['saved_payment'] ?? null
            )) {
                return new self($invoice, $number, $amount, 'review', 'Check your payment with support',
                    'Keep your payment confirmation handy. You can copy the invoice reference below.', 'Waiting');
            }
            if ($state === 'pending' || $state === 'success') {
                return new self($invoice, $number, $amount, 'pending', 'Check your payment status',
                    'Your order is saved. Check for an update before trying to pay again.', 'Waiting');
            }
            if (!$checkoutEnabled) {
                return new self($invoice, $number, $amount, 'unavailable', 'Your order is saved',
                    'Online payment is unavailable right now. You can return to this invoice later without placing another order.', 'Waiting');
            }
            return new self($invoice, $number, $amount, 'payment', 'Your order is saved',
                'Review the amount and continue to Stripe to pay. Setup starts after payment is confirmed.', 'Waiting');
        }

        $base = '/services/' . $id;
        $website = $service['service_type'] === 'website_hosting';
        $status = $service['status'];
        if (self::held($service)) {
            return new self($invoice, $number, $amount, 'hold', 'Service access is on hold',
                'Open the service to see its current status before making changes.', 'On hold', $base, 'Review service');
        }
        if (in_array($status, ['failed', 'provisioning_failed', 'activation_failed'], true)) {
            return new self($invoice, $number, $amount, 'failed', 'Setup needs attention',
                'Contact SiteCritter support with your invoice number before placing another order.', 'Needs help', $base, 'Review service');
        }
        if ($status === 'runtime_ready' && $website) {
            return new self($invoice, $number, $amount, 'verification', 'Review your launch checklist',
                'Your hosting is prepared. Check your domain, HTTPS and website delivery before sharing a link.', 'Prepared',
                $base . '#site-health', 'Open launch checklist');
        }
        if ($status === 'active' && in_array($service['billing_status'] ?? null, ['paid', 'current'], true)) {
            if (BuilderEnrollmentPolicy::allows($service)) {
                return new self($invoice, $number, $amount, 'builder', 'Your website is ready to edit',
                    'Open Builder to work on your pages. Publishing is a separate step.', 'Active', $base . '/builder', 'Open Builder');
            }
            return $website
                ? new self($invoice, $number, $amount, 'active', 'Your hosting is active',
                    'Review your website settings and launch checklist before sharing the site.', 'Active', $base, 'Open website setup')
                : new self($invoice, $number, $amount, 'active', 'Your email service is active',
                    'Open your email service to set up mailboxes and manage addresses.', 'Active', $base . '#business-email', 'Manage mailboxes');
        }
        if ($status === 'queued' || $status === 'provisioning') {
            return new self($invoice, $number, $amount, 'preparing',
                $status === 'queued' ? 'Your setup is queued' : 'We’re setting up your service',
                'You can leave this page. Return to the invoice to check progress or open the service for details.',
                $status === 'queued' ? 'Queued' : 'In progress', $base, 'View service');
        }
        return new self($invoice, $number, $amount, 'unknown', 'Check your service status',
            'Setup has not been confirmed. Open the service to review the latest details.', 'Check status', $base, 'Review service');
    }

    /** @param array<mixed> $service */
    public static function held(array $service): bool
    {
        if (($service['service_type'] ?? null) === 'website_hosting') {
            return (new SiteHealthChecklist())->deliveryHeld($service);
        }
        return in_array($service['status'] ?? null, ['suspended', 'suspending', 'reactivating', 'on_hold'], true)
            || !empty($service['parent_hold_service_id']);
    }

    /**
     * @param array<mixed> $services
     * @return array<int,array<mixed>|null>
     */
    public static function serviceIndex(array $services): array
    {
        $byId = [];
        foreach ($services as $service) {
            if (!is_array($service)) {
                continue;
            }
            $id = CustomerSupportGrants::id($service['id'] ?? null);
            if ($id !== null) {
                $byId[$id] = array_key_exists($id, $byId) ? null : $service;
            }
        }
        return $byId;
    }

    /**
     * Use the same binding for the invoice list link and for the focused order.
     * @param array<mixed> $invoice
     * @param array<int,array<mixed>|null> $services Indexed by service ID.
     */
    public static function canTrack(array $invoice, array $services): bool
    {
        return self::matchesService($invoice, $services)
            && DashboardInvoiceFilter::invoiceAmount($invoice['total_amount'] ?? null, $invoice['currency'] ?? null) !== null;
    }

    /**
     * @param array<mixed> $invoice
     * @param array<int,array<mixed>|null> $services
     */
    private static function matchesService(array $invoice, array $services): bool
    {
        $id = CustomerSupportGrants::id($invoice['billed_service_id'] ?? null);
        $service = $id !== null ? ($services[$id] ?? null) : null;
        return is_array($service) && ($invoice['order_type'] ?? null) === 'initial'
            && CustomerSupportGrants::id($invoice['id'] ?? null) !== null
            && in_array($invoice['status'] ?? null, ['unpaid', 'overdue', 'paid', 'waived'], true)
            && is_string($invoice['billed_service_name'] ?? null) && trim($invoice['billed_service_name']) !== ''
            && ($service['name'] ?? null) === $invoice['billed_service_name']
            && is_string($invoice['billed_service_status'] ?? null)
            && ($service['status'] ?? null) === $invoice['billed_service_status']
            && in_array($service['service_type'] ?? null, ['website_hosting', 'email_service'], true);
    }

    /** @psalm-api Display the stored time without assuming a different timezone. */
    public static function dateLabel(string $saved): string
    {
        if (strlen($saved) !== 19 || str_contains($saved, "\0")) {
            return $saved;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $saved, new \DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d H:i:s') === $saved
            ? $date->format('M j, Y · H:i' . ($date->format('s') === '00' ? '' : ':s'))
            : $saved;
    }

    /**
     * @param array<mixed> $records
     * @return array<mixed>|null
     */
    private static function one(array $records, int $id): ?array
    {
        $match = null;
        foreach ($records as $record) {
            if (!is_array($record) || CustomerSupportGrants::id($record['id'] ?? null) !== $id) {
                continue;
            }
            if ($match !== null) {
                return null;
            }
            $match = $record;
        }
        return $match;
    }
}
