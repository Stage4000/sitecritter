<?php

declare(strict_types=1);

$renderRenewalExamples = static function (array $plans): DOMXPath {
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
$builderOffer = ['product_name'=>'Hosting', 'service_type'=>'website_hosting', 'price_monthly'=>'15.00',
    'storage_gb'=>10, 'builder_enabled'=>1, 'currency'=>'USD'];

return [
    'First renewal examples use each visible rate and distinguish a waived partial from the fifty-cent boundary' =>
    static function () use ($renderRenewalExamples, $builderOffer): void {
        $page = $renderRenewalExamples([
            ['id'=>11, 'name'=>'Studio <script>'] + $builderOffer,
            ['id'=>12, 'name'=>'Essential', 'price_monthly'=>'14.84'] + $builderOffer,
            ['id'=>13, 'name'=>'Rounded', 'price_monthly'=>'14.85'] + $builderOffer,
        ]);
        $rows = '//*[@data-day="31"]/div[@class="renewal-plan"]';
        test_assert_same(3, $page->query($rows)->length);
        test_assert_same(0, $page->query($rows . '//script')->length);
        test_assert_same('Studio <script>', $page->evaluate("normalize-space(($rows)[1]/a)"));
        test_assert_same('$0.50', $page->evaluate("normalize-space(($rows)[1]//dd[../dt[contains(.,'Partial')]])"));
        test_assert_same('$0.00 $0.49 waived', $page->evaluate("normalize-space(($rows)[2]//dd[../dt[contains(.,'Partial')]])"));
        test_assert_same('$0.50', $page->evaluate("normalize-space(($rows)[3]//dd[../dt[contains(.,'Partial')]])"));
        test_assert_same(0, $page->query('//*[@data-day="1"]//dt[contains(.,"Partial")]')->length);
        test_assert_same(0, $page->query('//form//input[@name="billing-example"]')->length);
    },
    'First renewal examples work for a single plan and omit approval, pilot and unsupported offers' =>
    static function () use ($renderRenewalExamples, $builderOffer): void {
        $other = [
            ['id'=>21, 'name'=>'Pilot', 'raw_hosting_pilot'=>1, 'builder_enabled'=>0] + $builderOffer,
            ['id'=>22, 'name'=>'Approval', 'free_website_signup'=>1, 'price_monthly'=>'0.00'] + $builderOffer,
            ['id'=>23, 'name'=>'Legacy hosting', 'builder_enabled'=>0] + $builderOffer,
            ['id'=>24, 'name'=>'Other currency', 'currency'=>'EUR'] + $builderOffer,
        ];
        foreach ([[], $other] as $plans) {
            test_assert_same(0, $renderRenewalExamples($plans)->query('//details[@class="catalog-renewal"]')->length);
        }
        $single = [['id'=>11, 'name'=>'Builder'] + $builderOffer];
        foreach ([$single, array_merge($other, $single)] as $plans) {
            $page = $renderRenewalExamples($plans);
            test_assert_same(3, $page->query('//div[@class="renewal-plan"]/a')->length);
            test_assert_same(3, $page->query('//div[@class="renewal-plan"]/a[@href="#plan-11"]')->length);
        }
    },
];
