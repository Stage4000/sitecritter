<?php

declare(strict_types=1);

use App\Hosting\RuntimeCapabilities;
use App\Services\AdminReleaseReadiness;
use function Tests\Support\adminDashboardActivityFixture;

require_once dirname(__DIR__) . '/Support/AdminDashboardActivityFixture.php';

return [
    'release declarations distinguish hold, missing evidence, and configured but unverified operations' => static function (): void {
        $states = static fn (?RuntimeCapabilities $caps, ?bool $broker, ?bool $stripe): array =>
            array_column(AdminReleaseReadiness::fromDeclarations($caps, $broker, $stripe), 'status');
        test_assert_same(['Unavailable', 'Unavailable', 'Unavailable', 'Unavailable'], $states(null, null, null));
        test_assert_same(['Held', 'Incomplete', 'Incomplete', 'Not configured'], $states(new RuntimeCapabilities(), false, false));
        test_assert_same(['Held', 'Incomplete', 'Incomplete', 'Configured'], $states(new RuntimeCapabilities(false, true, true, true, true, true, true), false, true));
        test_assert_same(['Preparation only', 'Incomplete', 'Incomplete', 'Configured'], $states(new RuntimeCapabilities(true, true, true), true, true));
        test_assert_same(['Declared', 'Declared', 'Declared', 'Configured'], $states(new RuntimeCapabilities(true, true, true, true, true, true, true), false, true));
        test_assert_same(['Held', 'Declared', 'Incomplete', 'Unavailable'], $states(new RuntimeCapabilities(true, false, true, true, true, true, false), false, null));
    },
    'real admin release overview is read-only and does not turn absent runtime configuration into readiness' => static function (): void {
        $fixture = adminDashboardActivityFixture();
        try {
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $before = $fixture->pdo->query('SELECT total_changes()')->fetchColumn();
            [$status, $headers, $body] = $fixture->dispatch('GET', '/admin');
            test_assert_same(200, $status);
            test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
            test_assert_same(1, preg_match('~<section[^>]*id="admin-release-readiness".*?</section>~s', $body, $panel));
            foreach (['Hosting activation', 'Held', 'Service lifecycle', 'Full-site recovery', 'Incomplete', 'Card settlement', 'Not configured',
                'does not authorize release', 'href="/admin/services"', 'href="/admin/jobs"', 'href="/admin/support"'] as $expected) {
                test_assert_true(str_contains($panel[0], $expected), $expected);
            }
            foreach (['<form', 'method="post"', 'SQLSTATE', 'PRIVATE', 'sk_live_', 'whsec_'] as $forbidden) {
                test_assert_true(!str_contains($panel[0], $forbidden), $forbidden);
            }
            test_assert_same($before, $fixture->pdo->query('SELECT total_changes()')->fetchColumn());
            foreach ([3 => 303, 4 => 403, 5 => 302, 6 => 403] as $actor => $expected) {
                $fixture->actor = $actor;
                [$code, , $denied] = $fixture->dispatch('GET', '/admin');
                test_assert_same($expected, $code);
                test_assert_true(!str_contains($denied, 'admin-release-readiness-title'));
            }
        } finally {
            $fixture->close();
        }
    },
];
