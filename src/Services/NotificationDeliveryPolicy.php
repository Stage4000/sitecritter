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
}
