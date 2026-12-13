<?php

declare(strict_types=1);

namespace App\Services;

final class ForumReportConflict extends \RuntimeException
{
    public function __construct(private readonly ForumReportConflictReason $reason)
    {
        parent::__construct($reason->value);
    }

    public function publicNotice(): string
    {
        return $this->reason->value;
    }
}
