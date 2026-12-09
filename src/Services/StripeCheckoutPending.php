<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** The already verified, invoice-bound Checkout is complete but payment is not confirmed. */
final class StripeCheckoutPending extends RuntimeException
{
    /** @psalm-api Consumed by the exact-invoice Checkout route. */
    public readonly int $invoiceId;

    public function __construct(int $invoiceId)
    {
        $this->invoiceId = $invoiceId;
        parent::__construct('Stripe has not confirmed payment for the previous checkout.');
    }
}
