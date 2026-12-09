<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** The already verified, invoice-bound Checkout is complete but payment is not confirmed. */
final class StripeCheckoutPending extends RuntimeException
{
    public function __construct(public readonly int $invoiceId)
    {
        parent::__construct('Stripe has not confirmed payment for the previous checkout.');
    }
}
