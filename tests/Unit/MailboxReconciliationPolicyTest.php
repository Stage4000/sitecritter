<?php

declare(strict_types=1);

use App\Services\MailboxReconciliationPolicy;

return [
    'active mailboxes missing storage are marked unhealthy' => static function (): void {
        test_assert_true(class_exists(MailboxReconciliationPolicy::class), 'MailboxReconciliationPolicy class is missing.');

        $policy = new MailboxReconciliationPolicy();
        $decision = $policy->classify([
            'status' => 'active',
            'mailbox_path' => 'storage/mail/service-1/domains/example.com/mailboxes/info',
        ], false, false);

        test_assert_true(!$decision['healthy']);
        test_assert_true($decision['should_fail']);
    },
    'provisioned suspended mailboxes rewrite metadata when missing' => static function (): void {
        test_assert_true(class_exists(MailboxReconciliationPolicy::class), 'MailboxReconciliationPolicy class is missing.');

        $policy = new MailboxReconciliationPolicy();
        $decision = $policy->classify([
            'status' => 'suspended',
            'mailbox_path' => 'storage/mail/service-1/domains/example.com/mailboxes/info',
        ], true, false);

        test_assert_true($decision['healthy']);
        test_assert_true($decision['should_rewrite_metadata']);
    },
    'failed mailboxes do not get reclassified just because storage is absent' => static function (): void {
        test_assert_true(class_exists(MailboxReconciliationPolicy::class), 'MailboxReconciliationPolicy class is missing.');

        $policy = new MailboxReconciliationPolicy();
        $decision = $policy->classify([
            'status' => 'failed',
            'mailbox_path' => null,
        ], false, false);

        test_assert_true($decision['healthy']);
        test_assert_true(!$decision['should_fail']);
    },
];
