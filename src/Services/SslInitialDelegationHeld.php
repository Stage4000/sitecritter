<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class SslInitialDelegationHeld extends RuntimeException
{
    public const DESCRIPTION = 'Initial SSL stopped before contacting the issuer because the saved DNS delegation check failed.';

    public function __construct()
    {
        parent::__construct(self::DESCRIPTION);
    }
}
