<?php
declare(strict_types=1);

namespace App\Hosting;

/** Immutable execution identity; the operation ID remains stable across retries. */
final class ClaimedJobAttempt
{
    public function __construct(public readonly int $jobId, public readonly int $attemptId)
    {
        if ($jobId < 1 || $attemptId < 1) {
            throw new HostingIntentChanged('Hosting runtime requires positive claimed job and attempt identifiers.');
        }
    }

    /** @param array<mixed> $job */
    public static function fromJob(array $job): ?self
    {
        if (!array_key_exists('id', $job) && !array_key_exists('attempt_id', $job)) { return null; }
        foreach (['id', 'attempt_id'] as $key) {
            $value = $job[$key] ?? null;
            if ((!is_int($value) && !(is_string($value) && ctype_digit($value)))
                || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw new HostingIntentChanged('Hosting runtime job has a missing or mismatched claimed attempt identity.');
            }
        }
        return new self((int) $job['id'], (int) $job['attempt_id']);
    }
}
