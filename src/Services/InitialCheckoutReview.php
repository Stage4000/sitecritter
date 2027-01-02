<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class InitialCheckoutReview extends RuntimeException
{
    public function __construct(public readonly int $invoiceId)
    {
        parent::__construct('Ask support to check the renewal terms on this invoice before paying.');
    }
}
