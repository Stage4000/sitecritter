<?php

declare(strict_types=1);

return [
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
