<?php

declare(strict_types=1);

use App\View\DashboardOrderProgress;

$website = [
    'id'=>15, 'service_type'=>'website_hosting', 'name'=>'Studio <north>', 'status'=>'active',
    'billing_status'=>'current', 'builder_enabled'=>1, 'website'=>['id'=>45, 'builder_enrolled'=>1],
    'product_name'=>'Studio', 'plan_name'=>'Standard',
];
$initial = [
    'id'=>204, 'order_type'=>'initial', 'status'=>'paid', 'billed_service_id'=>15,
    'billed_service_name'=>$website['name'], 'billed_service_status'=>'active',
    'paid_at'=>'2026-12-19 17:04:10', 'due_at'=>'2026-12-20 00:00:00', 'total_amount'=>'95.18', 'currency'=>'CAD',
];
$exact = ['invoice_search'=>'#204'];

return [
    'Order progress binds one exact initial invoice to its saved billed service and never chooses a nearby record' =>
    static function () use ($website, $initial, $exact): void {
        $index = DashboardOrderProgress::serviceIndex([$website, ['id'=>16] + $website]);
        $select = static fn (array $rows, array $services, array $params, array $return = []) =>
            DashboardOrderProgress::select($rows, $services, $params, $return, [], true);
        $rows = [['id'=>205, 'billed_service_id'=>16] + $initial, $initial];
        $order = $select($rows, $index, $exact);
        test_assert_same('/services/15/builder', $order?->destination);
        test_assert_same('95.18 CAD', $order?->amount);
        test_assert_same(204, $order?->number);
        test_assert_same('Dec 19, 2026 · 17:04:10', DashboardOrderProgress::dateLabel($initial['paid_at']));
        test_assert_same('2026-02-30 01:00:00', DashboardOrderProgress::dateLabel('2026-02-30 01:00:00'));

        foreach ([[], ['invoice_search'=>'204'], ['invoice_search'=>'#0204'], ['invoice_search'=>'#204 '],
            ['invoice_search'=>'#2050'], ['invoice_search'=>['#204']], ['invoice_service'=>'15'] + $exact,
            ['invoice_status'=>'paid'] + $exact, ['invoice_due_from'=>'2026-01-01'] + $exact] as $params) {
            test_assert_same(null, $select($rows, $index, $params));
        }
        foreach ([['checkout_invoice'=>'204','payment'=>'unknown'], ['checkout_invoice'=>204,'payment'=>'success'],
            ['checkout_invoice'=>['204'],'payment'=>'cancelled'], ['checkout_invoice'=>'204','payment'=>['success']],
            ['checkout_invoice'=>'204'], ['payment'=>'pending']] as $return) {
            test_assert_same(null, $select($rows, $index, [], $return));
        }
        test_assert_same(null, $select($rows, $index, $exact, ['checkout_invoice'=>'205','payment'=>'success']));
        test_assert_same(null, $select([$initial, $initial], $index, $exact));
        test_assert_same(null, $select($rows, DashboardOrderProgress::serviceIndex([$website, $website]), $exact));
        test_assert_same(null, $select($rows, [], $exact));
        foreach ([['order_type'=>'renewal'], ['status'=>'unknown'], ['currency'=>null], ['total_amount'=>'7xyz'],
            ['billed_service_name'=>'Different site'], ['billed_service_id'=>null], ['billed_service_id'=>77],
            ['billed_service_status'=>'suspended']] as $change) {
            test_assert_same(null, $select([$change + $initial], $index, $exact));
        }
    },
    'Order progress uses saved evidence before return hints and offers no Builder action on unverified access' =>
    static function () use ($website, $initial): void {
        $guide = static function (array $service, array $invoice, array $reviews = [], bool $enabled = true, string $hint = 'success')
            use ($initial, $website): ?DashboardOrderProgress {
            $service += $website;
            $invoice += ['billed_service_status'=>$service['status']] + $initial;
            return DashboardOrderProgress::select([$invoice], DashboardOrderProgress::serviceIndex([$service]),
                [], ['checkout_invoice'=>'204','payment'=>$hint], $reviews, $enabled);
        };
        $due = ['status'=>'unpaid','paid_at'=>null];
        test_assert_same('pending', $guide([], $due)?->stage);
        test_assert_same('pending', $guide([], $due, [], true, 'pending')?->stage);
        test_assert_same('payment', $guide([], $due, [], true, 'cancelled')?->stage);
        test_assert_same('unavailable', $guide([], $due, [], false, 'cancelled')?->stage);
        test_assert_same('review', $guide([], $due, [204=>true])?->stage);
        test_assert_same('pending', $guide([], $due, [205=>true])?->stage);
        test_assert_same('review', $guide([], ['saved_payment'=>'1'] + $due)?->stage);
        test_assert_same('review', $guide([], ['status'=>'overdue'])?->stage);
        test_assert_same('builder', $guide([], [], [], false, 'cancelled')?->stage);
        foreach ([
            ['queued','preparing'], ['provisioning','preparing'], ['runtime_ready','verification'],
            ['suspended','hold'], ['suspending','hold'], ['reactivating','hold'], ['failed','failed'],
            ['provisioning_failed','failed'], ['unknown','unknown'],
        ] as [$status, $expected]) {
            $order = $guide(['status'=>$status], []);
            test_assert_same($expected, $order?->stage);
            test_assert_true($order?->destination !== '/services/15/builder');
        }
        foreach ([['website'=>null], ['builder_enabled'=>0], ['website'=>['builder_enrolled'=>0]],
            ['billing_status'=>'unpaid'], ['parent_hold_service_id'=>23]] as $change) {
            test_assert_same('/services/15', $guide($change, [])?->destination);
        }
        test_assert_same('hold', $guide(['suspension_reason'=>'Private hold reason'], [])?->stage);
        test_assert_same('builder', $guide(['suspension_reason'=>'   '], [])?->stage);
        test_assert_same('/services/15#business-email', $guide(['service_type'=>'email_service'], [])?->destination);
    },
    'Assisted, preview and filtered dashboard visits keep the ordinary invoice register' =>
    static function () use ($website, $initial): void {
        $session = $_SESSION ?? [];
        try {
            $render = static function (bool $inCustomerSupport, ?string $invoiceHistoryPageInput = null, string $serviceSearch = '')
                use ($website, $initial): string {
                $support_ordering_enabled = true;
                $services = [$website];
                $subscriptions = $notifications = [];
                $invoices = [$initial];
                $invoiceSearchInput = '#204';
                ob_start();
                try {
                    require dirname(__DIR__, 2) . '/views/customer/dashboard.php';
                    return (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                }
            };
            $_SESSION = [];
            $owner = $render(false);
            test_assert_true(str_contains($owner, 'data-order-stage="builder"'));
            test_assert_same(1, substr_count($owner, 'id="invoice-204"'));
            test_assert_true(str_contains($owner, 'Studio &lt;north&gt;'));
            test_assert_true(!str_contains($owner, 'Studio <north>'));
            foreach ([$render(true), $render(false, '2'), $render(false, null, 'Studio')] as $ordinary) {
                test_assert_true(!str_contains($ordinary, 'data-order-stage='));
                test_assert_true(str_contains($ordinary, 'id="invoice-204"'));
            }
            foreach (['customer_support_session', 'admin_customer_preview'] as $flag) {
                $_SESSION = [$flag=>true];
                $ordinary = $render(false);
                test_assert_true(!str_contains($ordinary, 'data-order-stage='));
                test_assert_true(!str_contains($ordinary, 'Track order'));
            }
        } finally {
            $_SESSION = $session;
        }
    },
];
