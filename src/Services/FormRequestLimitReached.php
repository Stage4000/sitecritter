<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class FormRequestLimitReached extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many messages are being submitted right now.');
    }
}
