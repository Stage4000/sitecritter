<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class BuilderPageValidationException extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(public readonly array $errors, public readonly bool $conflict = false)
    {
        parent::__construct(implode(' ', $errors));
    }
}
