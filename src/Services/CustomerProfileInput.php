<?php
declare(strict_types=1);

namespace App\Services;

/** Bounded noncredential fields only; never stored in the session or audit. */
final class CustomerProfileInput
{
    /**
     * @param array{full_name: string, company_name: string} $values
     * @param array<string, string> $errors
     */
    private function __construct(public readonly array $values, public readonly array $errors) {}

    /** @param array<mixed> $input */
    public static function fromArray(array $input): self
    {
        $values = ['full_name' => '', 'company_name' => '']; $errors = [];
        foreach (['full_name' => 'Full name', 'company_name' => 'Business name'] as $field => $label) {
            $raw = $input[$field] ?? null;
            $value = is_string($raw) && strlen($raw) <= 1020 && preg_match('//u', $raw) === 1 ? trim($raw) : '';
            if (preg_match('/\A[^\x00-\x1f\x7f]{1,255}\z/usD', $value) !== 1) {
                $errors[$field] = $label . ' must contain 1 to 255 characters without control characters.';
            }
            $values[$field] = $value;
        }
        return new self($values, $errors);
    }
}
