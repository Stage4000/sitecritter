<?php
declare(strict_types=1);

use App\View\AdminSubscriptionReview;

return [
    'Staff quote only the saved monthly inbox allowance, never a partial or repriced contract' => static function (): void {
        $mail = [
            'service_type'=>'email_service', 'billing_model'=>'email_per_inbox_month', 'billing_interval'=>'month',
            'interval_count'=>1, 'current_amount'=>'12.51', 'billing_unit_amount'=>'4.17', 'billing_quantity'=>'3',
            'purchased_mailbox_slots'=>3, 'currency'=>'USD', 'price_monthly'=>'99.00', 'email_accounts'=>100,
        ];
        test_assert_same(['amount'=>'12.51', 'unit'=>'4.17', 'inboxes'=>3, 'period'=>'per month'],
            AdminSubscriptionReview::rate($mail));
        foreach (['service_type'=>'website_hosting', 'billing_interval'=>'year', 'interval_count'=>'01',
            'current_amount'=>'12.50', 'billing_unit_amount'=>null, 'billing_quantity'=>4, 'purchased_mailbox_slots'=>2,
            'currency'=>'CAD', 'billing_model'=>null] as $key=>$value) {
            test_assert_same(null, AdminSubscriptionReview::rate([$key=>$value] + $mail), $key);
        }
    },
    'Admin rate review separates legacy intervals and Builder terms from activation dates' => static function (): void {
        $legacy = ['service_type'=>'website_hosting', 'billing_interval'=>'month', 'interval_count'=>'3',
            'current_amount'=>'16.50', 'currency'=>'USD'];
        test_assert_same('every 3 months', AdminSubscriptionReview::rate($legacy)['period']);
        $builder = ['billing_model'=>'builder_month_from_ready', 'billing_quantity'=>1,
            'billing_unit_amount'=>'16.50', 'interval_count'=>1] + $legacy;
        test_assert_same('16.50', AdminSubscriptionReview::rate($builder)['amount']);
        foreach (['service_type'=>'email_service','billing_unit_amount'=>'16.51','purchased_mailbox_slots'=>1,
            'billing_interval'=>'year','interval_count'=>2,'currency'=>'','current_amount'=>'0'] as $key=>$value) {
            test_assert_same(null, AdminSubscriptionReview::rate([$key=>$value] + $builder), $key);
        }
        test_assert_same('Check saved date', AdminSubscriptionReview::date('2027-02-29 15:00:00'));
        test_assert_same('Not recorded', AdminSubscriptionReview::date(null));
        test_assert_same('Dec 31, 2026 · 23:05 UTC', AdminSubscriptionReview::date('2027-01-01T00:05:00+01:00'));
    },
];
