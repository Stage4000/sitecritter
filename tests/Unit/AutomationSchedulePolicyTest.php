<?php

declare(strict_types=1);

use App\Services\AutomationSchedulePolicy;

return [
    'automation schedule includes all recurring platform maintenance sweeps' => static function (): void {
        test_assert_true(class_exists(AutomationSchedulePolicy::class), 'AutomationSchedulePolicy class is missing.');

        $policy = new AutomationSchedulePolicy();

        test_assert_same([
            'billing.renewal_sweep',
            'billing.collections_sweep',
            'domain.delegation_sweep',
            'domain.registrar_sync_sweep',
            'dns.reconcile_sweep',
            'ssl.renewal_sweep',
            'email.mailbox_reconcile_sweep',
            'backup.daily_sweep',
        ], $policy->jobTypes());
    },
    'automation schedule skips sweeps that are already queued or running' => static function (): void {
        test_assert_true(class_exists(AutomationSchedulePolicy::class), 'AutomationSchedulePolicy class is missing.');

        $policy = new AutomationSchedulePolicy();
        $definitions = $policy->definitionsToQueue(['dns.reconcile_sweep', 'ssl.renewal_sweep', 'domain.registrar_sync_sweep', 'backup.daily_sweep']);
        $types = array_map(static fn (array $definition): string => $definition['type'], $definitions);

        test_assert_true(!in_array('dns.reconcile_sweep', $types, true));
        test_assert_true(!in_array('ssl.renewal_sweep', $types, true));
        test_assert_true(!in_array('domain.registrar_sync_sweep', $types, true));
        test_assert_true(!in_array('backup.daily_sweep', $types, true));
        test_assert_true(in_array('billing.renewal_sweep', $types, true));
        test_assert_true(in_array('email.mailbox_reconcile_sweep', $types, true));
    },
];
