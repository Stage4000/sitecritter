<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class MailboxStatusPolicy
{
    /**
     * @param array<mixed> $service
     * @param array<mixed> $mailbox
     */
    public function assertCustomerTransition(array $service, array $mailbox, string $target, bool $storageExists): void
    {
        if (!in_array($target, ['active', 'suspended'], true)) {
            throw new RuntimeException('Unsupported mailbox status change.');
        }

        if (!in_array((string) ($mailbox['status'] ?? ''), ['active', 'suspended'], true)
            || empty($mailbox['provisioned_at'])
            || empty($mailbox['mailbox_path'])
            || !$storageExists) {
            throw new RuntimeException('Wait until the mailbox is provisioned and its storage is available before changing its status.');
        }

        if ($target === 'active' && ((string) ($service['status'] ?? '') !== 'active' || (int) ($mailbox['service_hold'] ?? 0) === 1)) {
            throw new RuntimeException('This mailbox cannot be activated while its email service is on hold.');
        }
    }
}
