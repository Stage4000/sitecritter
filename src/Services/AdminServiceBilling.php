<?php

declare(strict_types=1);

namespace App\Services;

final class AdminServiceBilling
{
    /** Exact saved service states. These are separate from invoice and launch status. */
    public const LABELS = [
        'current' => 'Current',
        'paid' => 'Paid',
        'due' => 'Due',
        'unpaid' => 'Unpaid',
        'overdue' => 'Overdue',
        'trialing' => 'Trialing',
        'trial_canceled' => 'Trial canceled',
        'not_required' => 'Not required',
    ];

    /** @psalm-api Display a saved value in the service directory, including legacy values. */
    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? ucfirst(str_replace('_', ' ', $status));
    }
}
