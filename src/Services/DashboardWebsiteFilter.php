<?php

declare(strict_types=1);

namespace App\Services;

/** Presentation of saved service states, not a live health probe. */
final class DashboardWebsiteFilter
{
    public const OPTIONS = [
        '' => 'All websites',
        'active' => 'Active',
        'setup' => 'In setup',
        'attention' => 'Needs attention',
    ];

    public static function query(mixed $value): string
    {
        return is_string($value) && isset(self::OPTIONS[$value]) ? $value : '';
    }

    /**
     * Called by the customer dashboard template when rendering saved website services.
     * @psalm-api
     */
    public static function bucket(mixed $status): string
    {
        return match ($status) {
            'active' => 'active',
            'pending', 'awaiting_payment', 'queued', 'provisioning', 'runtime_ready', 'reactivating' => 'setup',
            'failed', 'provisioning_failed', 'activation_failed', 'suspended', 'suspending', 'on_hold' => 'attention',
            default => '',
        };
    }
}
