<?php
declare(strict_types=1);
use App\Services\DashboardInvoiceFilter;
return [
    'Invoice filters preserve saved amounts and order while separating payment and history states' => static function (): void {
        $rows=[['id'=>8,'status'=>'paid','total_amount'=>'0.00'],['id'=>7,'status'=>'overdue','total_amount'=>'19.95'],
            ['id'=>6,'status'=>'waived','total_amount'=>'5.00'],['id'=>5,'status'=>'unpaid','total_amount'=>'10.00']];
        $original=$rows;
        test_assert_same([$rows[1],$rows[3]],DashboardInvoiceFilter::apply($rows,'needs_payment')['rows']);
        test_assert_same([$rows[0]],DashboardInvoiceFilter::apply($rows,'paid')['rows']);
        test_assert_same([$rows[2]],DashboardInvoiceFilter::apply($rows,'waived')['rows']);
        test_assert_same($rows,DashboardInvoiceFilter::apply($rows,null)['rows']);
        test_assert_same($original,$rows);
    },
    'Invoice search uses exact numbers or literal billed service names and combines with status' => static function (): void {
        $rows=[['id'=>123,'status'=>'unpaid','billed_service_name'=>'Studio Étoile (North)'],['id'=>'23','status'=>'paid','billed_service_name'=>'Studio Étoile (South)'],
            ['id'=>24,'status'=>'unpaid','billed_service_name'=>null]];
        test_assert_same([$rows[1]], DashboardInvoiceFilter::apply($rows, '', '#023')['rows']);
        test_assert_same([], DashboardInvoiceFilter::apply($rows, 'needs_payment', '23')['rows']);
        test_assert_same([$rows[0]], DashboardInvoiceFilter::apply($rows, 'needs_payment', 'étoile')['rows']);
        test_assert_same([$rows[0]], DashboardInvoiceFilter::apply($rows, '', '(north)')['rows']);
        test_assert_same([], DashboardInvoiceFilter::apply($rows, '', 'No match')['rows']);
        $invalid=DashboardInvoiceFilter::apply($rows, 'paid', ['#123']);
        test_assert_same([$rows[1]],$invalid['rows']);
        test_assert_same('', $invalid['search']);
        test_assert_true(str_contains($invalid['notice'], 'No search was applied.'));
    },
    'Invoice filters recover from malformed choices and keep empty results distinct from no invoices' => static function (): void {
        $rows=[['id'=>1,'status'=>'paid']];
        foreach ([[],42,'<script>','0'] as $input) {
            $result=DashboardInvoiceFilter::apply($rows,$input);
            test_assert_same($rows,$result['rows']);test_assert_same('',$result['type']);
            test_assert_true($result['notice']!=='');
        }
        test_assert_same([],DashboardInvoiceFilter::apply($rows,'waived')['rows']);
        test_assert_same('waived',DashboardInvoiceFilter::apply([],'waived')['type']);
    },
];
