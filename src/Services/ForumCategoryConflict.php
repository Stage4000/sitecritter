<?php

declare(strict_types=1);

namespace App\Services;

final class ForumCategoryConflict extends \RuntimeException
{
    private function __construct(private readonly ForumCategoryConflictReason $reason)
    {
        parent::__construct($reason->notice());
    }

    public static function missingRevision(): self
    {
        return new self(ForumCategoryConflictReason::MissingRevision);
    }

    public static function staleOrUnavailable(): self
    {
        return new self(ForumCategoryConflictReason::StaleOrUnavailable);
    }

    public function publicNotice(): string
    {
        return $this->reason->notice();
    }
}
