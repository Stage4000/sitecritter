<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Only raised after resolving an open invoice owned by the current customer. */
final class StripeCheckoutChanged extends RuntimeException
{
    public function __construct(public readonly int $invoiceId)
    {
        parent::__construct('Review the updated invoice total before paying.');
    }
}
