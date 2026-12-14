<?php

declare(strict_types=1);

use App\View\SiteConnectionGuidance;

$passedConnection = [
    'hostname' => 'example.com',
    'state' => 'passed',
    'matchesCurrentTarget' => true,
    'completedAt' => '2030-04-10T10:00:00Z',
    'isStale' => false,
    'dns' => ['state' => 'passed', 'reason' => 'public_addresses'],
    'tls' => ['state' => 'passed', 'reason' => 'verified'],
    'content' => ['state' => 'passed', 'reason' => 'matched'],
];

return [
    'owner connection guidance requires both a complete current match and a service-authorized visit' => static function () use ($passedConnection): void {
        test_assert_same('success', SiteConnectionGuidance::forObservation($passedConnection, true)['tone']);
        test_assert_same('notice', SiteConnectionGuidance::forObservation($passedConnection, false)['tone']);
        foreach ([
            ['state' => 'uncertain'],
            ['matchesCurrentTarget' => false],
            ['completedAt' => null],
            ['dns' => null],
            ['tls' => ['state' => 'not_checked']],
            ['content' => ['state' => 'unavailable']],
            ['isStale' => true],
        ] as $change) {
            test_assert_same('notice', SiteConnectionGuidance::forObservation($change + $passedConnection, true)['tone']);
        }

        $expired = ['tlsExpiresAt' => '2030-04-10T10:01:00Z', 'observedCertificateExpired' => true] + $passedConnection;
        $guide = SiteConnectionGuidance::forObservation($expired, false);
        test_assert_same('notice', $guide['tone']);
        test_assert_same('https', $guide['action']);
        test_assert_true(str_contains($guide['message'], 'has since expired'));
    },

    'owner connection recovery follows the first unresolved step in the saved report' => static function () use ($passedConnection): void {
        $blocked = ['state' => 'failed', 'content' => ['state' => 'not_checked', 'reason' => 'tls_not_verified']];
        foreach ([
            ['dns', 'no_addresses', 'dns', 'Add a public address'],
            ['dns', 'unsafe_address', 'dns', 'visitors can reach publicly'],
            ['tls', 'tls_verification_failed', 'https', 'trusted certificate'],
            ['tls', 'peer_mismatch', 'dns', 'public DNS'],
        ] as [$part, $reason, $action, $message]) {
            $result = [$part => ['state' => 'failed', 'reason' => $reason]] + $blocked + $passedConnection;
            $guide = SiteConnectionGuidance::forObservation($result, false);
            test_assert_same('attention', $guide['tone']);
            test_assert_same($action, $guide['action']);
            test_assert_true(str_contains($guide['message'], $message));
        }
        $unavailable = ['dns' => ['state' => 'unavailable', 'reason' => 'dns_timeout']] + $blocked + $passedConnection;
        $guide = SiteConnectionGuidance::forObservation($unavailable, false);
        test_assert_same('notice', $guide['tone']);
        test_assert_same('latest', $guide['action']);
        test_assert_true(str_contains($guide['message'], 'may still be available'));
    },

    'owner file recovery distinguishes status codes and never echoes diagnostics or promotes stale failures' => static function () use ($passedConnection): void {
        $failure = ['state' => 'failed', 'content' => ['state' => 'failed', 'reason' => 'http_status']] + $passedConnection;
        foreach ([
            [301, 'redirected', 'address'], [404, 'missing', 'file'], [410, 'missing', 'file'],
            [401, 'restricted access', 'address'], [403, 'restricted access', 'address'], [503, 'error', 'hosting'],
        ] as [$status, $title, $action]) {
            $result = ['httpStatus' => $status] + $failure;
            $guide = SiteConnectionGuidance::forObservation($result, false);
            test_assert_same('attention', $guide['tone']);
            test_assert_true(str_contains($guide['title'], $title));
            test_assert_same($action, $guide['action']);
            $stale = SiteConnectionGuidance::forObservation(['isStale' => true] + $result, false);
            test_assert_same('notice', $stale['tone']);
            test_assert_same('latest', $stale['action']);
        }
        $diagnostic = ['content' => ['state' => 'failed', 'reason' => 'private-transport-details']] + $failure;
        $guide = SiteConnectionGuidance::forObservation($diagnostic, false);
        test_assert_true(!str_contains(implode('', $guide), 'private-transport-details'));
    },
];
