<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use InvalidArgumentException;

/** Only these structural observations may cross the transport/storage/UI boundary. */
final class SiteConnectionObservation
{
    public const REASONS = [
        'dns' => ['passed' => ['public_addresses'], 'failed' => ['no_addresses', 'unsafe_address', 'too_many_addresses'],
            'unavailable' => ['dns_unavailable', 'dns_timeout', 'dns_error', 'observer_unavailable']],
        'tls' => ['passed' => ['verified'], 'failed' => ['tls_verification_failed', 'peer_mismatch'],
            'unavailable' => ['https_unavailable', 'https_timeout', 'https_failed', 'observer_unavailable'],
            'not_checked' => ['dns_not_passed']],
        'content' => ['passed' => ['matched'], 'failed' => ['http_status', 'challenge_mismatch', 'response_limit'],
            'unavailable' => ['https_unavailable', 'https_timeout', 'https_failed', 'observer_unavailable'],
            'not_checked' => ['dns_not_passed', 'tls_not_verified']],
    ];

    /** @param array<mixed> $value
     * @return array{dns:array{state:string,reason:string},tls:array{state:string,reason:string},content:array{state:string,reason:string},addressCount:int,httpStatus:?int,tlsExpiresAt?:string}
     */
    public static function validate(array $value): array
    {
        $invalid = static function (): never { throw new InvalidArgumentException('The connection observation could not be verified.'); };
        $keys = array_keys($value); sort($keys);
        $hasExpiry = array_key_exists('tlsExpiresAt', $value);
        if ($keys !== ($hasExpiry ? ['addressCount', 'content', 'dns', 'httpStatus', 'tls', 'tlsExpiresAt']
            : ['addressCount', 'content', 'dns', 'httpStatus', 'tls'])) { $invalid(); }
        if (!is_int($value['addressCount']) || $value['addressCount'] < 0 || $value['addressCount'] > 8
            || ($value['httpStatus'] !== null && (!is_int($value['httpStatus']) || $value['httpStatus'] < 100 || $value['httpStatus'] > 599))) { $invalid(); }
        /** @var mixed $savedExpiry */
        $savedExpiry = $value['tlsExpiresAt'] ?? null;
        $value = ['dns' => self::validatePart($value['dns'] ?? null, self::REASONS['dns']),
            'tls' => self::validatePart($value['tls'] ?? null, self::REASONS['tls']),
            'content' => self::validatePart($value['content'] ?? null, self::REASONS['content']),
            'addressCount' => $value['addressCount'], 'httpStatus' => $value['httpStatus']];
        if ($hasExpiry) {
            $expiry = $savedExpiry;
            $stamp = SavedTimestamp::parse($expiry);
            if ($value['tls']['state'] !== 'passed' || !is_string($expiry) || $stamp === null
                || $stamp->format('Y-m-d\TH:i:s\Z') !== $expiry || (int)$stamp->format('Y') < 2000) { $invalid(); }
            $value['tlsExpiresAt'] = $expiry;
        }
        if ($value === self::unavailable()) { return $value; }
        if ($value['dns']['state'] !== 'passed') {
            if ($value['addressCount'] !== 0 || $value['httpStatus'] !== null
                || $value['tls'] !== ['state' => 'not_checked', 'reason' => 'dns_not_passed']
                || $value['content'] !== ['state' => 'not_checked', 'reason' => 'dns_not_passed']) { $invalid(); }
        } else {
            if ($value['addressCount'] < 1 || $value['tls']['state'] === 'not_checked'
                || $value['tls']['reason'] === 'observer_unavailable' || $value['content']['reason'] === 'observer_unavailable') { $invalid(); }
            if ($value['tls']['state'] === 'failed') {
                if ($value['content'] !== ['state' => 'not_checked', 'reason' => 'tls_not_verified'] || $value['httpStatus'] !== null) { $invalid(); }
            } elseif ($value['tls']['state'] === 'unavailable') {
                if ($value['content'] !== $value['tls'] || $value['httpStatus'] !== null) { $invalid(); }
            } elseif (!in_array($value['content']['state'], ['passed', 'failed'], true)
                || ($value['content']['reason'] === 'matched' && $value['httpStatus'] !== 200)
                || ($value['content']['reason'] === 'challenge_mismatch' && $value['httpStatus'] !== 200)
                || ($value['content']['reason'] === 'http_status' && ($value['httpStatus'] === null || $value['httpStatus'] === 200))) { $invalid(); }
        }
        return $value;
    }

    /**
     * @param array<string,list<string>> $allowed
     * @return array{state:string,reason:string}
     */
    private static function validatePart(mixed $item, array $allowed): array
    {
        if (is_array($item) && count($item) === 2) {
            /** @var mixed $state */
            $state = $item['state'] ?? null;
            /** @var mixed $reason */
            $reason = $item['reason'] ?? null;
            if (is_string($state) && is_string($reason) && in_array($reason, $allowed[$state] ?? [], true)) {
                return ['state' => $state, 'reason' => $reason];
            }
        }
        throw new InvalidArgumentException('The connection observation could not be verified.');
    }

    /** @return array{dns:array{state:string,reason:string},tls:array{state:string,reason:string},content:array{state:string,reason:string},addressCount:int,httpStatus:null} */
    public static function unavailable(): array
    {
        $part = ['state' => 'unavailable', 'reason' => 'observer_unavailable'];
        return ['dns' => $part, 'tls' => $part, 'content' => $part, 'addressCount' => 0, 'httpStatus' => null];
    }
}
