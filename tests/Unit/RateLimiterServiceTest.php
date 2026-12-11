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

    'recovery admission reserves all scopes and fails closed on lock or storage uncertainty' => static function (): void {
        $storagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'uhp-rate-admit-' . bin2hex(random_bytes(6));
        mkdir($storagePath, 0700);
        try {
            $app = new Application(['paths' => ['storage' => $storagePath]]);
            $limiter = new RateLimiterService($app, static fn (): int => 1000);
            $scopes = ['ip=192.0.2.55', 'email=' . hash('sha256', 'owner@example.invalid')];
            test_assert_same(true, $limiter->admit('auth.recovery', $scopes, 2, 300, 300));
            foreach ($scopes as $scope) {
                test_assert_same(1, $limiter->inspect('auth.recovery', $scope, 2, 300, 300)['remaining']);
            }

            $locks = glob($storagePath . '/rate-limits/*.lock');
            test_assert_true(is_array($locks) && count($locks) === 1);
            $held = fopen($locks[0], 'c+b');
            test_assert_true($held !== false && flock($held, LOCK_EX | LOCK_NB));
            try {
                test_assert_same(false, $limiter->admit('auth.recovery', $scopes, 2, 300, 300));
            } finally {
                flock($held, LOCK_UN);
                fclose($held);
            }
            test_assert_same(true, $limiter->admit('auth.recovery', $scopes, 2, 300, 300));
            test_assert_same(false, $limiter->admit('auth.recovery', $scopes, 2, 300, 300));
            foreach ($scopes as $scope) {
                test_assert_same(0, $limiter->inspect('auth.recovery', $scope, 2, 300, 300)['remaining']);
            }

            file_put_contents($storagePath . '/blocked', 'synthetic');
            $blocked = new RateLimiterService(new Application(['paths' => ['storage' => $storagePath . '/blocked']]));
            test_assert_same(false, $blocked->admit('auth.recovery', $scopes, 2, 300, 300));
        } finally {
            foreach (glob($storagePath . '/rate-limits/*') ?: [] as $file) unlink($file);
            if (is_dir($storagePath . '/rate-limits')) rmdir($storagePath . '/rate-limits');
            if (is_file($storagePath . '/blocked')) unlink($storagePath . '/blocked');
            rmdir($storagePath);
        }
    },
];
