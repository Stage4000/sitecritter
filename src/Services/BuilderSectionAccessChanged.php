<?php
declare(strict_types=1);
namespace App\Services;
final class BuilderSectionAccessChanged extends \RuntimeException
{
    private function __construct(private readonly string $customerMessage, ?\Throwable $previous = null)
    {
        parent::__construct($customerMessage, 0, $previous);
    }

    public static function directAccountRequired(): self
    {
        return new self('Use your direct customer account for My sections.');
    }

    public static function libraryAccessChanged(?\Throwable $previous = null): self
    {
        return new self('Your library access changed.', $previous);
    }

    public static function sessionRefreshRequired(): self
    {
        return new self('Your session needs refreshing. Keep your work and reopen My sections.');
    }

    public function customerMessage(): string
    {
        return $this->customerMessage;
    }
}
