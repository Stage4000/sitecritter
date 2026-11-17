<?php

declare(strict_types=1);

namespace App\Services;

class NotificationDeliveryPolicy
{
    public function shouldQueueDelivery(string $channel): bool
    {
        return strtolower(trim($channel)) === 'email';
    }

    public function statusOnCreate(string $channel): string
    {
        return $this->shouldQueueDelivery($channel) ? 'queued' : 'logged';
    }

    public function statusOnDeliveryFailure(int $attempts, int $maxAttempts): string
    {
        return $attempts >= max(1, $maxAttempts) ? 'failed' : 'queued';
    }

    public function statusOnTransportSuccess(string $provider): string
    {
        return match ($provider) {
            'log' => 'logged',
            'php-mail' => 'submitted',
            default => throw new \RuntimeException('Unrecognized notification transport result.'),
        };
    }

    public function isCompleted(string $status): bool
    {
        // Keep historical delivered rows terminal without upgrading their evidence.
        return in_array($status, ['logged', 'submitted', 'delivered'], true);
    }
}
