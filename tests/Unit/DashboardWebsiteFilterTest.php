<?php

declare(strict_types=1);

use App\Services\DashboardWebsiteFilter;

return [
    'website status filter only classifies the saved hosting states it describes' => static function (): void {
        foreach (['active'=>'active', 'pending'=>'setup', 'awaiting_payment'=>'setup', 'queued'=>'setup',
            'provisioning'=>'setup', 'runtime_ready'=>'setup', 'failed'=>'attention', 'suspended'=>'attention',
            'reactivating'=>'setup', 'suspending'=>'attention', 'on_hold'=>'attention',
            'provisioning_failed'=>'attention', 'activation_failed'=>'attention',
            'cancelled'=>'', 'unknown'=>''] as $state=>$expected) {
            test_assert_same($expected, DashboardWebsiteFilter::bucket($state));
        }
        foreach (['', 'active', 'setup', 'attention'] as $filter) {
            test_assert_same($filter, DashboardWebsiteFilter::query($filter));
        }
        foreach ([null, ['attention'], 'online', 'attention<script>', 4] as $invalid) {
            test_assert_same('', DashboardWebsiteFilter::query($invalid));
        }
    },
];
