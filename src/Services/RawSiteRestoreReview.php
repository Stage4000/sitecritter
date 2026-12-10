<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/**
 * Names one reviewed raw restore intent; never reads backup bytes or admits effects.
 * Every input binding must come from independent trusted inventory, not from the archive.
 * @psalm-api Private review CLI and future restore-worker entry point.
 */
final class RawSiteRestoreReview
{
    private const SCOPE = 'native-raw-site-separate-restore-review-v1';

    /** @param array<mixed> $plan */
    public static function fingerprint(array $plan): string
    {
        if (!self::keys($plan, ['backup', 'backup_receipt_sha256', 'destination', 'restore_request_id'])
            || !is_array($plan['backup']) || !is_array($plan['destination'])) {
            self::refuse();
        }
        $backup = $plan['backup'];
        $target = $plan['destination'];
        if (!self::keys($backup, ['customer_id', 'service_id', 'job_id', 'attempt_id'])
            || !self::keys($target, ['customer_id', 'service_id', 'authority_sha256'])) {
            self::refuse();
        }
        $customer = self::id($backup['customer_id']);
        $source = self::id($backup['service_id']);
        $destination = self::id($target['service_id']);
        if (self::id($target['customer_id']) !== $customer || $source === $destination) {
            self::refuse();
        }
        // Canonical field order makes the digest independent of caller key order.
        return hash('sha256', json_encode([
            self::SCOPE,
            self::id($plan['restore_request_id']),
            $customer,
            $source,
            self::id($backup['job_id']),
            self::id($backup['attempt_id']),
            self::digest($plan['backup_receipt_sha256']),
            $destination,
            self::digest($target['authority_sha256']),
        ], JSON_THROW_ON_ERROR));
    }

    /** @param array<mixed> $freshPlan */
    public static function assertUnchanged(array $freshPlan, string $reviewedDigest): void
    {
        if (!hash_equals(self::digest($reviewedDigest), self::fingerprint($freshPlan))) {
            self::refuse();
        }
    }

    /**
     * @param array<mixed> $values
     * @param list<string> $expected
     */
    private static function keys(array $values, array $expected): bool
    {
        $keys = array_keys($values);
        sort($keys, SORT_STRING);
        sort($expected, SORT_STRING);
        return $keys === $expected;
    }

    private static function id(mixed $value): int
    {
        if (!is_int($value) || $value < 1) { self::refuse(); }
        return $value;
    }

    private static function digest(mixed $value): string
    {
        if (!is_string($value) || preg_match('/\A[0-9a-f]{64}\z/D', $value) !== 1
            || $value === str_repeat('0', 64)) {
            self::refuse();
        }
        return $value;
    }

    private static function refuse(): never
    {
        throw new DomainException('The exact raw backup and separate recovery destination must be reviewed again.');
    }
}
