<?php

declare(strict_types=1);

use App\Services\CatalogService;

$website = [
    'id' => 7, 'product_name' => 'Hosting', 'name' => 'Studio', 'service_type' => 'website_hosting',
    'price_monthly' => '12.50', 'currency' => 'USD', 'builder_enabled' => 1, 'storage_gb' => 15,
];

$catalog = static fn (array $plans) => new class($plans) extends CatalogService {
    public int $reads = 0;

    public function __construct(public array $plans) {}

    public function listPlans(?int $customerId = null): array
    {
        test_assert_same(null, $customerId);
        ++$this->reads;
        return $this->plans;
    }
};

$render = static function (string $template, string $signup_plan_id, ?array $signup_plan): string {
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/views/auth/partials/plan-choice.php';
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
};

return [
    'signup reads one public snapshot per valid hint and reflects price and availability changes' => static function () use ($catalog, $website, $render): void {
        $service = $catalog([$website, ['id' => 42, 'price_monthly' => '24.99', 'builder_enabled' => 0] + $website]);
        foreach (['07', '7?other', ['7'], 7] as $bad) {
            test_assert_same(null, $service->signupWebsitePlan($bad));
        }
        test_assert_same(0, $service->reads);
        $choice = $service->signupWebsitePlan('7');
        test_assert_same(1, $service->reads);
        test_assert_same('12.50', $choice['selected']['price']);
        test_assert_same(15, $choice['selected']['storage']);
        test_assert_same(true, $choice['selected']['builder']);
        test_assert_same([42], array_column($choice['alternatives'], 'id'));
        test_assert_same(false, $choice['alternatives'][0]['builder']);

        $service->plans[0]['price_monthly'] = '19.25';
        $html = $render('auth/login', '7', $service->signupWebsitePlan('7'));
        test_assert_true(str_contains($html, '$19.25') && !str_contains($html, '$12.50'));
        unset($service->plans[0]);
        $html = $render('auth/register', '7', $service->signupWebsitePlan('7'));
        test_assert_true(str_contains($html, 'That plan can’t be confirmed right now.') && !str_contains($html, '$19.25'));
        test_assert_true(str_contains($html, 'href="/register?plan=42"'));
        test_assert_same(3, $service->reads);
    },
    'non-public and invalid offers expose the same guidance as unknown plan hints' => static function () use ($catalog, $website, $render): void {
        $private = ['name' => 'Confidential', 'price_monthly' => '5.50'] + $website;
        $service = $catalog([
            $website,
            ['id' => 10, 'price_monthly' => '0.00', 'free_website_signup' => 1] + $private,
            ['id' => 11, 'raw_hosting_pilot' => 1] + $private,
            ['id' => 12, 'currency' => 'EUR'] + $private,
            ['id' => 13, 'price_monthly' => '5.501'] + $private,
            ['id' => 14, 'billing_model' => 'annual'] + $private,
            ['id' => 15, 'service_type' => 'email_service'] + $private,
        ]);
        $unknown = $service->signupWebsitePlan('9999');
        test_assert_same(null, $unknown['selected']);
        test_assert_same([7], array_column($unknown['alternatives'], 'id'));
        foreach (range(10, 15) as $id) {
            test_assert_same($unknown, $service->signupWebsitePlan((string) $id));
        }
        $html = $render('auth/login', '10', $unknown);
        test_assert_true(str_contains($html, 'Free website plans require account approval.'));
        foreach (['Confidential', '$0.00', '$5.50', '?plan=10', 'data-offer="10"'] as $privateValue) {
            test_assert_true(!str_contains($html, $privateValue));
        }
    },
    'account entry compares decimal-only offers using the displayed monthly rates' => static function () use ($render): void {
        $base = ['product' => 'Hosting', 'storage' => 10, 'builder' => true];
        $choice = [
            'selected' => ['id' => 22, 'name' => 'Starter', 'price' => '12.00'] + $base,
            'alternatives' => [['id' => 23, 'name' => 'Plus', 'price' => '12.01'] + $base],
            'approval' => false,
        ];
        foreach (['login', 'register'] as $route) {
            $html = $render('auth/' . $route, '22', $choice);
            preg_match_all('~data-monthly="([0-9]+)"~', $html, $matches);
            test_assert_same(['1200', '1201'], $matches[1]);
            test_assert_true(str_contains($html, '$12.00') && str_contains($html, '$12.01'));
        }
    },
    'signup alternatives are bounded escaped links on the same account route' => static function () use ($catalog, $website, $render): void {
        $plans = [$website];
        foreach (range(20, 26) as $id) {
            $plans[] = ['id' => $id, 'name' => '<script>Example</script>', 'product_name' => 'A & B'] + $website;
        }
        $service = $catalog($plans);
        foreach (['login', 'register'] as $route) {
            $html = $render('auth/' . $route, '7', $service->signupWebsitePlan('7'));
            test_assert_same(3, substr_count($html, 'href="/' . $route . '?plan='));
            test_assert_same(8, substr_count($html, 'data-offer="'));
            test_assert_same(8, substr_count($html, 'data-monthly="1250"'));
            test_assert_true(str_contains($html, '<template data-other-offers>'));
            test_assert_true(str_contains($html, 'data-offer="26"'));
            test_assert_true(!str_contains($html, '?plan=26"'));
            test_assert_true(str_contains($html, 'href="/#website-plans"'));
            // Count the plan links, excluding controls in inert layout templates.
            test_assert_same(4, preg_match_all(
                '~<a class="plan-(?:option|all)"[^>]*target="_blank" rel="noopener noreferrer"~',
                $html
            ));
            test_assert_true(str_contains($html, 'A &amp; B') && str_contains($html, '&lt;script&gt;Example&lt;/script&gt;'));
            test_assert_true(!str_contains($html, '<script>Example</script>'));
        }
    },
    'empty and unavailable catalogs leave account entry open without a phantom chooser' => static function () use ($catalog, $render): void {
        foreach ([null, $catalog([])->signupWebsitePlan('7')] as $choice) {
            $html = $render('auth/register', '7', $choice);
            test_assert_true(str_contains($html, 'That plan can’t be confirmed right now.'));
            test_assert_true(!str_contains($html, '<details>') && !str_contains($html, '<script>'));
            test_assert_true(!str_contains($html, 'data-plan-compare'));
        }
    },
];
