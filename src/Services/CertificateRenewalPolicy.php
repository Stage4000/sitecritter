<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use Throwable;

class CertificateRenewalPolicy
{
    /**
     * @param array<mixed> $certificate
     */
    public function shouldQueueRenewal(array $certificate, DateTimeImmutable $now, int $windowDays = 30): bool
    {
        if (($certificate['status'] ?? null) !== 'active') {
            return false;
        }

        $expiresAt = $certificate['expires_at'] ?? null;

        if (!$expiresAt) {
            return false;
        }

        try {
            $expiry = new DateTimeImmutable((string) $expiresAt);
        } catch (Throwable) {
            return false;
        }

        $windowDays = max(1, $windowDays);
        $windowBoundary = $now->modify('+' . $windowDays . ' day');

        return $expiry <= $windowBoundary;
    }

    public function failureStatusForAttempt(bool $renewal, string $currentStatus): string
    {
        if ($renewal && $currentStatus === 'active') {
            return 'active';
        }

        return 'failed';
    }
}
