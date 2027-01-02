<?php
declare(strict_types=1);

use App\View\SubscriptionRateSummary;

function saved_rate_row(int $service, array $changes = []): array
{
    return $changes + [
        'service_id' => $service, 'status' => 'active', 'service_status' => 'active',
        'billing_interval' => 'month', 'interval_count' => '1', 'currency' => 'USD',
        'current_amount' => '19.00', 'price_monthly' => '987.65',
    ];
}

return [
    'saved rates keep exact billing cycles and count each purchased inbox once' => static function (): void {
        $inboxes = saved_rate_row(2, [
            'billing_model'=>'email_per_inbox_month', 'billing_unit_amount'=>'4.17',
            'billing_quantity'=>3, 'current_amount'=>'12.51', 'service_name'=>'Studio email',
            'service_type'=>'email_service', 'purchased_mailbox_slots'=>'3',
        ]);
        foreach ([['purchased_mailbox_slots'=>2], ['purchased_mailbox_slots'=>null],
                  ['purchased_mailbox_slots'=>'03'], ['service_type'=>'website_hosting']] as $changed) {
            test_assert_same(null, SubscriptionRateSummary::rate($changed + $inboxes));
            test_assert_same(null, SubscriptionRateSummary::groups([saved_rate_row(1), $changed + $inboxes]));
        }
        test_assert_same(null, SubscriptionRateSummary::rate(saved_rate_row(1, ['purchased_mailbox_slots'=>1])));
        $groups = SubscriptionRateSummary::groups([
            saved_rate_row(1), $inboxes, saved_rate_row(3, ['billing_interval'=>'year']),
            saved_rate_row(4, ['interval_count'=>12]), saved_rate_row(5, ['interval_count'=>2]),
            saved_rate_row(6, ['status'=>'cancelled']), saved_rate_row(7, ['status'=>'pending_activation']),
        ]);
        test_assert_same(['each month', 'each year', 'every 2 months', 'every 12 months'], array_column($groups, 'cycle'));
        test_assert_same(['31.51', '19.00', '19.00', '19.00'], array_column($groups, 'total'));
        test_assert_same([1,2], array_column($groups[0]['entries'], 'service'));
        test_assert_same(['service'=>2, 'name'=>'Studio email', 'total'=>'12.51', 'inboxes'=>3], $groups[0]['entries'][1]);
        test_assert_same([], SubscriptionRateSummary::groups([saved_rate_row(6, ['status'=>'cancelled'])]));
    },
    'active totals refuse partial or duplicate terms without guessing from catalog rates' => static function (): void {
        foreach ([
            ['service_id'=>1], ['service_id'=>'02'], ['currency'=>'EUR'], ['current_amount'=>null],
            ['interval_count'=>'02'], ['current_amount'=>'19.001'], ['billing_interval'=>'week'],
            ['billing_model'=>'email_per_inbox_month','billing_unit_amount'=>'4.17','billing_quantity'=>3],
            ['billing_model'=>'builder_month_from_ready','billing_unit_amount'=>'19.99','billing_quantity'=>1],
            ['service_status'=>'terminated'],
        ] as $changes) {
            test_assert_same(null, SubscriptionRateSummary::groups([saved_rate_row(1), saved_rate_row(2, $changes)]));
        }
    },
    'Builder stored prices and saved partial-month invoices remain separate' => static function (): void {
        $builder = saved_rate_row(10, [
            'billing_model'=>'builder_month_from_ready', 'billing_unit_amount'=>'19.00', 'billing_quantity'=>1,
            'last_invoice_total'=>'0.50', 'service_status'=>'suspended',
        ]);
        $other = saved_rate_row(11, ['current_amount'=>'12.99']);
        $rates = SubscriptionRateSummary::groups([$builder,$other]);
        test_assert_same('31.99', $rates[0]['total']);
        test_assert_same('19.00', $rates[0]['entries'][0]['total']);
    },
];
