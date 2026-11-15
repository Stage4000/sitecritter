<?php

declare(strict_types=1);

namespace App\Services;

/** Provider-neutral availability for saved offers. The default adapter has no payment transport. */
final class PaidAccessCheckout
{
    public function isAvailable(): bool
    {
        return false;
    }
}
