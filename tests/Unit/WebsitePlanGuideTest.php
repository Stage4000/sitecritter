<?php
declare(strict_types=1);

use App\Services\CatalogService;
use App\View\WebsitePlanGuide;

return [
    'First visit offers only website types visible to the current customer' => static function (): void {
        $catalog = new class extends CatalogService {
            /** @var list<array<string,mixed>> */
            public array $visible = [];
            public bool $unavailable = false;
            public function __construct() {}
            public function listPlans(?int $customerId = null): array
            {
                test_assert_same(42, $customerId);
                if ($this->unavailable) { throw new PDOException('No optional plan lookup'); }
                return $this->visible;
            }
        };
        $render = static function (WebsitePlanGuide $websiteGuide, string $filter = '', string $invoiceFilterInput = ''): string {
            $services = $invoices = $subscriptions = $notifications = [];
            $serviceSearch = $filter;
            $inCustomerSupport = false;
            $dashboard_onboarding = [
                'title' => 'Choose or pay for a plan',
                'description' => 'Start with a plan',
                'action_label' => 'Browse plans',
                'action_url' => '/catalog',
            ];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $website = ['service_type' => 'website_hosting'];
        $builder = $website + ['builder_enabled' => '1'];
        $hosting = $website + ['builder_enabled' => 0];
        $email = ['service_type' => 'email_service'];
        foreach ([
            [[], false, false, false],
            [[$email, $website, $website + ['builder_enabled' => 'invalid']], false, false, true],
            [[$builder], true, false, false],
            [[$hosting], false, true, false],
            [[$builder, $hosting, $email], true, true, true],
        ] as [$plans, $build, $existing, $mail]) {
            $catalog->visible = $plans;
            $guide = WebsitePlanGuide::forCustomer($catalog, 42);
            test_assert_same([$build, $existing, $mail], [$guide->builder, $guide->existing, $guide->email]);
            test_assert_same(false, $guide->readFailed);
            $html = $render($guide);
            test_assert_same(false, str_contains($html, 'We couldn’t check website plans'));
            $offered = $build || $existing;
            test_assert_same($offered, str_contains($html, 'Start your website'));
            test_assert_same($build, str_contains($html, 'With Builder'));
            test_assert_same($existing, str_contains($html, 'Already have site files?'));
            test_assert_same($mail && $offered, str_contains($html, 'compatible email options'));
            test_assert_same(!$offered, str_contains($html, 'Your account is ready'));
            test_assert_same($offered, str_contains($html, 'Browse plans'));
            foreach (['websites', 'domains', 'email', 'invoices', 'subscriptions'] as $id) {
                test_assert_same(1, substr_count($html, 'id="' . $id . '"'));
            }
        }
        $catalog->unavailable = true;
        $closed = WebsitePlanGuide::forCustomer($catalog, 42);
        test_assert_same(false, $closed->hasWebsite());
        test_assert_same(true, $closed->readFailed);
        test_assert_true(str_contains($render($closed), 'We couldn’t check website plans'));
        test_assert_same(false, str_contains($render($closed), 'Website plans aren’t available'));
        test_assert_true(str_contains($render($closed), 'href="/account"'));
        foreach ([$render($closed, 'another site'), $render($closed, '', 'unpaid')] as $filtered) {
            test_assert_true(str_contains($filtered, 'No website hosting yet.'));
            test_assert_true(str_contains($filtered, 'No email services yet.'));
            foreach (['Choose or pay for a plan', 'Choose a hosting plan', 'Add business email from Plans', 'Browse business email plans'] as $offer) {
                test_assert_same(false, str_contains($filtered, $offer));
            }
        }
    },
];
