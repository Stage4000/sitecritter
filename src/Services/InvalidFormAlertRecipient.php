<?php

declare(strict_types=1);

namespace App\Services;

final class InvalidFormAlertRecipient extends \DomainException
{
    private function __construct(private readonly string $customerMessage)
    {
        parent::__construct($customerMessage);
    }

    public static function missing(): self
    {
        return new self('Enter an email address to receive alerts, or turn email alerts off.');
    }

    public static function invalid(): self
    {
        return new self('Enter one valid email address, such as name@example.com.');
    }

    public function customerMessage(): string
    {
        return $this->customerMessage;
    }
}
