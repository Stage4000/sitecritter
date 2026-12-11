<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Select a forward-moving uint32 serial from protected prior and attempted state. */
final class BindSerialSequence
{
    private const MODULUS = 4294967296;
    private const HALF_WINDOW = 2147483648;

    public static function next(?int $lastDiskSerial, ?int $lastAttemptedSerial, int $clock): int
    {
        $lastDiskSerial = self::inRange($lastDiskSerial);
        $lastAttemptedSerial = self::inRange($lastAttemptedSerial);
        if ($lastDiskSerial === null && $lastAttemptedSerial === null) {
            return (($clock % self::MODULUS) + self::MODULUS) % self::MODULUS;
        }

        if ($lastDiskSerial === null) {
            return ($lastAttemptedSerial + 1) % self::MODULUS;
        }
        if ($lastAttemptedSerial === null || $lastDiskSerial === $lastAttemptedSerial) {
            return ($lastDiskSerial + 1) % self::MODULUS;
        }

        $delta = ($lastDiskSerial - $lastAttemptedSerial + self::MODULUS) % self::MODULUS;
        if ($delta === self::HALF_WINDOW) {
            throw new RuntimeException('The prior and attempted DNS SOA serials require reconciliation.');
        }
        // RFC serial arithmetic cannot advance both observations at the extreme
        // edge of the half-window. Stop instead of publishing an ambiguous value.
        $newest = $delta < self::HALF_WINDOW ? $lastDiskSerial : $lastAttemptedSerial;
        $oldest = $delta < self::HALF_WINDOW ? $lastAttemptedSerial : $lastDiskSerial;
        $candidate = ($newest + 1) % self::MODULUS;
        if (($candidate - $oldest + self::MODULUS) % self::MODULUS >= self::HALF_WINDOW) {
            throw new RuntimeException('The prior and attempted DNS SOA serials require reconciliation.');
        }

        return $candidate;
    }

    private static function inRange(?int $serial): ?int
    {
        if ($serial !== null && ($serial < 0 || $serial >= self::MODULUS)) {
            throw new RuntimeException('A recorded DNS SOA serial is outside the unsigned 32-bit range.');
        }

        return $serial;
    }
}
