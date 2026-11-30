<?php

declare(strict_types=1);

namespace App\Services;

/** The worker was refused before any checked repair effect. */
final class RestoreExecutionDeferred extends \DomainException
{
}
