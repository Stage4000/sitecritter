<?php

declare(strict_types=1);

use App\Application;
use App\Services\RateLimiterService;

return [
    'rate limiter blocks after max failures and reports retry window' => static function (): void {
        $storagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'uhp-rate-limit-' . bin2hex(random_bytes(6));
        mkdir($storagePath, 0777, true);

        $cleanup = null;
        $cleanup = static function (string $path) use (&$cleanup): void {
            if (!is_dir($path)) {
                return;
            }

            $entries = scandir($path);
            if (!is_array($entries)) {
                return;
            }

            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $entryPath = $path . DIRECTORY_SEPARATOR . $entry;

                if (is_dir($entryPath)) {
                    $cleanup($entryPath);
                    continue;
                }

                @unlink($entryPath);
            }

            @rmdir($path);
        };

        try {
            $now = 1_000;
            $app = new Application([
                'paths' => [
                    'storage' => $storagePath,
                ],
            ]);
            $limiter = new RateLimiterService(
                $app,
                static function () use (&$now): int {
                    return $now;
                }
            );

            $scope = 'owner@example.com|203.0.113.1';
            $state = $limiter->inspect('auth.login', $scope, 3, 300, 600);
            test_assert_same(false, $state['limited']);
            test_assert_same(3, $state['remaining']);

            $limiter->recordFailure('auth.login', $scope, 3, 300, 600);
            $limiter->recordFailure('auth.login', $scope, 3, 300, 600);

            $state = $limiter->inspect('auth.login', $scope, 3, 300, 600);
            test_assert_same(false, $state['limited']);
            test_assert_same(1, $state['remaining']);

            $limiter->recordFailure('auth.login', $scope, 3, 300, 600);
            $state = $limiter->inspect('auth.login', $scope, 3, 300, 600);

            test_assert_same(true, $state['limited']);
            test_assert_same(0, $state['remaining']);
            test_assert_same(600, $state['retry_after_seconds']);
        } finally {
            $cleanup($storagePath);
        }
    },

    'rate limiter resets attempts after the decay window passes' => static function (): void {
        $storagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'uhp-rate-limit-' . bin2hex(random_bytes(6));
        mkdir($storagePath, 0777, true);

        $cleanup = null;
        $cleanup = static function (string $path) use (&$cleanup): void {
            if (!is_dir($path)) {
                return;
            }

            $entries = scandir($path);
            if (!is_array($entries)) {
                return;
            }

            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $entryPath = $path . DIRECTORY_SEPARATOR . $entry;

                if (is_dir($entryPath)) {
                    $cleanup($entryPath);
                    continue;
                }

                @unlink($entryPath);
            }

            @rmdir($path);
        };

        try {
            $now = 10_000;
            $app = new Application([
                'paths' => [
                    'storage' => $storagePath,
                ],
            ]);
            $limiter = new RateLimiterService(
                $app,
                static function () use (&$now): int {
                    return $now;
                }
            );

            $scope = 'owner@example.com|203.0.113.5';
            $limiter->recordFailure('auth.login', $scope, 4, 120, 300);
            $limiter->recordFailure('auth.login', $scope, 4, 120, 300);

            $state = $limiter->inspect('auth.login', $scope, 4, 120, 300);
            test_assert_same(2, $state['remaining']);

            $now += 121;
            $state = $limiter->inspect('auth.login', $scope, 4, 120, 300);
            test_assert_same(false, $state['limited']);
            test_assert_same(4, $state['remaining']);
            test_assert_same(0, $state['retry_after_seconds']);
        } finally {
            $cleanup($storagePath);
        }
    },

    'rate limiter clear removes active lockout state' => static function (): void {
        $storagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'uhp-rate-limit-' . bin2hex(random_bytes(6));
        mkdir($storagePath, 0777, true);

        $cleanup = null;
        $cleanup = static function (string $path) use (&$cleanup): void {
            if (!is_dir($path)) {
                return;
            }

            $entries = scandir($path);
            if (!is_array($entries)) {
                return;
            }

            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $entryPath = $path . DIRECTORY_SEPARATOR . $entry;

                if (is_dir($entryPath)) {
                    $cleanup($entryPath);
                    continue;
                }

                @unlink($entryPath);
            }

            @rmdir($path);
        };

        try {
            $now = 5_000;
            $app = new Application([
                'paths' => [
                    'storage' => $storagePath,
                ],
            ]);
            $limiter = new RateLimiterService(
                $app,
                static function () use (&$now): int {
                    return $now;
                }
            );

            $scope = 'owner@example.com|203.0.113.8';
            $limiter->recordFailure('auth.login', $scope, 2, 300, 900);
            $limiter->recordFailure('auth.login', $scope, 2, 300, 900);

            $blockedState = $limiter->inspect('auth.login', $scope, 2, 300, 900);
            test_assert_same(true, $blockedState['limited']);

            $limiter->clear('auth.login', $scope);
            $state = $limiter->inspect('auth.login', $scope, 2, 300, 900);
            test_assert_same(false, $state['limited']);
            test_assert_same(2, $state['remaining']);
        } finally {
            $cleanup($storagePath);
        }
    },
];
