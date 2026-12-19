<?php
declare(strict_types=1);

return [
    'website setup only confirms recorded billing states and refreshes the owner’s service' => static function (): void {
        foreach ([
            ['queued', 'not_required', 'Not required', true, true],
            ['provisioning', 'paid', 'Confirmed on record', true, true],
            ['runtime_ready', 'not_required', 'Not required', true, false],
            ['queued', 'unknown', 'Not confirmed here', false, true],
            ['provisioning', null, 'Not confirmed here', false, true],
            ['awaiting_payment', 'not_required', 'Needed', false, false],
            ['awaiting_payment', 'paid', 'Needed', false, false],
        ] as [$status, $billing, $message, $done, $refresh]) {
            foreach ([false, true] as $inCustomerSupport) {
                $service = ['id' => 71, 'status' => $status, 'billing_status' => $billing, 'service_type' => 'website_hosting'];
                ob_start();
                try {
                    require dirname(__DIR__, 2) . '/views/customer/partials/website-setup-pending.php';
                    $html = (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                }
                test_assert_true(str_contains($html, '<strong>Payment:</strong> ' . $message));
                test_assert_same($done, (bool) preg_match('~<li class="recorded">\s*<strong>Payment:~', $html));
                test_assert_same($refresh && !$inCustomerSupport, str_contains($html, 'href="/services/71">Check progress'));
            }
        }
    },
    'website setup tells customers what they can do before their site is available' => static function (): void {
        foreach ([
            ['awaiting_payment', null, 'Payment is needed', '/dashboard?invoice_service=71#invoices'],
            ['queued', null, 'Your website is being prepared', null],
            ['provisioning', null, 'Your website is being prepared', null],
            ['reactivating', null, 'Your website is being prepared', null],
            ['runtime_ready', null, 'Your website is not public yet', '#site-health'],
            ['suspended', 'Account hold', 'Website setup is on hold', '#service-hold'],
            ['suspending', null, 'Website setup is on hold', '#service-hold'],
            ['active', null, 'Your hosting service is active', '#site-health'],
            ['failed', null, 'Website setup needs attention', null],
            ['activation_failed', null, 'Website setup needs attention', null],
            ['provisioning_failed', null, 'Website setup needs attention', null],
            ['unknown', null, 'Website details are not available yet', null],
        ] as [$status, $hold, $message, $link]) {
            $service = ['id' => 71, 'status' => $status, 'suspension_reason' => $hold];
            $showServiceInvoices = true;
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/partials/website-setup-pending.php';
                $html = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            test_assert_true(str_contains($html, $message));
            if ($hold !== null) test_assert_true(!str_contains($html, $hold));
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
            $stage = match ($status) {
                'awaiting_payment' => 'Payment',
                'queued', 'provisioning', 'reactivating' => 'Hosting preparation',
                'runtime_ready' => 'Public access',
                default => null,
            };
            test_assert_same($stage === null ? 0 : 1, substr_count($html, 'aria-current="step"'));
            if ($stage !== null) {
                test_assert_true((bool) preg_match('~aria-current="step">\s*<strong>' . $stage . ':</strong>~', $html));
            }
        }
    },
    'website setup keeps the invoice shortcut out of an unauthorized support view' => static function (): void {
        $service = ['id' => 71, 'status' => 'awaiting_payment'];
        $showServiceInvoices = false;
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/partials/website-setup-pending.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_true(str_contains($html, 'Payment is needed'));
        test_assert_true(str_contains($html, 'aria-current="step"'));
        test_assert_true(!str_contains($html, 'href=') && !str_contains($html, 'invoice_service='));
    },
];
