<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use DateTimeImmutable;

class CertificateRenewalPolicy
{
    /**
     * @param array<mixed> $certificate
     */
    public function shouldQueueRenewal(array $certificate, DateTimeImmutable $now, mixed $windowDays = 'auto'): bool
    {
        if (($certificate['status'] ?? null) !== 'active') {
            return false;
        }
        $expiry = SavedTimestamp::parse($certificate['expires_at'] ?? null);
        if ($expiry === null) {
            return false;
        }
        $override = (is_int($windowDays) || is_string($windowDays))
            ? filter_var($windowDays, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 366]]) : false;
        if ($override !== false) {
            $lead = $override * 86400;
        } else {
            $issued = SavedTimestamp::parse($certificate['issued_at'] ?? null);
            $lifetime = $issued !== null && $issued <= $now ? $expiry->getTimestamp() - $issued->getTimestamp() : 0;
            // Older records can have a valid expiry without a usable issuance date.
            $lead = $lifetime > 0 ? intdiv($lifetime, $lifetime < 10 * 86400 ? 2 : 3) : 10 * 86400;
        }
        return $expiry->getTimestamp() - $now->getTimestamp() <= $lead;
    }

    public function failureStatusForAttempt(bool $renewal, string $currentStatus): string
    {
        if ($renewal && $currentStatus === 'active') {
            return 'active';
        }

        return 'failed';
    }
}
