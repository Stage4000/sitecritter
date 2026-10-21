<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** The only registration exception deliberately safe to show to a customer. */
final class RegistrationConflict extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('An account with that email already exists.');
    }
}
