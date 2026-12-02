<?php

declare(strict_types=1);

return [
    'saved plan edit controls appear only for allowed sessions and preserve the configured billing label' => static function (): void {
        $render = static function (bool $canEditProducts): string {
            $plans = [
                ['product_id'=>1, 'id'=>41, 'product_name'=>'<Mailbox>', 'name'=>'Team & Mail','service_type'=>'email_service',
                    'billing_model'=>'email_per_inbox_month','billing_unit_amount'=>'4.17','price_monthly'=>'0.00',
                    'email_accounts'=>10,'currency'=>'USD','product_description'=>'A & B'],
                ['product_id'=>2, 'id'=>42, 'product_name'=>'Domain','name'=>'Annual','service_type'=>'domain_service',
                    'billing_model'=>'domain_annual','billing_unit_amount'=>'17.88','price_monthly'=>'0.00',
                    'email_accounts'=>0,'currency'=>'USD'],
            ];
            ob_start();
            require dirname(__DIR__, 2).'/views/admin/products.php';
            return (string) ob_get_clean();
        };
        test_assert_true(!str_contains($render(false), '/admin/products/41/edit'));
        test_assert_true(!str_contains($render(false), '/admin/trial-offers'));
        test_assert_true(str_contains($render(true), '/admin/trial-offers'));
        $html = $render(true);
        test_assert_true(str_contains($html,'/admin/products/41/edit'));
        test_assert_true(!str_contains($render(false), '/remove-from-sale'));
        test_assert_true(str_contains($html, '/admin/products/1/remove-from-sale'));
        test_assert_true(str_contains($html, 'name="confirm_remove" value="1" required'));
        test_assert_true(str_contains($html, 'Remove &lt;Mailbox&gt; from sale'));
        test_assert_true(str_contains($html,'/admin/products/42/edit'));
        test_assert_same(2,substr_count($html,'name="edit_version"'));
        test_assert_true(str_contains($html,'Edit &lt;Mailbox&gt; / Team &amp; Mail'));
        test_assert_true(str_contains($html,'Catalog rate per year (USD)'));
        test_assert_true(str_contains($html,'Existing subscription prices and billing terms are unchanged.'));
    },
];
