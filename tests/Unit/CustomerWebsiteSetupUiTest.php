<?php
declare(strict_types=1);

return [
    'website setup tells customers what they can do before their site is available' => static function (): void {
        foreach ([
            ['awaiting_payment', null, 'Payment is needed', '/dashboard#invoices'],
            ['queued', null, 'Your website is being prepared', null],
            ['provisioning', null, 'Your website is being prepared', null],
            ['reactivating', null, 'Your website is being prepared', null],
            ['runtime_ready', null, 'Your website is not public yet', '#site-health'],
            ['suspended', 'Account hold', 'Website setup is on hold', '#service-hold'],
            ['suspending', null, 'Website setup is on hold', null],
            ['active', null, 'Your hosting service is active', '#site-health'],
            ['failed', null, 'Website setup needs attention', null],
            ['activation_failed', null, 'Website setup needs attention', null],
            ['provisioning_failed', null, 'Website setup needs attention', null],
            ['unknown', null, 'Website details are not available yet', null],
        ] as [$status, $hold, $message, $link]) {
            $service = ['status' => $status, 'suspension_reason' => $hold];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/partials/website-setup-pending.php';
                $html = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            test_assert_true(str_contains($html, $message));
            if ($status === 'active') {
                test_assert_true(str_contains($html, 'you don’t need Builder'));
                test_assert_true(str_contains($html, 'doesn’t confirm that your site is reachable'));
                test_assert_true(!str_contains($html, 'needs attention') && !str_contains($html, 'Contact SiteCritter support'));
            }
            if (in_array($status, ['failed', 'provisioning_failed', 'activation_failed'], true)) {
                test_assert_true(str_contains($html, 'Contact SiteCritter support'));
            }
            test_assert_true(!str_contains($html, 'run the worker') && !str_contains($html, '<form'));
            test_assert_same($link === null ? 0 : 1, substr_count($html, 'href="'));
            if ($link !== null) test_assert_true(str_contains($html, 'href="' . $link . '"'));
        }
    },
];
