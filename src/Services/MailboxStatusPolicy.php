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
        $reason = $this->transitionBlockReason($service, $mailbox, $target, $storageExists);
        if ($reason !== null) {
            throw new RuntimeException($reason);
        }
    }

    /**
     * Read-only guidance from the saved records. Actual storage is checked only on submit.
     *
     * @param array<mixed> $service
     * @param array<mixed> $mailbox
     */
    public function recordedBlockReason(array $service, array $mailbox, string $target): ?string
    {
        return $this->transitionBlockReason($service, $mailbox, $target, null);
    }

    /** @param array<mixed> $service */
    public static function serviceBlocksActivation(array $service): bool
    {
        return ($service['status'] ?? null) !== 'active' || ($service['parent_hold_service_id'] ?? null) !== null
            || (isset($service['suspension_reason']) && is_string($service['suspension_reason'])
                && trim($service['suspension_reason']) !== '');
    }

    /**
     * @param array<mixed> $service
     * @param array<mixed> $mailbox
     */
    private function transitionBlockReason(array $service, array $mailbox, string $target, ?bool $storageExists): ?string
    {
        if (!in_array($target, ['active', 'suspended'], true)) {
            return 'Unsupported mailbox status change.';
        }

        if (!in_array((string) ($mailbox['status'] ?? ''), ['active', 'suspended'], true)
            || empty($mailbox['provisioned_at'])
            || empty($mailbox['mailbox_path'])
            || $storageExists === false) {
            return 'Wait until the mailbox is provisioned and its storage is available before changing its status.';
        }

        if ($target === 'active' && (self::serviceBlocksActivation($service) || (int) ($mailbox['service_hold'] ?? 0) === 1)) {
            return 'This mailbox cannot be activated while its email service is on hold.';
        }

        return null;
    }
}
