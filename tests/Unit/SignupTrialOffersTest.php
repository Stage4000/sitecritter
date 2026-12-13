<?php
declare(strict_types=1);

use App\Services\SignupTrialOffers;

return [
    'trial offers accept only explicit whole-day bounds' => static function (): void {
        foreach ([1, '1', 90, '90', '14'] as $days) test_assert_same((int) $days, SignupTrialOffers::days($days));
        foreach ([0, '0', 91, '91', '-1', '1.0', '01', ' 14', '14 ', true, null, [], '1e1'] as $days) {
            test_assert_throws(fn () => SignupTrialOffers::days($days), RuntimeException::class);
        }
    },
    'trial eligibility matches current paid website USD monthly terms' => static function (): void {
        $plan = ['id'=>1,'name'=>'Paid','product_name'=>'Website','service_type'=>'website_hosting','plan_active'=>1,
            'product_active'=>'1','free_website_signup'=>0,'price_monthly'=>'19.00','currency'=>'USD','billing_model'=>null,'billing_unit_amount'=>null];
        test_assert_true(SignupTrialOffers::eligible($plan));
        foreach ([['service_type'=>'email_service'],['service_type'=>'domain_service'],['plan_active'=>0],['product_active'=>0],
            ['free_website_signup'=>1],['price_monthly'=>'0.00'],['price_monthly'=>'-1'],['currency'=>'EUR'],
            ['billing_model'=>'domain_annual'],['billing_unit_amount'=>'19.00'],['price_monthly'=>'bad']] as $change) {
            test_assert_true(!SignupTrialOffers::eligible(array_replace($plan, $change)), json_encode($change));
        }
    },
    'trial offer configuration view discloses preparatory scope and escapes catalog labels' => static function (): void {
        $offers = [['id'=>1,'product_name'=>'<Website>','name'=>'Monthly & paid','price_monthly'=>'19.00','currency'=>'USD',
            'enabled'=>false,'revision'=>0,'eligible'=>true,'trial_days'=>14],
            ['id'=>2,'product_name'=>'Old','name'=>'Inactive','price_monthly'=>'0.00','currency'=>'USD',
            'enabled'=>true,'revision'=>3,'eligible'=>false,'trial_days'=>90]];
        ob_start();require dirname(__DIR__,2).'/views/admin/trial-offers.php';$html=(string)ob_get_clean();
        test_assert_true(str_contains($html,'&lt;Website&gt; / Monthly &amp; paid'));
        test_assert_true(str_contains($html,'does not enroll a customer or activate trial signup'));
        test_assert_true(str_contains($html,'clearly accepted terms'));
        test_assert_same(2,substr_count($html,'name="revision"'));
        test_assert_true(!str_contains($html, 'Revision 0'));
        test_assert_true(str_contains($html, 'Revision 3'));
        test_assert_true(str_contains($html,'min="1" max="90" step="1"'));
        test_assert_true(str_contains($html,'Its offer cannot be enabled'));
        test_assert_same(1, substr_count($html, 'name="enabled"'));
        $retired = explode('action="/admin/trial-offers/2"', $html, 2)[1];
        test_assert_true(str_contains($retired, 'name="revision" value="3"'));
        test_assert_true(str_contains($retired, 'type="hidden" name="trial_days" value="90"'));
        test_assert_true(!str_contains($retired, 'name="enabled"'));
        test_assert_true(str_contains($retired, '>Disable this offer</button>'));
    },
];
