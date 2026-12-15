<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/** Expected export failures whose public text never includes saved record data. */
final class SavedDnsExportException extends DomainException
{
    private const INVALID_SELECTION = 'invalid-selection';
    private const TOO_MANY_RECORDS = 'too-many-records';
    private const UNAVAILABLE_RECORD = 'unavailable-record';
    private const OVERSIZED = 'oversized';

    private function __construct(private readonly string $reason)
    {
        parent::__construct($this->customerMessage());
    }

    public static function invalidSelection(): self
    {
        return new self(self::INVALID_SELECTION);
    }

    public static function tooManyRecords(): self
    {
        return new self(self::TOO_MANY_RECORDS);
    }

    public static function unavailableRecord(): self
    {
        return new self(self::UNAVAILABLE_RECORD);
    }

    public static function oversized(): self
    {
        return new self(self::OVERSIZED);
    }

    public function customerMessage(): string
    {
        return match ($this->reason) {
            self::INVALID_SELECTION => 'Choose valid filters with at least one saved DNS record.',
            self::TOO_MANY_RECORDS => 'Too many saved records for one download. Narrow the type or host filter, then try again.',
            self::OVERSIZED => 'The download is too large. Narrow the type or host filter, then try again.',
            default => 'A saved record is not available for download.',
        };
    }
}
