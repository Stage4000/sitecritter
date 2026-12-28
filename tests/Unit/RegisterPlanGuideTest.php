<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AuthController;
use App\Http\Request;
use App\Http\Response;
use App\Services\CatalogService;

$publicPlan = [
    'id' => 22, 'product_name' => 'Website hosting', 'name' => 'Starter', 'service_type' => 'website_hosting',
    'price_monthly' => '12.00', 'currency' => 'USD', 'builder_enabled' => 1, 'storage_gb' => 10,
];
$guideCatalog = static fn (?array $offers) => new class($offers) extends CatalogService {
    public array $reads = [];
    public function __construct(public ?array $offers) {}
    public function listPlans(?int $customerId = null): array
    {
        $this->reads[] = $customerId;
        return $this->offers ?? throw new RuntimeException('Private catalog error');
    }
};

$entry = static function (CatalogService $catalog, array $query = [], string $path = '/register'): string {
    $app = new class($catalog) extends Application {
        public function __construct(private CatalogService $publicCatalog)
        {
            parent::__construct(['name' => 'SiteCritter', 'paths' => ['views' => dirname(__DIR__, 2) . '/views']]);
        }
        public function catalog(): CatalogService { return $this->publicCatalog; }
    };
    $saved = $_SESSION ?? [];
    $_SESSION = ['_csrf_token' => 'synthetic-signup-csrf'];
    try {
        $controller = new AuthController($app);
        $request = new Request('GET', $path, $query, [], '', []);
        $response = $path === '/register' ? $controller->showRegister($request) : $controller->showLogin($request);
        return (new ReflectionProperty(Response::class, 'body'))->getValue($response);
    } finally {
        $_SESSION = $saved;
    }
};

return [
    'Direct registration presents one current public snapshot without accepting a price or selecting a plan' =>
    static function () use ($entry, $guideCatalog, $publicPlan): void {
        $catalog = $guideCatalog([
            ['id' => 8, 'name' => '<em>Studio</em>', 'product_name' => 'A & B', 'price_monthly' => '24.99'] + $publicPlan,
            ['id' => 9, 'price_monthly' => '12.00', 'builder_enabled' => 0] + $publicPlan,
            $publicPlan,
        ]);
        $html = $entry($catalog, ['plan' => '022', 'price' => '0.01']);
        test_assert_same([null], $catalog->reads);
        test_assert_true(str_contains($html, 'From $12.00 USD / month'));
        test_assert_same(1, substr_count($html, 'Up to $12.00'));
        test_assert_true(str_contains($html, '&lt;em&gt;Studio&lt;/em&gt;') && str_contains($html, 'A &amp; B'));
        test_assert_same(3, preg_match_all('~<a class="guide-offer" href="/register\?plan=\d+" target="_blank" rel="noopener noreferrer"~', $html));
        foreach (['<em>Studio</em>', 'name="plan"', '$0.01', 'plan=022', '/login?plan='] as $text) {
            test_assert_true(!str_contains($html, $text));
        }
        $catalog->offers = [['price_monthly' => '19.25', 'storage_gb' => 0] + $publicPlan];
        $html = $entry($catalog);
        test_assert_true(str_contains($html, '$19.25 USD / month'));
        test_assert_true(!str_contains($html, '$12.00') && !str_contains($html, '0 GB storage'));
        test_assert_true(!str_contains($html, 'name="guide-type"') && !str_contains($html, 'Monthly budget'));
    },
    'Direct registration with private or invalid offers has no preview or implicit choice' =>
    static function () use ($entry, $guideCatalog, $publicPlan): void {
        $private = ['name' => 'Private plan'] + $publicPlan;
        $catalog = $guideCatalog([
            ['id' => 31, 'raw_hosting_pilot' => 1] + $private,
            ['id' => 32, 'price_monthly' => '0.00', 'free_website_signup' => 1] + $private,
            ['id' => 33, 'service_type' => 'email_service'] + $private,
            ['id' => 34, 'service_type' => 'domain_service'] + $private,
            ['id' => 35, 'currency' => 'EUR'] + $private,
            ['id' => 36, 'billing_model' => 'annual'] + $private,
            ['id' => 37, 'price_monthly' => '1.234'] + $private,
        ]);
        $html = $entry($catalog);
        test_assert_true(str_contains($html, 'Free website plans require account approval.'));
        foreach (['Private plan', '$0.00', 'guide-trigger', 'name="plan"', '?plan='] as $text) {
            test_assert_true(!str_contains($html, $text));
        }
    },
    'Missing rates keep native signup available and ordinary login never queries the catalog' =>
    static function () use ($entry, $guideCatalog, $publicPlan): void {
        foreach ([null, []] as $plans) {
            $html = $entry($guideCatalog($plans));
            test_assert_true(str_contains($html, 'Website plans are unavailable right now.'));
            test_assert_true(str_contains($html, 'method="post" action="/register"'));
            test_assert_true(!str_contains($html, 'Private catalog error') && !str_contains($html, 'guide-trigger'));
        }
        $catalog = $guideCatalog([$publicPlan]);
        test_assert_true(!str_contains($entry($catalog, [], '/login'), 'guide-trigger'));
        test_assert_same([], $catalog->reads);
        $chosen = $entry($catalog, ['plan' => '22']);
        test_assert_same([null], $catalog->reads);
        test_assert_true(!str_contains($chosen, 'guide-trigger') && str_contains($chosen, 'name="plan" value="22"'));
    },
];
