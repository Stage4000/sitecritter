<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** The already verified, invoice-bound Checkout is complete but payment is not confirmed. */
final class StripeCheckoutPending extends RuntimeException
{
    public function __construct(private readonly int $invoiceId)
    {
        parent::__construct('Stripe has not confirmed payment for the previous checkout.');
    }
    /** @psalm-api Exact-invoice result used by the customer Checkout route. */
    public function invoiceId(): int
    {
        return $this->invoiceId;
    }
}
