<?php
declare(strict_types=1);
namespace App\Services;
final class BuilderSectionValidationException extends \DomainException
{
    public function __construct(private readonly BuilderSectionValidationReason $reason, ?\Throwable $previous = null)
    {
        parent::__construct($this->customerMessage(), 0, $previous);
    }

    public function customerMessage(): string
    {
        return $this->reason->value;
    }
}
