<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** @psalm-api Caught by the standalone worker CLI. */
final class UnsupportedWorkerJob extends RuntimeException
{
    public function __construct(private readonly int $jobId)
    {
        parent::__construct('The job requires a compatible worker.');
    }

    /** @psalm-api Used by the worker CLI without exposing the stored job type or payload. */
    public function jobId(): int
    {
        return $this->jobId;
    }
}
