<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** The operator binding exists, but the service has no matching ready primary. */
final class BuilderReleaseDomainUnavailable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The public origin no longer belongs to this website or is not ready.');
    }
}
