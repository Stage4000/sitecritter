<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class SslInitialHostingHeld extends RuntimeException
{
    public const BEFORE_ISSUER = 'Initial SSL stopped before contacting the issuer because website delivery is on hold.';
    public const AFTER_ISSUER = 'Website delivery was put on hold during initial SSL issuance. Review the provider outcome before trying again.';

    public function __construct(public readonly bool $providerInvoked)
    {
        parent::__construct($providerInvoked ? self::AFTER_ISSUER : self::BEFORE_ISSUER);
    }
}
