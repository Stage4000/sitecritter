<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use Closure;

class RateLimiterService
{
    /** @var Closure(): int */
    private Closure $nowResolver;

    public function __construct(private readonly Application $app, ?callable $nowResolver = null)
    {
        $this->nowResolver = $nowResolver !== null
            ? Closure::fromCallable($nowResolver)
            : static fn (): int => time();
    }

    /**
     * @return array{limited: bool, remaining: int, retry_after_seconds: int}
     */
    public function inspect(
        string $action,
        string $scope,
        int $maxAttempts,
        int $windowSeconds,
        int $lockoutSeconds
    ): array {
        $maxAttempts = $this->normalizePositive($maxAttempts, 1);
        $windowSeconds = $this->normalizePositive($windowSeconds, 60);
        $lockoutSeconds = $this->normalizePositive($lockoutSeconds, 60);

        $now = $this->now();
        $state = $this->readState($action, $scope, $windowSeconds, $now);

        if ($state === null) {
            return [
                'limited' => false,
                'remaining' => $maxAttempts,
                'retry_after_seconds' => 0,
            ];
        }

        if ($state['blocked_until'] > $now || $state['attempts'] >= $maxAttempts) {
            $retryAfter = $state['blocked_until'] > $now
                ? $state['blocked_until'] - $now
                : max(1, ($state['window_started_at'] + $windowSeconds) - $now);

            return [
                'limited' => true,
                'remaining' => 0,
                'retry_after_seconds' => $retryAfter,
            ];
        }

        return [
            'limited' => false,
            'remaining' => max(0, $maxAttempts - $state['attempts']),
            'retry_after_seconds' => 0,
        ];
    }

    /**
     * Reserve one attempt across every scope before a recovery email can be sent.
     * A single action lock serializes the read/write pair across PHP workers.
     * Storage or lock uncertainty denies admission rather than permitting a burst.
     *
     * @param list<string> $scopes
     */
    public function admit(string $action, array $scopes, int $maxAttempts, int $windowSeconds, int $lockoutSeconds): bool
    {
        $scopes = array_values(array_unique($scopes));
        if ($scopes === [] || count($scopes) > 8) return false;

        $lockPath = $this->pathFor($action, '__admission_lock__') . '.lock';
        $directory = dirname($lockPath);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) return false;
        if (is_link($lockPath)) return false;

        $handle = @fopen($lockPath, 'c+b');
        if ($handle === false) return false;
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) return false;
            clearstatcache(true, $lockPath);
            $opened = fstat($handle);
            $named = @lstat($lockPath);
            if ($opened === false || $named === false
                || $opened['dev'] !== $named['dev'] || $opened['ino'] !== $named['ino']
                || ($opened['mode'] & 0170000) !== 0100000 || $opened['nlink'] !== 1) return false;

            $before = [];
            foreach ($scopes as $scope) {
                $state = $this->inspect($action, $scope, $maxAttempts, $windowSeconds, $lockoutSeconds);
                if ($state['limited']) return false;
                $before[$scope] = $state['remaining'];
            }
            foreach ($scopes as $scope) {
                $this->recordFailure($action, $scope, $maxAttempts, $windowSeconds, $lockoutSeconds);
                $after = $this->inspect($action, $scope, $maxAttempts, $windowSeconds, $lockoutSeconds);
                if ($after['remaining'] >= $before[$scope]) return false;
            }
            return true;
        } finally {
            fclose($handle);
        }
    }

    public function recordFailure(
        string $action,
        string $scope,
        int $maxAttempts,
        int $windowSeconds,
        int $lockoutSeconds
    ): void {
        $maxAttempts = $this->normalizePositive($maxAttempts, 1);
        $windowSeconds = $this->normalizePositive($windowSeconds, 60);
        $lockoutSeconds = $this->normalizePositive($lockoutSeconds, 60);
        $now = $this->now();

        $state = $this->readState($action, $scope, $windowSeconds, $now);

        if ($state === null) {
            $state = [
                'attempts' => 0,
                'window_started_at' => $now,
                'blocked_until' => 0,
            ];
        }

        if ($state['blocked_until'] > $now) {
            return;
        }

        if ($state['attempts'] === 0) {
            $state['window_started_at'] = $now;
        }

        $state['attempts']++;

        if ($state['attempts'] >= $maxAttempts) {
            $state['blocked_until'] = $now + $lockoutSeconds;
        }

        $this->writeState($action, $scope, $state);
    }

    public function clear(string $action, string $scope): void
    {
        $path = $this->pathFor($action, $scope);

        if (!is_file($path)) {
            return;
        }

        @unlink($path);
    }

    private function now(): int
    {
        $resolver = $this->nowResolver;

        return max(0, (int) $resolver());
    }

    /**
     * @return array{attempts: int, window_started_at: int, blocked_until: int}|null
     */
    private function readState(string $action, string $scope, int $windowSeconds, int $now): ?array
    {
        $path = $this->pathFor($action, $scope);

        if (!is_file($path)) {
            return null;
        }

        $record = $this->readRecordFromPath($path);
        if ($record === null) {
            return null;
        }

        $state = $this->normalizeRecord($record, $windowSeconds, $now);

        if ($state['attempts'] === 0 && $state['blocked_until'] === 0) {
            @unlink($path);

            return null;
        }

        if ($state['dirty']) {
            $this->writeState($action, $scope, $state);
        }

        return [
            'attempts' => $state['attempts'],
            'window_started_at' => $state['window_started_at'],
            'blocked_until' => $state['blocked_until'],
        ];
    }

    /**
     * @param array<mixed> $record
     * @return array{attempts: int, window_started_at: int, blocked_until: int, dirty: bool}
     */
    private function normalizeRecord(array $record, int $windowSeconds, int $now): array
    {
        $attempts = max(0, (int) ($record['attempts'] ?? 0));
        $windowStartedAt = max(0, (int) ($record['window_started_at'] ?? $now));
        $blockedUntil = max(0, (int) ($record['blocked_until'] ?? 0));
        $dirty = false;

        if ($windowStartedAt === 0) {
            $windowStartedAt = $now;
            $dirty = true;
        }

        if ($windowStartedAt + $windowSeconds <= $now) {
            $attempts = 0;
            $windowStartedAt = $now;
            $blockedUntil = 0;
            $dirty = true;
        }

        if ($blockedUntil <= $now && $blockedUntil > 0) {
            $blockedUntil = 0;
            $dirty = true;
        }

        return [
            'attempts' => $attempts,
            'window_started_at' => $windowStartedAt,
            'blocked_until' => $blockedUntil,
            'dirty' => $dirty,
        ];
    }

    /**
     * @param array{attempts: int, window_started_at: int, blocked_until: int}|array{attempts: int, window_started_at: int, blocked_until: int, dirty: bool} $state
     */
    private function writeState(string $action, string $scope, array $state): void
    {
        $path = $this->pathFor($action, $scope);
        $directory = dirname($path);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return;
        }

        $payload = [
            'attempts' => max(0, (int) $state['attempts']),
            'window_started_at' => max(0, (int) $state['window_started_at']),
            'blocked_until' => max(0, (int) $state['blocked_until']),
            'updated_at' => $this->now(),
        ];

        $encoded = json_encode($payload);
        if (!is_string($encoded)) {
            return;
        }

        @file_put_contents($path, $encoded, LOCK_EX);
    }

    /**
     * @return array<mixed>|null
     */
    private function readRecordFromPath(string $path): ?array
    {
        $raw = @file_get_contents($path);

        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function pathFor(string $action, string $scope): string
    {
        $normalizedAction = strtolower(trim($action));
        $safeAction = preg_replace('/[^a-z0-9._-]+/', '_', $normalizedAction);

        if (!is_string($safeAction) || $safeAction === '') {
            $safeAction = 'rate-limit';
        }

        $scopeHash = hash('sha256', strtolower(trim($scope)));
        $storageRoot = (string) $this->app->config('paths.storage', dirname(__DIR__, 2) . '/storage');
        $storageRoot = rtrim($storageRoot, '/\\');

        return $storageRoot
            . DIRECTORY_SEPARATOR
            . 'rate-limits'
            . DIRECTORY_SEPARATOR
            . $safeAction
            . '__'
            . $scopeHash
            . '.json';
    }

    private function normalizePositive(int $value, int $fallback): int
    {
        return $value > 0 ? $value : $fallback;
    }
}
