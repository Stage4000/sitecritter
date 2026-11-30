<?php

declare(strict_types=1);

namespace App\Services;

final class RegistrarOperationHeld extends \RuntimeException
{
    public const DESCRIPTION = 'NameSilo operation recorded as held. No request was sent; administrative review is required.';

    public function __construct()
    {
        parent::__construct(self::DESCRIPTION);
    }
}
