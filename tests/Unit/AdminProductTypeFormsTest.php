<?php

declare(strict_types=1);

return [
    'admin plan types render separate CSRF protected forms and describe the current billing model' => static function (): void {
        $render = static function (): string {
            $plans = [
                ['product_name' => '<Sample>', 'name' => 'Old monthly plan', 'price_monthly' => '12.34', 'service_type' => 'domain_service'],
            ];
            ob_start();
            require dirname(__DIR__, 2) . '/views/admin/products.php';
            return (string) ob_get_clean();
        };
        $html = $render();
        preg_match_all('/<form\b.*?<\/form>/s', $html, $forms);
        test_assert_count(3, $forms[0]);
        [$hosting, $email, $domain] = $forms[0];
        foreach (['website_hosting' => $hosting, 'email_service' => $email, 'domain_service' => $domain] as $type => $form) {
            test_assert_true(str_contains($form, 'method="post" action="/admin/products"'));
            test_assert_true(str_contains($form, 'name="_csrf"'));
            test_assert_true(str_contains($form, 'name="service_type" value="' . $type . '"'));
            foreach (['product_name', 'plan_name', 'description', $type === 'website_hosting' ? 'price_monthly' : 'billing_unit_amount', 'storage_gb', 'email_accounts'] as $field) {
                test_assert_true(str_contains($form, 'name="' . $field . '"'));
            }
            preg_match_all('/<(?:input|textarea)\b[^>]*\bid="([^"]+)"/', $form, $inputs);
            foreach ($inputs[1] as $id) {
                test_assert_true(str_contains($form, 'for="' . $id . '"'));
            }
        }
        preg_match_all('/\bid="([^"]+)"/', $html, $ids);
        test_assert_count(count($ids[1]), array_unique($ids[1]));
        test_assert_true(str_contains($hosting, 'name="builder_enabled"'));
        test_assert_true(!str_contains($email, 'name="builder_enabled"'));
        test_assert_true(!str_contains($domain, 'name="builder_enabled"'));
        test_assert_true(str_contains($email, 'Price per inbox per month (USD)'));
        test_assert_true(str_contains($domain, 'Annual domain rate (USD)'));
        test_assert_true(str_contains($html, '>Price and terms<'));
        test_assert_true(str_contains($html, '&lt;Sample&gt;'));
    },
];
