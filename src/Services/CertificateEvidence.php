<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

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

    /** A usable saved date range says nothing about the live TLS endpoint. */
    public static function hasUsableDateRange(
        ?DateTimeImmutable $issued, ?DateTimeImmutable $expires, DateTimeImmutable $now,
    ): bool {
        return $issued !== null && $expires !== null && $issued <= $now && $expires > $issued;
    }

    /** A saved receipt for a previous hostname is not evidence for a renamed primary domain. */
    public static function matchesHostname(mixed $saved, mixed $current): bool
    {
        return is_string($current) && $current !== '' && $saved === $current;
    }

    /** Runtime issuance provider. A configured provider does not prove the worker is running. */
    public static function configuredIssuer(mixed $configured): string
    {
        return match (is_string($configured) ? strtolower(trim($configured)) : '') {
            'acme_dns01', 'acme-dns01', 'certbot', 'certbot_dns01', 'certbot-dns01' => 'acme-dns01-certbot',
            default => 'internal-simulated',
        };
    }
    /**
     * Fixed operator guidance for saved failures. Provider stderr can contain
     * internal paths, command details or credentials and must not reach this panel.
     *
     * @return array{reason:string,next:string}|null
     */
    public static function staffFailure(mixed $status, mixed $error): ?array
    {
        if ($status !== 'failed' && (!is_string($error) || trim($error) === '')) {
            return null;
        }
        return match ($error) {
            'SSL ACME email is required for DNS-01 certificate operations.' => [
                'reason'=>'The certificate account is not configured.',
                'next'=>'Check the ACME account settings before retrying.',
            ],
            'SSL DNS credentials file is required for DNS-01 certificate operations.' => [
                'reason'=>'The DNS certificate credentials are not configured.',
                'next'=>'Ask a platform operator to review the private DNS credential configuration.',
            ],
            SslInitialDelegationHeld::DESCRIPTION => [
                'reason'=>'The last DNS check did not confirm delegation before initial issuance.',
                'next'=>'Verify DNS delegation on the website before requesting another certificate.',
            ],
            SslInitialHostingHeld::BEFORE_ISSUER => [
                'reason'=>'Website delivery was held before issuance.',
                'next'=>'Review the website delivery hold before requesting another certificate.',
            ],
            'The certificate name is not a valid DNS hostname.', 'The SSL request domain changed during issuance.' => [
                'reason'=>'The saved domain needs review.',
                'next'=>'Confirm the intended domain and its DNS settings before retrying.',
            ],
            'Certbot certificate validity could not be verified.', 'Certificate validity evidence is missing or invalid.' => [
                'reason'=>'Certificate validity was not confirmed.',
                'next'=>'Inspect issuance privately and verify the certificate currently served before relying on its dates.',
            ],
            'Certificate publication could not start.', 'Certificate publication could not be confirmed.' => [
                'reason'=>'The application could not confirm that it saved the update.',
                'next'=>'Check the saved record and the certificate currently served before retrying.',
            ],
            default => [
                'reason'=>'No safe failure detail is available in the panel.',
                'next'=>'Review private issuance logs using this certificate reference before retrying.',
            ],
        };
    }
}
