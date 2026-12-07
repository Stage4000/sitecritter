<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Classifies saved issuance provenance, not the certificate served on the wire.
 *
 * @psalm-api Consumed by the onboarding and rendered customer HTTPS panels.
 */
final class CertificateEvidence
{
    /** @return 'issued'|'simulated'|'unknown' */
    public static function issuer(mixed $provider): string
    {
        return match ($provider) {
            'acme-dns01-certbot' => 'issued',
            'internal-simulated' => 'simulated',
            default => 'unknown',
        };
    }
}
