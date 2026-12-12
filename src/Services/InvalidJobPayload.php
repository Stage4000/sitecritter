<?php

declare(strict_types=1);

namespace App\Services;

/** @psalm-api Raised by the CLI worker before dispatching an invalid payload. */
final class InvalidJobPayload extends \RuntimeException
{
    public const DESCRIPTION = 'The saved job payload could not be read. No handler was run.';
}
