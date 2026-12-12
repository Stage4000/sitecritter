<?php

declare(strict_types=1);

return [
    'dashboard offers the selected website launch checklist without widening preview access' => static function (): void {
        $render = static function (bool $inCustomerSupport, bool $support_ordering_enabled): string {
            $services = [
                ['id' => 317, 'service_type' => 'website_hosting', 'status' => 'pending', 'billing_status' => 'pending',
                    'product_name' => 'Website hosting', 'plan_name' => 'Fixture'],
                ['id' => 318, 'service_type' => 'email_service', 'status' => 'pending', 'billing_status' => 'pending',
                    'product_name' => 'Email service', 'plan_name' => 'Fixture'],
            ];
            $invoices = $notifications = [];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            return (string) ob_get_clean();
        };

        foreach ([[false, false], [true, true]] as [$support, $workspace]) {
            $markup = $render($support, $workspace);
            test_assert_same(1, substr_count($markup, 'href="/services/317#site-health">Launch checklist</a>'));
            test_assert_true(!str_contains($markup, '/services/318#site-health'));
            test_assert_true(!str_contains($markup, '/support/services/317#site-health'));
        }

        $preview = $render(true, false);
        test_assert_true(str_contains($preview, 'href="/support/services/317">View service overview</a>'));
        test_assert_true(!str_contains($preview, '#site-health'));
        test_assert_true(!str_contains($preview, 'href="/services/317"'));
    },
    'dashboard renders the scoped connection link for a saved custom website' => static function (): void {
        $policy = new \App\Services\OnboardingService();
        $service = ['id'=>317,'name'=>'Existing site','service_type'=>'website_hosting','status'=>'active',
            'product_name'=>'Website hosting','plan_name'=>'Existing site plan','billing_status'=>'current',
            'website'=>['id'=>8], 'domains'=>[['id'=>12,'is_primary'=>1,'status'=>'ssl_active','domain_name'=>'current.example.invalid']],
            'certificates'=>[['domain_id'=>12,'status'=>'active','provider'=>'acme-dns01-certbot','common_name'=>'current.example.invalid','issued_at'=>'2026-01-01 00:00:00','expires_at'=>'2099-12-31 00:00:00']]];
        $inCustomerSupport = false;
        $invoices = $notifications = [];
        $user = ['id'=>1,'customer_id'=>2,'roles'=>['customer'],'is_active'=>1];
        $oldSession = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $scope = \App\Controllers\SiteConnectionController::canOfferWorkspace($user);
            test_assert_same(true, $scope);
            $service['connection_workspace_available'] = $scope;
            $service['onboarding'] = $policy->serviceChecklist($service);
            $services = [$service];
            $dashboard_onboarding = $policy->dashboardSummary($services);
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            $markup = (string) ob_get_clean();
            test_assert_true(str_contains($markup, 'href="/services/317/connection">Check website connection</a>'));
            test_assert_true(!str_contains($markup, 'href="/services/317/builder"'));
            $service['domains'][0]['domain_name'] = 'replacement.example.invalid';
            $service['onboarding'] = $policy->serviceChecklist($service);
            $services = [$service];
            $dashboard_onboarding = $policy->dashboardSummary($services);
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
            $changedMarkup = (string) ob_get_clean();
            test_assert_true(str_contains($changedMarkup, 'href="/services/317#ssl">Review HTTPS details</a>'));
            test_assert_true(!str_contains($changedMarkup, 'href="/services/317/connection">Check website connection</a>'));
            test_assert_same(false, \App\Controllers\SiteConnectionController::canOfferWorkspace(
                array_replace($user,['roles'=>['customer','admin']])));
            $_SESSION['customer_support_session'] = [];
            test_assert_same(false, \App\Controllers\SiteConnectionController::canOfferWorkspace($user));
        } finally {
            $_SESSION = $oldSession;
        }
    },
];
