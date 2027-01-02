<?php
declare(strict_types=1);

namespace App\Services;

/** The customer can correct the count before placing the order. */
final class InvalidInboxQuantity extends \RuntimeException
{
}
