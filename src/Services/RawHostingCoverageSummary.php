<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** Read only the verified invoice’s frozen period; never estimate dates from payments or subscriptions. */
final class RawHostingCoverageSummary
{
    /**
     * @param array<mixed> $invoice
     * @return list<string>
     */
    public static function lines(array $invoice): array
    {
        $label = match ($invoice['period_kind'] ?? null) {
            'first' => 'First prepaid period',
            'bridge' => 'Prorated period to the next billing month',
            'monthly' => 'Monthly period',
            default => null,
        };
        if ($label === null || ($invoice['status'] ?? null) !== 'paid' || empty($invoice['paid_at'])
            || ($invoice['coverage_currency'] ?? null) !== 'USD' || ($invoice['currency'] ?? null) !== 'USD') {
            return [];
        }
        try {
            $amount = UsdAmount::minorUnits($invoice['total_amount'] ?? null, 'USD');
        } catch (RuntimeException) {
            return [];
        }
        if ((string)($invoice['coverage_cents'] ?? '') !== (string)$amount) {
            return [];
        }

        $start = self::utc($invoice['starts_at_utc'] ?? null);
        $end = self::utc($invoice['ends_at_utc'] ?? null);
        if ($start === null || $end === null || $start >= $end) {
            return [];
        }
        return [
            'Recorded hosting period: ' . $label,
            'Coverage starts: ' . self::formatUtc($start),
            'Coverage ends (exclusive): ' . self::formatUtc($end),
        ];
    }

    private static function utc(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{6})?\z/D', $value) !== 1) {
            return null;
        }
        $pattern = str_contains($value, '.') ? 'Y-m-d H:i:s.u' : 'Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat('!' . $pattern, $value, new DateTimeZone('UTC'));
        return $date !== false && $date->format($pattern) === $value ? $date : null;
    }

    private static function formatUtc(DateTimeImmutable $value): string
    {
        return $value->format($value->format('u') === '000000' ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u') . ' UTC';
    }
}
