<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;

/** Deliberately small projection of one recorded observation, not a live check. */
final class SiteConnectionSummary
{
    /**
     * @param array<string,mixed> $observation
     * @return array{hostname:string,recorded:string,prior:bool,stale:bool,addressCoverage:?string,certificateExpiry:?array{dateTime:string,label:string},observedCertificateExpired:bool,steps:list<array{label:string,status:string,next:?string,anchor:string}>}
     */
    public static function details(array $observation): array
    {
        $hostname = is_string($observation['hostname'] ?? null) ? $observation['hostname'] : '';
        $prior = ($observation['matchesCurrentTarget'] ?? false) !== true;
        $certificateExpiry = self::certificateExpiry($observation);
        $certificateExpired = $certificateExpiry !== null && ($observation['observedCertificateExpired'] ?? false) === true;
        $steps = [];
        foreach ([
            'dns' => ['Public DNS', 'Review the primary domain setup and nameservers.', '#domains'],
            'tls' => ['HTTPS connection', 'Review the certificate and hostname in HTTPS details.', '#ssl'],
            'content' => ['Verification file', 'Review the current file instructions and make the file directly available over HTTPS.', '/connection#connection-file-instructions'],
        ] as $kind => [$label, $next, $anchor]) {
            /** @var mixed $part */
            $part = $observation[$kind] ?? null;
            $state = self::stepState($part);
            [$next, $anchor] = self::nextStep($kind, $state, $part, $next, $anchor);
            $steps[] = [
                'label' => $label,
                'status' => match ($state) {
                    'passed' => $kind === 'tls' && $certificateExpired ? 'Passed at check time; observed certificate has expired' : 'Passed',
                    'failed' => 'Needs attention',
                    'not_checked' => 'Not checked',
                    default => 'Unavailable',
                },
                // Saved facts still belong to the old target or file; its repair links do not.
                'next' => $prior ? null : ($kind === 'tls' && $certificateExpired ? 'Review HTTPS details for this website.'
                    : ($state !== 'passed' ? $next : null)),
                'anchor' => $anchor,
            ];
        }
        return [
            'hostname' => preg_match('/\A[a-z0-9.-]{1,253}\z/D', $hostname) === 1 ? $hostname : 'Unavailable',
            'recorded' => self::time($observation['completedAt'] ?? null),
            'prior' => $prior,
            'stale' => ($observation['isStale'] ?? false) === true,
            'addressCoverage' => self::addressCoverage($observation),
            'certificateExpiry' => $certificateExpiry,
            'observedCertificateExpired' => $certificateExpired,
            'steps' => $steps,
        ];
    }

    /**
     * No network addresses are displayed. The probe samples one address only;
     * finding more addresses does not verify their HTTPS or content.
     * @param array<string,mixed> $observation
     * @psalm-api Called from the customer connection workspace.
     */
    public static function addressCoverage(array $observation): ?string
    {
        $count = $observation['addressCount'] ?? null;
        if (self::stepState($observation['dns'] ?? null) !== 'passed'
            || !is_int($count) || $count < 2 || $count > 8) {
            return null;
        }
        return 'Public DNS returned ' . $count . ' addresses. This check selected one address for HTTPS; the others were not checked.';
    }

    /** @param array<string,mixed> $observation */
    public static function text(array $observation): string
    {
        $summary = self::details($observation);
        $lines = [
            'SiteCritter website connection summary',
            'Website: ' . $summary['hostname'],
            'Recorded: ' . $summary['recorded'],
            'Saved observation only; this does not confirm current availability or launch readiness.',
        ];
        if ($summary['prior']) {
            $lines[] = 'This check belongs to an earlier target or verification file. Open the current website connection before changing anything.';
        }
        if ($summary['stale']) {
            $lines[] = $summary['prior'] ? 'This observation is over 15 minutes old.'
                : 'This observation is over 15 minutes old. Check again when ready.';
        }
        if ($summary['addressCoverage'] !== null) {
            $lines[] = $summary['addressCoverage'];
        }
        if ($summary['certificateExpiry'] !== null) {
            $lines[] = 'Certificate expiry at this check: ' . $summary['certificateExpiry']['label'];
            if ($summary['observedCertificateExpired']) {
                $lines[] = 'The observed certificate has since expired. This does not tell you which certificate visitors get now.';
            }
        }
        $lines[] = '';
        foreach ($summary['steps'] as $step) {
            $lines[] = $step['label'] . ': ' . $step['status'];
            if ($step['next'] !== null) {
                $lines[] = 'Next step: ' . $step['next'];
            }
        }
        return implode("\n", $lines) . "\n";
    }

    /** @param array<string,mixed> $observation
     * @return array{dateTime:string,label:string}|null
     */
    private static function certificateExpiry(array $observation): ?array
    {
        if (self::stepState($observation['tls'] ?? null) !== 'passed'
            || !is_string($observation['tlsExpiresAt'] ?? null) || !is_string($observation['completedAt'] ?? null)) {
            return null;
        }
        $expiry = $observation['tlsExpiresAt'];
        $recorded = $observation['completedAt'];
        $date = SavedTimestamp::parse($expiry);
        $checkedAt = SavedTimestamp::parse($recorded);
        if ($date === null || $checkedAt === null || $date <= $checkedAt
            || $date->format('Y-m-d\\TH:i:s\\Z') !== $expiry || $checkedAt->format('Y-m-d\\TH:i:s\\Z') !== $recorded) {
            return null;
        }
        return ['dateTime'=>$expiry, 'label'=>self::time($expiry)];
    }

    /** @return array{string,string} */
    private static function nextStep(string $kind, string $state, mixed $part, string $next, string $anchor): array
    {
        $reason = is_array($part) && is_string($part['reason'] ?? null) ? $part['reason'] : '';
        if (!in_array($reason, SiteConnectionObservation::REASONS[$kind][$state] ?? [], true)) {
            return [$next, $anchor];
        }
        // Copy is selected from saved codes; no address, URL, response body or
        // internal diagnostic text from the transport is printed or linked.
        return match ($reason) {
            'no_addresses' => ['Add a public address record for the website hostname, then run a new check.', '#domains'],
            'unsafe_address' => ['Review records for this hostname. The website needs an address visitors can reach publicly.', '#domains'],
            'too_many_addresses' => ['Review the number of public addresses this hostname returns with your DNS provider.', '#domains'],
            'dns_not_passed' => ['Resolve the public DNS step before running another check.', '#domains'],
            'tls_verification_failed' => ['Check that the site serves a trusted certificate for this exact hostname.', '#ssl'],
            'peer_mismatch' => ['Check that public DNS points to the server intended to serve this site.', '#domains'],
            'tls_not_verified' => ['Resolve the HTTPS connection before checking the verification file again.', '#ssl'],
            'http_status' => ['Make the verification file open directly over HTTPS without a redirect or sign-in.', '/connection#connection-file-instructions'],
            'challenge_mismatch' => ['Download the current verification file again and replace the uploaded copy without changing its contents.', '/connection#connection-file-instructions'],
            'response_limit' => ['Serve only the small verification file at its address, not a full web page.', '/connection#connection-file-instructions'],
            default => [$next, $anchor],
        };
    }

    private static function stepState(mixed $part): string
    {
        if (!is_array($part) || !is_string($part['state'] ?? null)) {
            return '';
        }
        return $part['state'];
    }

    private static function time(mixed $value): string
    {
        return is_string($value) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/D', $value) === 1
            ? str_replace(['T', 'Z'], [' ', ' UTC'], $value) : 'Not available';
    }
}
