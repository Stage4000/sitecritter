<?php

declare(strict_types=1);

use App\View\FirstHostingMonth;

return [
    'The saved Builder calendar agrees with the first receipt across the waiver threshold' => static function (): void {
        $builder = [
            'billing_model'=>'builder_month_from_ready', 'billing_quantity'=>1, 'status'=>'active', 'currency'=>'USD',
            'service_id'=>31, 'billing_status'=>'current', 'service_status'=>'active',
            'bound_last_invoice_id'=>203, 'last_invoice_id'=>'203', 'billing_interval'=>'month', 'interval_count'=>'1',
            'activated_at'=>'2028-01-31 12:00:00', 'current_period_starts_at'=>'2028-01-31 12:00:00',
            'current_period_ends_at'=>'2028-02-29 12:00:00', 'next_invoice_at'=>'2028-02-29 12:00:00',
            'price_monthly'=>'88.00',
        ];
        foreach ([['28.42', 2842, 49, true], ['29.00', 2900, 50, false]] as [$rate, $monthly, $partial, $free]) {
            $show = FirstHostingMonth::fromSubscription($builder + ['billing_unit_amount'=>$rate, 'current_amount'=>$rate]);
            $receipt = FirstHostingMonth::fromReceipt(['firstMonthCents'=>$monthly,
                'startsAt'=>'2028-01-31 12:00:00 UTC', 'endsAt'=>'2028-02-29 12:00:00 UTC']);
            foreach ([$show, $receipt] as $terms) {
                test_assert_true($terms !== null && $terms->hasPartialMonth());
                test_assert_same($free, $terms->freePartialMonth());
                test_assert_same($partial, $terms->partialCents);
                test_assert_same($monthly, $terms->monthlyCents);
                test_assert_same('2028-03-01T00:00:00+00:00', $terms->regularStart->format(DATE_ATOM));
            }
        }
        $row = $builder + ['billing_unit_amount'=>'29.00', 'current_amount'=>'29.00'];
        foreach ([
            ['billing_status'=>'overdue'], ['service_status'=>'suspended'], ['status'=>'cancelled'], ['service_id'=>0],
            ['billing_model'=>null], ['billing_model'=>'email_per_inbox_month'], ['currency'=>'CAD'], ['billing_quantity'=>2],
            ['current_amount'=>'29.01'], ['last_invoice_id'=>'204'], ['bound_last_invoice_id'=>null], ['activated_at'=>null],
            ['next_invoice_at'=>'2028-03-01 00:00:00'], ['current_period_starts_at'=>'2028-02-29 12:00:00'],
            ['activated_at'=>'2028-02-30 00:00:00', 'current_period_starts_at'=>'2028-02-30 00:00:00'],
        ] as $change) {
            test_assert_same(null, FirstHostingMonth::fromSubscription($change + $row));
        }
    },
    'First of month alignment is distinct from rounding to zero and a verified waiver replaces the estimate' => static function (): void {
        $aligned = FirstHostingMonth::fromReceipt(['firstMonthCents'=>9000,
            'startsAt'=>'2026-12-01 00:00:00 UTC', 'endsAt'=>'2027-01-01 00:00:00 UTC']);
        test_assert_true($aligned !== null && !$aligned->hasPartialMonth() && !$aligned->freePartialMonth());
        $first = ['firstMonthCents'=>9000,
            'startsAt'=>'2027-01-31 23:59:59.000001 UTC', 'endsAt'=>'2027-02-28 23:59:59.000001 UTC'];
        $seconds = FirstHostingMonth::fromReceipt($first);
        test_assert_true($seconds !== null && $seconds->hasPartialMonth() && $seconds->freePartialMonth());
        test_assert_same(0, $seconds->partialCents);
        test_assert_same('000001', $seconds->partialStart->format('u'));
        foreach ([['waiver'=>[]], ['firstMonthCents'=>null], ['firstMonthCents'=>1], ['endsAt'=>'2027-02-28 23:59:59 UTC'],
            ['startsAt'=>'2027-01-31 23:59:59.000001 PST'], ['startsAt'=>'yesterday UTC']] as $change) {
            test_assert_same(null, FirstHostingMonth::fromReceipt($change + $first));
        }
    },
];
