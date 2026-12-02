<?php

declare(strict_types=1);

namespace App\Services;

/** A private quote can be corrected by changing its quantity without reopening the draft. */
final class StoreQuoteQuantityValidation extends \DomainException
{
}
