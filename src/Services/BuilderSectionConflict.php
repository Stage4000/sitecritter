<?php
declare(strict_types=1);
namespace App\Services;
final class BuilderSectionConflict extends \RuntimeException
{
    public function __construct(private readonly BuilderSectionConflictReason $reason)
    {
        parent::__construct($this->customerMessage());
    }

    public function customerMessage(): string
    {
        return $this->reason->value;
    }
}
