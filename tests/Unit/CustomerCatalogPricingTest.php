<?php

declare(strict_types=1);

$renderPlanCatalog = static function (
    array $plans,
    ?string $signup_plan_id = null,
    array $free_website_enrollments = [],
    array $signup_trial_links = [],
    array $domainOffers = [],
    bool $domainPricesUnavailable = false,
): DOMXPath {
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/views/customer/catalog.php';
        $document = new DOMDocument();
        $document->loadHTML((string) ob_get_contents(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($document);
    } finally {
        ob_end_clean();
    }
};

return [
    'catalog puts an available hosting choice first and keeps one order bound to each plan' => static function () use ($renderPlanCatalog): void {
        $base = ['product_name' => 'Hosting', 'service_type' => 'website_hosting', 'price_monthly' => '12.00',
            'storage_gb' => 10, 'builder_enabled' => 1];
        $plans = [
            ['id' => 11, 'name' => 'Starter'] + $base,
            ['id' => 14, 'name' => 'Domain', 'product_name' => 'Domain', 'service_type' => 'domain_service'],
            ['id' => 12, 'name' => 'Team'] + $base,
            ['id' => 13, 'name' => 'Studio <Plan>', 'price_monthly' => '21.37'] + $base,
        ];
        $chosen = $renderPlanCatalog($plans, '13');
        test_assert_same('#plan-13', $chosen->evaluate('string((//nav/a)[1]/@href)'));
        test_assert_same('plan-13', $chosen->evaluate('string(//article[@data-signup-choice]/@id)'));
        test_assert_same('Studio <Plan>', $chosen->evaluate('string((//article)[1]//h3)'));
        test_assert_same(3, $chosen->query('//article//details/summary')->length);
        test_assert_same(1, $chosen->query('//article//details[@open]')->length);
        $summary = $chosen->query('//article[@data-signup-choice]//details[@open]/summary')->item(0);
        test_assert_same('plan-13-review plan-13-name', $summary->getAttribute('aria-labelledby'));
        test_assert_same('plan-13-facts', $summary->getAttribute('aria-describedby'));
        test_assert_true(str_contains($chosen->evaluate('normalize-space(.//*[@id="plan-13-facts"])', $summary), '$21.37 / month'));
        test_assert_same(0, $chosen->query('//summary//form | //summary//button')->length);
        $keys = [];
        foreach ($chosen->query('//form[@action="/orders"]') as $form) {
            $id = $chosen->evaluate('string(.//input[@name="plan_id"]/@value)', $form);
            test_assert_same('plan-' . $id, $chosen->evaluate('string(ancestor::article/@id)', $form));
            test_assert_same('plan-' . $id . '-name', $form->getAttribute('aria-labelledby'));
            test_assert_same(1, $chosen->query('.//input[@name="_csrf"]', $form)->length);
            $keys[$id] = $chosen->evaluate('string(.//input[@name="purchase_request_key"]/@value)', $form);
        }
        test_assert_same([13, 11, 12], array_keys($keys));
        test_assert_same(3, count(array_unique($keys)));
        foreach (['14', '99'] as $id) {
            $other = $renderPlanCatalog($plans, $id);
            test_assert_same('plan-11', $other->evaluate('string((//article)[1]/@id)'));
            test_assert_same(0, $other->query('//article[@data-signup-choice]')->length);
            test_assert_same(0, $other->query('//article//details[@open]')->length);
        }
    },
    'monthly planning advertises only orderable rates and stays outside native checkout' => static function () use ($renderPlanCatalog): void {
        $base = ['service_type' => 'website_hosting', 'product_name' => 'Hosting', 'currency' => 'USD',
            'price_monthly' => '15.05', 'storage_gb' => 5, 'builder_enabled' => 1];
        $mail = ['service_type' => 'email_service', 'product_name' => 'Mail', 'email_accounts' => 10] + $base;
        $offers = [
            ['id' => 1, 'name' => 'Monthly'] + $base,
            ['id' => 2, 'name' => 'Higher than invoice limit', 'price_monthly' => '1000000.00'] + $base,
            ['id' => 3, 'name' => 'Wrong currency', 'currency' => 'EUR'] + $base,
            ['id' => 4, 'name' => 'Pilot', 'raw_hosting_pilot' => 1, 'builder_enabled' => 0] + $base,
            ['id' => 5, 'name' => 'Free', 'free_website_signup' => 1, 'price_monthly' => '0.00'] + $base,
        ];
        // A single comparable price without a mail offer needs no calculator.
        $alone = $renderPlanCatalog($offers);
        $terms = $alone->evaluate('normalize-space(//*[@id="plan-1-order-help"])');
        test_assert_true(str_contains($terms, 'Your full month starts when Builder is ready to edit.'));
        $single = $renderPlanCatalog([$offers[0]]);
        $paid = $single->evaluate('normalize-space(//*[@id="plan-1"])');
        test_assert_true(str_contains($paid, 'Start with a template or a blank page'));
        test_assert_true(!str_contains($paid, 'Enable Builder'));
        test_assert_true(str_contains($terms, 'Under $0.50 is free and never carries over.'));
        test_assert_true(str_contains($terms, 'Then $15.05 is due on the first of each month.'));
        test_assert_same(0, $alone->query('//article[@id="plan-4" or @id="plan-5"]//*[contains(text(),"when Builder is ready")]')->length);
        test_assert_same(0, $alone->query('//*[@id="catalog-budget"] | //script[@src="/assets/catalog-budget.js"]')->length);

        $catalog = $renderPlanCatalog(array_merge($offers, [
            ['id' => 6, 'name' => 'Team </option><script>bad()</script>', 'billing_model' => 'email_per_inbox_month',
                'billing_unit_amount' => '400000.00'] + $mail,
            ['id' => 7, 'name' => 'Flat', 'currency' => 'usd', 'price_monthly' => '9.33'] + $mail,
            ['id' => 8, 'name' => 'Unsupported', 'billing_model' => 'unsupported'] + $mail,
        ]), '1', [], ['plans' => [1]]);
        test_assert_same(1, $catalog->query('//*[@id="catalog-budget" and @hidden]')->length);
        test_assert_same(1, $catalog->query('//article[@data-budget-cents]')->length);
        test_assert_same('1505', $catalog->evaluate('string(//*[@id="plan-1"]/@data-budget-cents)'));
        test_assert_same(0, $catalog->query('//*[@id="catalog-budget"]//*[self::form or @name or @type="submit" or self::script]')->length);
        test_assert_same(0, $catalog->query('//form//*[@aria-controls="catalog-budget" or starts-with(@id,"budget-")]')->length);
        test_assert_same(2, $catalog->query('//select[@id="budget-mail"]/option[@data-cents]')->length);
        test_assert_same(1, $catalog->query('//option[@value="6" and @data-cents="40000000" and @data-maximum="2"]')->length);
        test_assert_same(1, $catalog->query('//option[@value="7" and @data-cents="933" and @data-maximum="0"]')->length);
        test_assert_same(1, $catalog->query('//*[@id="plan-1"]//a[@href="/trials/1"]')->length);
    },
    'comparing free, trial and pilot plans keeps approval and ordering separate' => static function () use ($renderPlanCatalog): void {
        $base = ['service_type' => 'website_hosting', 'product_name' => 'Hosting', 'currency' => 'USD',
            'storage_gb' => 5, 'builder_enabled' => 1];
        $free = ['price_monthly' => '0.00', 'free_website_signup' => 1] + $base;
        $catalog = $renderPlanCatalog([
            ['id' => 1, 'name' => 'Pending'] + $free,
            ['id' => 2, 'name' => 'Available'] + $free,
            ['id' => 3, 'name' => 'Started'] + $free,
            ['id' => 4, 'name' => 'Studio', 'price_monthly' => '15.05'] + $base,
            ['id' => 5, 'name' => 'Pilot', 'price_monthly' => '12.50', 'builder_enabled' => 0, 'raw_hosting_pilot' => 1] + $base,
        ], null, [
            2 => ['started' => false, 'service_id' => null],
            3 => ['started' => true, 'service_id' => 91],
        ], ['plans' => [4, 5]]);
        foreach ([1 => 'Approval required', 2 => 'Approved for your account', 3 => 'Approval used'] as $id => $status) {
            $facts = $catalog->evaluate('normalize-space(//*[@id="plan-' . $id . '-facts"])');
            test_assert_true(str_contains($facts, 'Free ' . $status));
            test_assert_true(!str_contains($facts, '/ month'));
        }
        test_assert_same(0, $catalog->query('//article[@id="plan-1" or @id="plan-3"]//form')->length);
        test_assert_same(1, $catalog->query('//article[@id="plan-3"]//a[@href="/services/91#website"]')->length);
        test_assert_same(1, $catalog->query('//form[@action="/orders/free-website"]')->length);
        test_assert_same('2', $catalog->evaluate('string(//form[@action="/orders/free-website"]//input[@name="plan_id"]/@value)'));
        test_assert_same(2, $catalog->query('//form[@action="/orders"]')->length);
        test_assert_same(1, $catalog->query('//a[starts-with(@href, "/trials/")]')->length);
        test_assert_same(1, $catalog->query('//article[@id="plan-4"]//a[@href="/trials/4" and not(ancestor::details)]')->length);
        test_assert_true(str_contains($catalog->evaluate('normalize-space(//*[@id="plan-5-facts"])'), '$12.50 / month Storage 5 GB Visual Builder Not included'));
        $terms = $catalog->evaluate('normalize-space(//*[@id="plan-5-order-help"])');
        test_assert_true(str_contains($terms, 'Pay $12.50 up front.'));
        test_assert_true(str_contains($terms, 'Your full month starts when we verify your site is usable.'));
        test_assert_true(str_contains($terms, 'Under $0.50 is free and never carries over.'));
        test_assert_true(str_contains($terms, 'At $0.50 or more, you pay the exact prorated amount.'));
        test_assert_true(str_contains($terms, '$12.50 is due on the first of each month.'));
        test_assert_same(2, $catalog->query('//article[(@id="plan-4" or @id="plan-5") and contains(., "Partial month.")]')->length);
        test_assert_same(0, $catalog->query('//article[@id!="plan-4" and @id!="plan-5" and contains(., "Partial month.")]')->length);
    },
    'flat email billing and unavailable inbox rates have distinct setup guidance' => static function (): void {
        $email_parent_services = [['id' => 18, 'name' => 'Live website', 'plan_name' => 'Starter']];
        $base = ['product_name' => 'Mail', 'service_type' => 'email_service', 'currency' => 'USD',
            'price_monthly' => '12.00', 'storage_gb' => 10, 'email_accounts' => 6];
        $plans = [
            ['id' => 7, 'name' => 'Fixed'] + $base,
            ['id' => 8, 'name' => 'Team', 'billing_model' => 'email_per_inbox_month', 'billing_unit_amount' => null] + $base,
        ];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/catalog.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_true(str_contains($html, 'invoice for the flat monthly rate'));
        test_assert_true(!str_contains($html, 'Up to 0 inboxes'));
        test_assert_true(!str_contains($html, 'name="inbox_quantity"'));
        test_assert_true(str_contains($html, 'aria-describedby="plan-7-help" required'));
        test_assert_true(str_contains($html, 'aria-describedby="plan-8-help" disabled'));
        test_assert_true(str_contains($html, 'aria-describedby="plan-8-order-help" disabled'));
    },
    'domain cards show one price snapshot and a visible extension even with a generic plan name' => static function () use ($renderPlanCatalog): void {
        $plan = ['id' => 17, 'name' => 'Studio', 'product_name' => 'Domain', 'service_type' => 'domain_service',
            'price_monthly' => '0.00', 'currency' => 'USD', 'billing_unit_amount' => '16.50', 'billing_model' => 'domain_annual'];
        $offers = [17 => ['plan' => 17, 'suffix' => 'com', 'registration' => '19.50', 'renewal' => '27.00']];
        $catalog = $renderPlanCatalog([$plan], domainOffers: $offers);
        test_assert_same('First year $19.50 USD Annual renewal $27.00 USD', $catalog->evaluate('normalize-space(//article//dl)'));
        test_assert_same('Find a domain ending in .com', $catalog->evaluate('string(//article//a[@href="/domains?ending=com"])'));
        test_assert_true(!str_contains($catalog->evaluate('string(//article)'), '$16.50'));
        $held = $renderPlanCatalog([$plan]);
        test_assert_true(str_contains($held->evaluate('string(//article)'), 'Catalog reference only'));
        test_assert_same(0, $held->query('//article//form|//article//a[starts-with(@href,"/domains")]')->length);
        test_assert_same(0, $held->query('//a[@href="/catalog#catalog-domain_service"]')->length);
        foreach ([['currency' => 'EUR'], ['billing_unit_amount' => '0.00'], ['billing_unit_amount' => '5.678']] as $invalid) {
            test_assert_true(!str_contains($renderPlanCatalog([$invalid + $plan])->evaluate('string(//article)'), '$'));
        }
    },
    'an unavailable domain price does not block independent inbox pricing or expose an old offer' => static function () use ($renderPlanCatalog): void {
        $plans = [
            ['id' => 20, 'name' => 'Domain', 'product_name' => 'Domain', 'service_type' => 'domain_service',
                'price_monthly' => '0.00', 'currency' => 'USD', 'billing_unit_amount' => '19.00', 'billing_model' => 'domain_annual'],
            ['id' => 21, 'name' => 'Team Mail', 'product_name' => 'Email', 'service_type' => 'email_service',
                'price_monthly' => '0.00', 'currency' => 'USD', 'billing_unit_amount' => '1.00',
                'billing_model' => 'email_per_inbox_month', 'email_accounts' => 10],
        ];
        $catalog = $renderPlanCatalog($plans, domainPricesUnavailable: true);
        test_assert_same(1, $catalog->query('//a[@href="/catalog#catalog-domain_service"]')->length);
        test_assert_true(!str_contains($catalog->evaluate('string(//article[@id="plan-20"])'), '$'));
        test_assert_true(str_contains($catalog->evaluate('string(//article[@id="plan-21"])'), '$1.00'));
    },
    'catalog shows per-inbox pricing and explicit seat quantity, and avoids generic domain checkout' => static function (): void {
        $email_parent_services = [['id' => 12, 'name' => 'Fixture hosting', 'plan_name' => 'Eligible plan']];
        $plans = [
            ['id' => 18, 'name' => 'Team Mail', 'product_name' => 'Business email', 'service_type' => 'email_service',
                'price_monthly' => 4, 'billing_unit_amount' => '3.25', 'billing_model' => 'email_per_inbox_month', 'currency' => 'USD',
                'storage_gb' => 10, 'email_accounts' => 6],
            ['id' => 19, 'name' => 'Annual Domain', 'product_name' => 'Domain', 'service_type' => 'domain_service',
                'price_monthly' => 4, 'billing_unit_amount' => '24.00', 'billing_model' => 'domain_annual'],
            ['id' => 20, 'name' => 'Old Domain', 'product_name' => 'Domain', 'service_type' => 'domain_service',
                'price_monthly' => 4, 'billing_unit_amount' => null, 'billing_model' => null],
        ];
        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/catalog.php';
        $html = (string) ob_get_clean();
        test_assert_true(str_contains($html, '3.25<span'));
        test_assert_true(str_contains($html, 'per inbox / month'));
        test_assert_same(1, substr_count($html, 'data-inbox-unit-cents="325"'));
        test_assert_same(1, substr_count($html, 'data-inbox-monthly-estimate'));
        test_assert_same(1, substr_count($html, '/assets/catalog-inbox-estimate.js?v=2'));
        test_assert_true(str_contains($html, 'data-inbox-selected-parent aria-hidden="true" hidden'));
        test_assert_true(str_contains($html, 'Initially selected: Fixture hosting / Eligible plan. This is your only active hosting service.'));
        test_assert_true(str_contains($html, 'for="plan-18-inboxes">Number of inboxes'));
        test_assert_true(str_contains($html, 'name="inbox_quantity" min="1" max="6" step="1"'));
        test_assert_true(str_contains($html, '24.00<span'));
        test_assert_true(str_contains($html, ' / year'));
        test_assert_true(str_contains($html, 'Standalone checkout isn’t available here.'));
        test_assert_same(1, substr_count($html, 'method="post" action="/orders"'));
        test_assert_same(1, preg_match('/name="purchase_request_key" value="[a-f0-9]{32}"/', $html));
        test_assert_true(!str_contains($html, 'name="plan_id" value="19"'));
        test_assert_true(!str_contains($html, 'name="plan_id" value="20"'));
    },
    'email catalog retains an eligible older website without silently choosing for a multi-site customer' => static function (): void {
        $render = static function (array $email_parent_services, mixed $email_website_hint = null): string {
            $plans = [['id' => 18, 'name' => 'Team Mail', 'product_name' => 'Business email', 'service_type' => 'email_service',
                'price_monthly' => '4.00', 'storage_gb' => 10, 'email_accounts' => 6]];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/catalog.php';
            return (string) ob_get_clean();
        };
        $parents = [['id' => 42, 'name' => 'New website', 'plan_name' => 'Hosting'],
            ['id' => 12, 'name' => 'Older <website>', 'plan_name' => 'Hosting']];
        $linked = $render($parents, '12');
        test_assert_true(str_contains($linked, '<option value="12" selected>'));
        test_assert_true(str_contains($linked, 'Initially selected: Older &lt;website&gt;.'));
        test_assert_true(str_contains($linked, '<option value="42">'));
        foreach ([null, '999', ['12']] as $hint) {
            $view = $render($parents, $hint);
            test_assert_true(str_contains($view, '<option value="" selected>Choose a website'));
            test_assert_true(!str_contains($view, '<option value="42" selected>'));
            test_assert_true(preg_match('/<select[^>]+name="parent_service_id"[^>]+required/', $view) === 1);
        }
        test_assert_true(str_contains($render([$parents[1]]), '<option value="12" selected>'));
        test_assert_true(str_contains($render([$parents[1]], '999'), 'That website is not available'));
        test_assert_true(str_contains($render([$parents[1]], '999'), '<option value="" selected>Choose a website'));
    },
    'email estimate respects the exact invoice ceiling and invalid price settings' => static function (): void {
        $email_parent_services = [['id' => 12, 'name' => 'Fixture hosting', 'plan_name' => 'Eligible plan']];
        $base = ['name' => 'Mail', 'product_name' => 'Business email', 'service_type' => 'email_service',
            'price_monthly' => '0.00', 'billing_model' => 'email_per_inbox_month', 'currency' => 'USD',
            'storage_gb' => 10, 'email_accounts' => 50];
        $plans = [
            array_replace($base, ['id' => 31, 'billing_unit_amount' => '500000.00']),
            array_replace($base, ['id' => 32, 'billing_unit_amount' => '0.00']),
            array_replace($base, ['id' => 33, 'billing_unit_amount' => '4.17', 'currency' => 'CAD']),
        ];
        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/catalog.php';
        $html = (string) ob_get_clean();
        test_assert_same(1, substr_count($html, 'data-inbox-unit-cents="50000000"'));
        test_assert_same(1, substr_count($html, 'name="inbox_quantity" min="1" max="1" step="1"'));
        test_assert_same(2, substr_count($html, 'This email plan can’t be ordered right now.'));
    },
];
