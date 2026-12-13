<?php

declare(strict_types=1);

namespace App\Services;

final class ForumThreadConflict extends \RuntimeException
{
    public function __construct(private readonly ForumThreadConflictReason $reason)
    {
        parent::__construct($reason->value);
    }

    public function publicNotice(): string
    {
        return $this->reason->value;
    }
}
