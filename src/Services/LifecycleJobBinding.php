<?php
declare(strict_types=1);

namespace App\Services;

use App\Hosting\HostingIntentChanged;

final class LifecycleJobBinding
{
    /** Legacy jobs may execute under existing policy, but cannot be recovered.
     * @param array<mixed> $job
     * @param array<mixed> $service
     */
    public static function assertMatches(array $job, array $service): void
    {
        $payload = $job['payload'] ?? [];
        if (!is_array($payload) || !array_key_exists('expected_customer_id', $payload)) { return; }
        $expected = $payload['expected_customer_id'];
        if ((!is_int($expected) && !(is_string($expected) && ctype_digit($expected)))
            || filter_var($expected, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            || (int) $expected !== (int) ($service['customer_id'] ?? 0)) {
            throw new HostingIntentChanged('Lifecycle job tenant binding is invalid or no longer current.');
        }
    }
}
