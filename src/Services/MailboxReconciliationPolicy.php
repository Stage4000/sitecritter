<?php

declare(strict_types=1);

namespace App\Services;

class MailboxReconciliationPolicy
{
    /**
     * @param array<mixed> $mailbox
     * @return array<mixed>
     */
    public function classify(array $mailbox, bool $mailboxPathExists, bool $metadataExists): array
    {
        $status = (string) ($mailbox['status'] ?? '');
        $hasMailboxPath = !empty($mailbox['mailbox_path']);
        $managedStatuses = ['active', 'suspended'];

        if (!in_array($status, $managedStatuses, true)) {
            return [
                'healthy' => true,
                'should_fail' => false,
                'should_rewrite_metadata' => false,
                'message' => null,
            ];
        }

        if (!$hasMailboxPath || !$mailboxPathExists) {
            return [
                'healthy' => false,
                'should_fail' => true,
                'should_rewrite_metadata' => false,
                'message' => 'Mailbox storage is missing on disk.',
            ];
        }

        return [
            'healthy' => true,
            'should_fail' => false,
            'should_rewrite_metadata' => !$metadataExists,
            'message' => null,
        ];
    }
}
