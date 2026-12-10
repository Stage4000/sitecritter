<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use SimpleXMLElement;

/**
 * Internal standard-TLD cost estimates, unavailable without a valid recent snapshot.
 * Does not create or update any checkout quote, catalog plan, order or subscription.
 *
 * @phpstan-type Rates array{registration:int,renewal:int,transfer:int}
 * @phpstan-type Snapshot array{version:1,provider:'namesilo',currency:'USD',fetched_at:int,rates:array<string,Rates>}
 */
final class NameSiloPricingCache
{
    public const REFRESH_SECONDS = 7 * 86400;
    public const MAX_AGE_SECONDS = 8 * 86400;
    private const MAX_BYTES = 262144;
    private const FILE = 'namesilo-standard-costs.json';

    /** The directory must be trusted service-owned storage outside the document root. */
    public function __construct(private readonly string $directory) {}

    /** @return array<string,Rates> */
    public static function parse(SimpleXMLElement $reply): array
    {
        $rates = [];
        foreach ($reply->children() as $entry) {
            $tld = $entry->getName();
            if ($tld === 'code' || $tld === 'detail') {
                continue;
            }
            if (!self::validTld($tld) || isset($rates[$tld]) || count($entry->attributes()) !== 0
                || trim((string) $entry) !== '' || count($entry->children()) !== 3) {
                throw new RuntimeException('NameSilo returned an invalid or duplicate standard pricing row.');
            }
            $rates[$tld] = [
                'registration' => self::readCost($entry, 'registration'),
                'renewal' => self::readCost($entry, 'renew'),
                'transfer' => self::readCost($entry, 'transfer'),
            ];
        }
        if ($rates === []) {
            throw new RuntimeException('NameSilo did not return any standard TLD rates.');
        }
        ksort($rates, SORT_STRING);
        return $rates;
    }

    private static function readCost(SimpleXMLElement $entry, string $field): int
    {
        if (count($entry->{$field}) !== 1 || count($entry->{$field}->children()) !== 0
            || count($entry->{$field}->attributes()) !== 0) {
            throw new RuntimeException('NameSilo returned an invalid standard pricing field.');
        }
        return UsdAmount::minorUnits(trim((string) $entry->{$field}));
    }

    public static function markupBasisPoints(?string $percent): int
    {
        if ($percent === null || preg_match('/\A(0|[1-9][0-9]{0,2})(?:\.([0-9]{1,2}))?\z/D', $percent, $parts) !== 1) {
            throw new RuntimeException('Set an explicit domain markup percent between 0 and 100 with at most two decimals.');
        }
        $points = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($points > 10000) {
            throw new RuntimeException('Domain markup percent exceeds 100.');
        }
        return $points;
    }

    /**
     * One refresh per seven days; failures never change the previous snapshot.
     * @return 'refreshed'|'not-due'|'busy'
     */
    public function refreshIfDue(RegistrarService $registrar, int $now): string
    {
        $this->assertClock($now);
        $directory = $this->resolveDirectory();
        $lockPath = $directory . '/' . self::FILE . '.lock';
        if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath))) {
            throw new RuntimeException('Unsafe NameSilo pricing cache lock.');
        }
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('NameSilo pricing cache lock could not be opened.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB, $blocked)) {
                if ($blocked === 1) {
                    return 'busy';
                }
                throw new RuntimeException('NameSilo pricing cache lock failed.');
            }
            $current = $this->read($directory, $now, true);
            if ($current !== null && $now - $current['fetched_at'] < self::REFRESH_SECONDS) {
                return 'not-due';
            }
            $snapshot = [
                'version' => 1, 'provider' => 'namesilo', 'currency' => 'USD',
                'fetched_at' => $now, 'rates' => $registrar->namesiloPricing(),
            ];
            $this->write($directory, $snapshot);
            return 'refreshed';
        } finally {
            fclose($lock);
        }
    }

    /**
     * A single, standard TLD estimate. Caller must classify the exact domain independently.
     * @param 'registration'|'renewal'|'transfer' $operation
     * @return array{scope:'standard-tld-estimate',currency:'USD',cost_minor:int,estimate_minor:int,fetched_at:int}|null
     */
    public function standardTldEstimate(string $tld, string $operation, int $basisPoints, int $now): ?array
    {
        $this->assertClock($now);
        if (!self::validTld($tld) || $basisPoints < 0 || $basisPoints > 10000) {
            throw new RuntimeException('Invalid standard-TLD estimate request.');
        }
        $snapshot = $this->read($this->resolveDirectory(), $now);
        if ($snapshot === null || $now - $snapshot['fetched_at'] >= self::MAX_AGE_SECONDS
            || !isset($snapshot['rates'][$tld][$operation])) {
            return null;
        }
        $cost = $snapshot['rates'][$tld][$operation];
        // Round the markup once, to the nearest US cent, half up; no floats.
        $estimate = $cost + intdiv($cost, 10000) * $basisPoints + intdiv(($cost % 10000) * $basisPoints + 5000, 10000);
        if ($estimate > 99_999_999) {
            return null;
        }
        return [
            'scope' => 'standard-tld-estimate', 'currency' => 'USD', 'cost_minor' => $cost,
            'estimate_minor' => $estimate, 'fetched_at' => $snapshot['fetched_at'],
        ];
    }

    private static function validTld(string $name): bool
    {
        return strlen($name) <= 127
            && preg_match('/\A[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?)*\z/D', $name) === 1;
    }

    private function assertClock(int $now): void
    {
        if ($now <= 0) {
            throw new RuntimeException('NameSilo estimates require a valid clock.');
        }
    }

    private function resolveDirectory(): string
    {
        $directory = realpath($this->directory);
        if ($directory === false || !is_dir($directory)) {
            throw new RuntimeException('NameSilo pricing cache directory is not available.');
        }
        return $directory;
    }

    /** @return Snapshot|null */
    private function read(string $directory, int $now, bool $recoverCorrupt = false): ?array
    {
        $path = $directory . '/' . self::FILE;
        if (is_link($path) || (file_exists($path) && !is_file($path))) {
            throw new RuntimeException('Unsafe NameSilo pricing cache file.');
        }
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if (!is_string($raw)) {
            throw new RuntimeException('NameSilo pricing cache could not be read.');
        }
        /** @var mixed $data */
        $data = strlen($raw) <= self::MAX_BYTES ? json_decode($raw, true, 8) : null;
        // Do not replace metadata that could come from a newer deployment or a
        // clock ahead of this process. Operators must resolve the inconsistency.
        if (is_array($data) && ((is_int($data['version'] ?? null) && $data['version'] > 1)
            || (is_int($data['fetched_at'] ?? null) && $data['fetched_at'] > $now))) {
            throw new RuntimeException('NameSilo pricing cache has an unsupported version or future timestamp.');
        }
        try {
            return self::validateSnapshot($data);
        } catch (RuntimeException $error) {
            if (!$recoverCorrupt) { throw $error; }
            // The caller holds the exclusive refresh lock. Existing bytes stay
            // intact unless a complete provider response is validated and swapped in.
            return null;
        }
    }

    /** @return Snapshot */
    private static function validateSnapshot(mixed $data): array
    {
        if (!is_array($data) || ($data['version'] ?? null) !== 1 || ($data['provider'] ?? null) !== 'namesilo'
            || ($data['currency'] ?? null) !== 'USD' || !is_int($data['fetched_at'] ?? null) || $data['fetched_at'] <= 0
            || !is_array($data['rates'] ?? null) || $data['rates'] === []) {
            throw new RuntimeException('NameSilo pricing cache has an invalid envelope or timestamp.');
        }
        $rates = [];
        foreach ($data['rates'] as $name => $row) {
            if (!is_string($name) || !self::validTld($name) || !is_array($row) || count($row) !== 3) {
                throw new RuntimeException('NameSilo pricing cache has invalid rows.');
            }
            $registration = self::cachedCost($row['registration'] ?? null);
            $renewal = self::cachedCost($row['renewal'] ?? null);
            $transfer = self::cachedCost($row['transfer'] ?? null);
            $rates[$name] = ['registration' => $registration, 'renewal' => $renewal, 'transfer' => $transfer];
        }
        return ['version' => 1, 'provider' => 'namesilo', 'currency' => 'USD', 'fetched_at' => $data['fetched_at'], 'rates' => $rates];
    }

    private static function cachedCost(mixed $value): int
    {
        if (!is_int($value) || $value < 1 || $value > 99_999_999) {
            throw new RuntimeException('NameSilo pricing cache has an invalid cost.');
        }
        return $value;
    }

    /** @param Snapshot $snapshot */
    private function write(string $directory, array $snapshot): void
    {
        $encoded = json_encode($snapshot, JSON_THROW_ON_ERROR);
        if (strlen($encoded) > self::MAX_BYTES) {
            throw new RuntimeException('NameSilo pricing snapshot is too large.');
        }
        $temporary = @tempnam($directory, '.namesilo-pricing-');
        if ($temporary === false) {
            throw new RuntimeException('NameSilo pricing snapshot could not be staged.');
        }
        try {
            if (dirname($temporary) !== $directory || !@chmod($temporary, 0600)
                || @file_put_contents($temporary, $encoded) !== strlen($encoded)
                || !@rename($temporary, $directory . '/' . self::FILE)) {
                throw new RuntimeException('NameSilo pricing snapshot could not be published.');
            }
        } finally {
            if (file_exists($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
