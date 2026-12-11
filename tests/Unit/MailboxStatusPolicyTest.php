<?php

declare(strict_types=1);

use App\Services\MailboxStatusPolicy;

return [
    'customer mailbox status changes require completed provisioning and storage' => static function (): void {
        $policy = new MailboxStatusPolicy();
        $service = ['status' => 'active'];
        $mailbox = [
            'status' => 'active', 'provisioned_at' => '2026-12-02 00:00:00',
            'mailbox_path' => '/fixture/mailbox', 'service_hold' => 0,
        ];
        foreach (['active', 'suspended'] as $target) {
            $policy->assertCustomerTransition($service, $mailbox, $target, true);
        }
        foreach (['queued', 'failed'] as $source) {
            $unready = $mailbox;
            $unready['status'] = $source;
            foreach (['active', 'suspended'] as $target) {
                try {
                    $policy->assertCustomerTransition($service, $unready, $target, true);
                    throw new RuntimeException('Unprovisioned mailbox status was accepted.');
                } catch (RuntimeException $e) {
                    test_assert_true(str_contains($e->getMessage(), 'Wait until the mailbox is provisioned'));
                }
            }
        }
        foreach (['provisioned_at', 'mailbox_path'] as $missing) {
            $unready = $mailbox;
            $unready[$missing] = null;
            try {
                $policy->assertCustomerTransition($service, $unready, 'active', true);
                throw new RuntimeException('Missing provisioning evidence was accepted.');
            } catch (RuntimeException $e) {
                test_assert_true(str_contains($e->getMessage(), 'Wait until the mailbox is provisioned'));
            }
        }
        try {
            $policy->assertCustomerTransition($service, $mailbox, 'active', false);
            throw new RuntimeException('Missing storage was accepted.');
        } catch (RuntimeException $e) {
            test_assert_true(str_contains($e->getMessage(), 'Wait until the mailbox is provisioned'));
        }
    },
    'customer access controls use saved eligibility without checking the filesystem' => static function (): void {
        $policy = new MailboxStatusPolicy();
        $active = ['status' => 'active'];
        $mailbox = ['status' => 'suspended', 'provisioned_at' => '2026-12-02 00:00:00',
            'mailbox_path' => '/not-a-real-mailbox', 'service_hold' => 0];
        test_assert_same(null, $policy->recordedBlockReason($active, $mailbox, 'active'));
        test_assert_true(str_contains((string) $policy->recordedBlockReason($active, array_replace($mailbox, ['status' => 'queued']), 'suspended'), 'provisioned'));
        test_assert_true(str_contains((string) $policy->recordedBlockReason($active, array_replace($mailbox, ['mailbox_path' => null]), 'active'), 'provisioned'));
        test_assert_true(str_contains((string) $policy->recordedBlockReason($active, array_replace($mailbox, ['service_hold' => 1]), 'active'), 'on hold'));
        test_assert_true(str_contains((string) $policy->recordedBlockReason(['status' => 'suspended'], $mailbox, 'active'), 'on hold'));
        test_assert_throws(static fn () => $policy->assertCustomerTransition($active, $mailbox, 'active', false), RuntimeException::class);
    },
    'customer cannot reactivate mailboxes while the service is held' => static function (): void {
        $policy = new MailboxStatusPolicy();
        $mailbox = [
            'status' => 'suspended', 'provisioned_at' => '2026-12-02 00:00:00',
            'mailbox_path' => '/fixture/mailbox', 'service_hold' => 1,
        ];
        foreach ([['status' => 'active'], ['status' => 'suspended']] as $service) {
            try {
                $policy->assertCustomerTransition($service, $mailbox, 'active', true);
                throw new RuntimeException('Held mailbox was activated.');
            } catch (RuntimeException $e) {
                test_assert_true(str_contains($e->getMessage(), 'on hold'));
            }
        }
        $policy->assertCustomerTransition(['status' => 'active'], $mailbox, 'suspended', true);
        $mailbox['service_hold'] = 0;
        $policy->assertCustomerTransition(['status' => 'active'], $mailbox, 'active', true);
        try {
            $policy->assertCustomerTransition(['status' => 'active'], $mailbox, 'deleted', true);
            throw new RuntimeException('Unsupported transition was accepted.');
        } catch (RuntimeException $e) {
            test_assert_true(str_contains($e->getMessage(), 'Unsupported mailbox status'));
        }
    },
    'mailbox reactivation respects a saved delivery hold even while the service remains active' => static function (): void {
        $policy = new MailboxStatusPolicy();
        $mailbox = ['status'=>'suspended','provisioned_at'=>'2026-12-02 00:00:00','mailbox_path'=>'/fixture/mailbox','service_hold'=>0];
        foreach ([['status'=>'active','parent_hold_service_id'=>12],['status'=>'active','suspension_reason'=>'PRIVATE_NOTE']] as $service) {
            test_assert_same('This mailbox cannot be activated while its email service is on hold.', $policy->recordedBlockReason($service,$mailbox,'active'));
            test_assert_throws(static fn () => $policy->assertCustomerTransition($service,$mailbox,'active',true),RuntimeException::class,'on hold');
            $policy->assertCustomerTransition($service,$mailbox,'suspended',true);
        }
        $policy->assertCustomerTransition(['status'=>'active','suspension_reason'=>'  '],$mailbox,'active',true);
    },
];
