<?php

declare(strict_types=1);

return [
    'free catalog offers activate only when the current customer has an approval' => static function (): void {
        $render = static function (array $free_website_enrollments): string {
            $plans = [['id'=>7, 'service_type'=>'website_hosting', 'free_website_signup'=>'1', 'name'=>'Free', 'product_name'=>'Hosting',
                'price_monthly'=>'0.00', 'currency'=>'USD', 'billing_model'=>null, 'billing_unit_amount'=>null,
                'storage_gb'=>1, 'email_accounts'=>0, 'builder_enabled'=>0]];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/catalog.php';
            return (string) ob_get_clean();
        };
        $blocked = $render([8=>['started'=>false,'service_id'=>null]]);
        test_assert_true(str_contains($blocked, 'Contact SiteCritter support if you are not enrolled'));
        test_assert_true(!str_contains($blocked, 'action="/orders/free-website"'));
        test_assert_true(str_contains($render([7=>['started'=>false,'service_id'=>null]]), 'action="/orders/free-website"'));
        $used = $render([7=>['started'=>true,'service_id'=>91]]);
        test_assert_true(str_contains($used, 'href="/services/91#website"'));
        test_assert_true(!str_contains($used, 'action="/orders/free-website"'));
        $missing = $render([7=>['started'=>true,'service_id'=>null]]);
        test_assert_true(str_contains($missing, 'original website is no longer available'));
        test_assert_true(!str_contains($missing, 'href="/services/'));
        test_assert_true(!str_contains($missing, 'action="/orders/free-website"'));
    },
    'free website plan requires separate catalog designation and exact zero USD website terms' => static function (): void {
        $base = ['service_type' => 'website_hosting', 'free_website_signup' => '1',
            'price_monthly' => '0.00', 'currency' => 'USD', 'billing_model' => null, 'billing_unit_amount' => null];
        test_assert_true(App\Services\FreeWebsiteSignup::eligible($base));
        foreach (['service_type'=>'email_service', 'free_website_signup'=>0, 'price_monthly'=>'0.01',
            'currency'=>'CAD', 'billing_model'=>'email_per_inbox_month', 'billing_unit_amount'=>'0.00'] as $key=>$value) {
            test_assert_same(false, App\Services\FreeWebsiteSignup::eligible(array_replace($base, [$key=>$value])));
        }
    },
];
