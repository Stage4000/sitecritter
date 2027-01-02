<?php

declare(strict_types=1);

use App\Services\BuilderWorkspaceOrder;
use App\Services\RecurringPrice;
use App\View\DashboardOrderProgress;
use App\View\InitialOrderTerms;

$service = [
    'id'=>15, 'customer_id'=>2, 'name'=>'Shop', 'service_type'=>'website_hosting', 'status'=>'awaiting_payment',
];
$invoice = [
    'id'=>32, 'customer_id'=>2, 'order_type'=>'initial', 'status'=>'unpaid', 'currency'=>'USD',
    'billed_service_id'=>'15', 'billed_service_status'=>'awaiting_payment', 'billed_service_name'=>'Shop', 'total_amount'=>'12.00',
];
$subscription = [
    'customer_id'=>'2', 'service_id'=>15, 'status'=>'pending_activation', 'service_status'=>'awaiting_payment',
    'billing_interval'=>'month', 'interval_count'=>'1', 'billing_model'=>BuilderWorkspaceOrder::MODEL,
    'billing_quantity'=>1, 'currency'=>'USD', 'billing_unit_amount'=>'12.00', 'current_amount'=>'12.00',
];

return [
    'Initial terms require one pending contract and one initial invoice for that owner and service' =>
    static function () use ($service, $invoice, $subscription): void {
        $index = DashboardOrderProgress::serviceIndex([$service]);
        $renewal = ['id'=>33, 'order_type'=>'renewal'] + $invoice;
        $terms = InitialOrderTerms::forInvoices([$invoice, $renewal], $index, [$subscription]);
        test_assert_same([32], array_keys($terms));
        test_assert_same('12.00', $terms[32]->monthly);
        test_assert_same(0, $terms[32]->inboxes);
        $credited = ['total_amount'=>'10.00', 'verified_monthly_amount'=>'12.00'] + $invoice;
        test_assert_same('12.00', InitialOrderTerms::forInvoices([$credited], $index, [$subscription])[32]->monthly);
        test_assert_same([], InitialOrderTerms::forInvoices([['subscription_terms_review'=>true] + $credited], $index, [$subscription]));
        test_assert_same([], InitialOrderTerms::forInvoices([$credited], $index,
            [['billing_unit_amount'=>'14.00', 'current_amount'=>'14.00'] + $subscription]));
        foreach ([['id'=>33], ['id'=>33, 'status'=>'waived']] as $changes) {
            test_assert_same([], InitialOrderTerms::forInvoices([$invoice, $changes + $invoice], $index, [$subscription]));
        }
        test_assert_same([], InitialOrderTerms::forInvoices([$invoice], $index, [$subscription, $subscription]));
        test_assert_same([], InitialOrderTerms::forInvoices([$invoice], DashboardOrderProgress::serviceIndex([$service, $service]), [$subscription]));
        foreach ([['customer_id'=>1], ['status'=>'paid'], ['billed_service_id'=>16], ['total_amount'=>'12.01'],
            ['currency'=>'CAD'], ['billed_service_status'=>'suspended'], ['billed_service_name'=>'Other']] as $change) {
            test_assert_same([], InitialOrderTerms::forInvoices([$change + $invoice], $index, [$subscription]));
        }
        foreach ([['customer_id'=>1], ['status'=>'active'], ['last_invoice_id'=>29], ['billing_model'=>null],
            ['activated_at'=>'2026-01-01 00:00:00'], ['billing_unit_amount'=>'0.01'], ['billing_quantity'=>2],
            ['current_amount'=>'invalid'], ['billing_interval'=>'year'], ['interval_count'=>'1x']] as $change) {
            test_assert_same([], InitialOrderTerms::forInvoices([$invoice], $index, [$change + $subscription]));
        }
        test_assert_same([], InitialOrderTerms::forInvoices([['total_amount'=>'0.49'] + $invoice], $index,
            [['billing_unit_amount'=>'0.49', 'current_amount'=>'0.49'] + $subscription]));
    },
    'Initial email terms use the recorded seat purchase even when plan capacity changes' =>
    static function () use ($service, $invoice, $subscription): void {
        $mail = ['billing_model'=>RecurringPrice::EMAIL, 'billing_quantity'=>'4', 'billing_unit_amount'=>'3.00'] + $subscription;
        $index = DashboardOrderProgress::serviceIndex([['service_type'=>'email_service', 'email_accounts'=>12] + $service]);
        $terms = InitialOrderTerms::forInvoices([$invoice], $index, [$mail]);
        test_assert_same('12.00', $terms[32]->monthly);
        test_assert_same('3.00', $terms[32]->unit);
        test_assert_same(4, $terms[32]->inboxes);
        test_assert_same([], InitialOrderTerms::forInvoices([$invoice], $index, [['billing_quantity'=>3] + $mail]));
        test_assert_same([], InitialOrderTerms::forInvoices([$invoice], $index, [$subscription]));
    },
];
