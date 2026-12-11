<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** The already verified, invoice-bound Checkout is complete but its payment has not posted to the invoice. */
final class StripeCheckoutPending extends RuntimeException
{
    public function __construct(private readonly int $invoiceId)
    {
        parent::__construct('Payment has not posted to this invoice yet.');
    }
    /** @psalm-api Exact-invoice result used by the customer Checkout route. */
    public function invoiceId(): int
    {
        return $this->invoiceId;
    }
}
