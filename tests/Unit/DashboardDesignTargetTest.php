<?php

declare(strict_types=1);

use App\Services\DashboardDesignTarget;

$emptySite = [
    'id' => '17', 'service_type' => 'website_hosting', 'status' => 'active', 'billing_status' => 'not_required',
    'name' => 'Studio plan', 'product_name' => 'Hosting', 'plan_name' => 'Studio', 'builder_enabled' => 1,
    'dashboard_domains' => ['studio.example.invalid'],
    'onboarding' => ['next_step' => ['title' => 'Set up SSL', 'description' => 'Request a certificate.',
        'action_label' => 'Request SSL', 'action_url' => '/services/17#ssl']],
    'website' => [
        'id' => '91', 'service_id' => 17, 'builder_enrolled' => 1, 'name' => 'Paint & <Paper>',
        'publish_status' => 'draft', 'published_at' => null, 'pages' => [], 'import_jobs' => [],
    ],
];

return [
    'dashboard design choices belong to the website picked for setup' => static function () use ($emptySite): void {
        $second = array_replace_recursive($emptySite, [
            'id' => 170, 'website' => ['id' => 92, 'service_id' => '170', 'name' => 'Second site'],
            'onboarding' => ['next_step' => ['action_url' => '/services/170#ssl']],
        ]);
        $services = [$second, $emptySite];
        test_assert_same(['id' => 17, 'name' => 'Paint & <Paper>'], DashboardDesignTarget::connected($services, '/services/17#ssl'));
        test_assert_same(['id' => 170, 'name' => 'Second site'], DashboardDesignTarget::connected($services, '/services/170#ssl'));
        test_assert_same(null, DashboardDesignTarget::connected([$emptySite], '/services/170#ssl'));
        test_assert_same(null, DashboardDesignTarget::connected($services, '/services/17#domains'));
        foreach (['#connected-domain-19', '#domains', '/builder'] as $task) {
            $emptySite['onboarding']['next_step']['action_url'] = '/services/17' . $task;
            test_assert_same(17, DashboardDesignTarget::connected([$emptySite], '/services/17' . $task)['id']);
        }
    },
    'dashboard only promotes new designs on proven empty and active Builder sites' => static function () use ($emptySite): void {
        $action = '/services/17#ssl';
        foreach ([
            ['id' => '17a'], ['id' => 0], ['status' => 'suspended'], ['status' => 'queued'],
            ['parent_hold_service_id' => 3], ['suspension_reason' => 'Held'], ['billing_status' => 'overdue'], ['builder_enabled' => 0],
            ['service_type' => 'email_service'], ['dashboard_domains' => []], ['website' => null],
            ['onboarding' => 'unavailable'], ['onboarding' => ['next_step' => false]],
        ] as $change) {
            test_assert_same(null, DashboardDesignTarget::connected([array_replace($emptySite, $change)], $action));
        }
        foreach ([
            ['id' => null], ['service_id' => 170], ['builder_enrolled' => 0], ['builder_enrolled' => 'yes'],
            ['publish_status' => 'published'], ['published_at' => '2026-12-01 12:00:00'],
            ['pages' => [['id' => 1]]], ['import_jobs' => [['id' => 7]]], ['pages' => null], ['import_jobs' => null],
        ] as $change) {
            $service = $emptySite;
            $service['website'] = array_replace($service['website'], $change);
            test_assert_true(!DashboardDesignTarget::canReviewOrderSample($service, 'builder'));
            test_assert_same(null, DashboardDesignTarget::connected([$service], $action));
        }
        foreach (['publish_status', 'published_at', 'pages', 'import_jobs'] as $key) {
            $service = $emptySite;
            unset($service['website'][$key]);
            test_assert_true(!DashboardDesignTarget::canReviewOrderSample($service, 'builder'));
            test_assert_same(null, DashboardDesignTarget::connected([$service], $action));
        }
    },
    'initial order samples are only for new Builder websites at the relevant step' => static function () use ($emptySite): void {
        $pending = ['website' => null, 'status' => 'awaiting_payment'] + $emptySite;
        foreach (['payment', 'pending', 'unavailable'] as $stage) {
            test_assert_true(DashboardDesignTarget::canReviewOrderSample($pending, $stage));
        }
        foreach (['queued', 'provisioning'] as $status) {
            test_assert_true(DashboardDesignTarget::canReviewOrderSample(['status' => $status] + $pending, 'preparing'));
        }
        test_assert_true(DashboardDesignTarget::canReviewOrderSample($emptySite, 'builder'));
        foreach (['queued', 'suspended', null, ['active']] as $invalid) {
            test_assert_true(!DashboardDesignTarget::canReviewOrderSample(['status' => $invalid] + $emptySite, 'builder'));
        }
        foreach (['builder', 'active', 'review', 'hold', 'failed', 'unknown', 'preparing'] as $stage) {
            test_assert_true(!DashboardDesignTarget::canReviewOrderSample($pending, $stage));
        }
        foreach ([
            ['service_type' => 'email_service'], ['builder_enabled' => 0], ['parent_hold_service_id' => 4], ['suspension_reason' => 'Held'],
            ['id' => '17a'], ['status' => 'suspended'], ['website' => $emptySite['website']],
        ] as $change) {
            test_assert_true(!DashboardDesignTarget::canReviewOrderSample($change + $pending, 'payment'));
        }
        unset($pending['website']);
        test_assert_true(!DashboardDesignTarget::canReviewOrderSample($pending, 'payment'));
        test_assert_true(!DashboardDesignTarget::canReviewOrderSample(null, 'payment'));
    },
    'dashboard design entry respects filters, recovery and support context' => static function () use ($emptySite): void {
        $render = static function (string $case) use ($emptySite): string {
            $services = [$emptySite];
            $invoices = $notifications = $subscriptions = [];
            $inCustomerSupport = $case === 'support';
            $dashboard_onboarding = $emptySite['onboarding']['next_step'];
            $invoiceSearchInput = $case === 'invoice' ? 'annual' : '';
            $serviceSearch = $case === 'filtered' ? 'unrelated' : '';
            $checkoutReturn = $case === 'checkout' ? ['payment' => 'cancelled'] : [];
            $session = $_SESSION ?? [];
            if ($case === 'preview') $_SESSION['admin_customer_preview'] = ['id' => 1];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
                $_SESSION = $session;
            }
        };
        $html = $render('owner');
        test_assert_true(str_contains($html, 'Paint &amp; &lt;Paper&gt;'));
        test_assert_true(str_contains($html, 'href="/services/17#ssl"'));
        test_assert_same(1, substr_count($html, 'id="dashboard-design-title"'));
        test_assert_same(3, substr_count($html, 'src="/assets/builder-demos/start-'));
        foreach (['support', 'preview', 'filtered', 'invoice', 'checkout'] as $case) {
            $html = $render($case);
            test_assert_true(!str_contains($html, 'id="dashboard-design-title"'));
            test_assert_true(!str_contains($html, '/assets/builder-demos/start-'));
            test_assert_true(!str_contains($html, 'design_preview=1'));
        }
    },
];
