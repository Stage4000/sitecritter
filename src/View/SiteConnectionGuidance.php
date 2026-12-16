<?php

declare(strict_types=1);

namespace App\View;

use App\Services\SiteConnectionSummary;

/**
 * Explain the first unresolved step in a saved check.
 *
 * @psalm-api Called by views/customer/site-connection.php.
 */
final class SiteConnectionGuidance
{
    /**
     * The caller has already selected the latest check for the current file.
     * A positive headline requires the service's own visit decision as well.
     *
     * @param array<string,mixed> $observation
     * @return array{title:string,message:string,action:'latest'|'file'|'address'|'hosting'|'dns'|'https',tone:'notice'|'attention'|'success'}
     */
    public static function forObservation(array $observation, bool $canVisit): array
    {
        $summary = SiteConnectionSummary::details($observation);
        $fallback = [
            'title' => 'Review the saved results',
            'message' => 'Check the individual results below before relying on this connection.',
            'action' => 'latest', 'tone' => 'notice',
        ];
        if ($summary['prior'] || empty($observation['completedAt'])) {
            return $fallback;
        }
        if ($summary['observedCertificateExpired']) {
            return [
                'title' => 'Recheck the HTTPS certificate',
                'message' => 'The certificate seen during this check has since expired. A new check can tell you which certificate the site serves now.',
                'action' => 'https', 'tone' => 'notice',
            ];
        }
        if ($summary['stale']) {
            return [
                'title' => 'A fresh check is needed',
                'message' => 'These saved results are more than 15 minutes old. Run a new check to see what the website returns now.',
                'action' => 'latest', 'tone' => 'notice',
            ];
        }

        foreach (['dns', 'tls', 'content'] as $index => $key) {
            $part = $observation[$key] ?? null;
            if (!is_array($part)) {
                return $fallback;
            }
            $state = $part['state'] ?? null;
            if ($state === 'passed') {
                continue;
            }
            $step = $summary['steps'][$index];
            if ($state === 'unavailable') {
                return [
                    'title' => 'The check could not finish',
                    'message' => 'Your site may still be available. Review the saved results and try another check later.',
                    'action' => 'latest', 'tone' => 'notice',
                ];
            }
            if ($state !== 'failed' || $step['next'] === null) {
                return $fallback;
            }
            if ($key === 'content' && ($part['reason'] ?? null) === 'http_status' && is_int($observation['httpStatus'] ?? null)) {
                return self::httpFailure($observation['httpStatus'], $step['next']);
            }
            $action = match ($step['anchor']) {
                '#domains' => 'dns',
                '#ssl' => 'https',
                default => ($part['reason'] ?? null) === 'challenge_mismatch' ? 'file' : 'address',
            };
            $title = match ($key) {
                'dns' => 'Review the domain’s public address',
                'tls' => 'HTTPS could not be verified',
                default => 'Check the uploaded file',
            };
            return ['title' => $title, 'message' => $step['next'], 'action' => $action, 'tone' => 'attention'];
        }
        if (!$canVisit || ($observation['state'] ?? null) !== 'passed') {
            return $fallback;
        }
        return [
            'title' => 'The file matched over HTTPS',
            'message' => 'The check reached the expected file on one public address. Other pages and addresses still need their own review.',
            'action' => 'latest', 'tone' => 'success',
        ];
    }

    /** @return array{title:string,message:string,action:'file'|'address'|'hosting',tone:'attention'} */
    private static function httpFailure(int $status, string $fallback): array
    {
        [$title, $message, $action] = match (true) {
            $status >= 300 && $status < 400 => [
                'The file address redirected',
                'Serve the file at the exact address below without sending visitors to a different address.',
                'address',
            ],
            in_array($status, [404, 410], true) => [
                'The file was missing',
                'Place the downloaded file next to your home page. Check its full name, including the .txt ending.',
                'file',
            ],
            in_array($status, [401, 403], true) => [
                'The website restricted access',
                'Make only the verification file readable without signing in. Keep private content protected.',
                'address',
            ],
            $status >= 500 => [
                'The website returned an error',
                'Review the hosting setup before trying the file again.',
                'hosting',
            ],
            default => ['Check the uploaded file', $fallback, 'address'],
        };
        return ['title' => $title, 'message' => $message, 'action' => $action, 'tone' => 'attention'];
    }
}
