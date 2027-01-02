<?php
declare(strict_types=1);
use App\Services\DashboardInvoiceFilter;
return [
    'Open records count each invoice once and require an exact service association' => static function (): void {
        $rows = [
            ['id'=>10, 'status'=>'unpaid', 'billed_service_id'=>8, 'saved_payment'=>'1'],
            ['id'=>'11', 'status'=>'overdue', 'billed_service_id'=>'8', 'paid_at'=>'2026-12-05'],
            ['id'=>12, 'status'=>'unpaid', 'billed_service_id'=>9],
            ['id'=>13, 'status'=>'overdue', 'billed_service_id'=>'08'],
            ['id'=>14, 'status'=>'unpaid', 'billed_service_id'=>null],
            ['id'=>15, 'status'=>'paid', 'billed_service_id'=>8],
            ['id'=>16, 'status'=>'waived', 'billed_service_id'=>9],
        ];
        $summary = DashboardInvoiceFilter::openSummary($rows, [10=>true, 12=>true, 15=>true]);
        test_assert_same(['count'=>5, 'review'=>3, 'byService'=>[8=>2, 9=>1]], $summary);
        test_assert_same(['count'=>0, 'review'=>0, 'byService'=>[]], DashboardInvoiceFilter::openSummary([], []));
    },
    'Invoice balances use exact saved amounts and never mix currencies or include history' => static function (): void {
        $rows = [
            ['status'=>'unpaid','total_amount'=>'99999999.99','currency'=>'usd','billed_service_id'=>5],
            ['status'=>'overdue','total_amount'=>'0.01','currency'=>'USD','billed_service_id'=>5],
            ['status'=>'overdue','total_amount'=>'14.9','currency'=>'EUR','billed_service_id'=>6],
            ['status'=>'paid','total_amount'=>'999.00','currency'=>'USD'],
            ['status'=>'waived','total_amount'=>'999.00','currency'=>'USD'],
        ];
        test_assert_same(['14.90 EUR','100000000.00 USD'], DashboardInvoiceFilter::amountsDue($rows));
        $scoped = DashboardInvoiceFilter::apply($rows, null, null, null, null, '5');
        test_assert_same(['100000000.00 USD'], DashboardInvoiceFilter::amountsDue($scoped['rows']));
        test_assert_same([], DashboardInvoiceFilter::amountsDue(array_slice($rows, -2)));
        test_assert_same('0.01 USD', DashboardInvoiceFilter::invoiceAmount('0.01','USD'));
        foreach ([['9.001','USD'], ['-9','USD'], ['1e2','USD'], ['NaN','USD'], ['10',null], ['10','<b>']] as [$total,$currency]) {
            test_assert_same(null, DashboardInvoiceFilter::invoiceAmount($total,$currency));
            test_assert_same(null, DashboardInvoiceFilter::amountsDue([...$rows,['status'=>'unpaid','total_amount'=>$total,'currency'=>$currency]]));
        }
    },
    'History paging runs after filtering and finds the exact settled checkout invoice among visible records' => static function (): void {
        $rows=[];
        for ($id=32;$id>=1;--$id) {
            $rows[]=['id'=>$id,'status'=>$id%2===0?'paid':'waived','billed_service_id'=>$id>25?11:12];
        }
        $filtered=DashboardInvoiceFilter::apply($rows,'',null,null,null,'12')['rows'];
        $first=DashboardInvoiceFilter::historyPage($filtered,null);
        test_assert_same(range(25,16),array_column($first['rows'],'id'));
        test_assert_same([1,3,1,10,25],[$first['page'],$first['pages'],$first['first'],$first['last'],$first['total']]);
        $second=DashboardInvoiceFilter::historyPage($filtered,null,'12');
        test_assert_same(range(15,6),array_column($second['rows'],'id'));
        test_assert_same(2,$second['page']);
        test_assert_same(1,DashboardInvoiceFilter::historyPage($filtered,null,'30')['page']);
        test_assert_same(1,DashboardInvoiceFilter::historyPage($filtered,['3'],'5')['page']);
        test_assert_same(1,DashboardInvoiceFilter::historyPage($filtered,'1','5')['page']);
        $last=DashboardInvoiceFilter::historyPage($filtered,'999999999');
        test_assert_same(range(5,1),array_column($last['rows'],'id'));
        test_assert_same([3,21,25],[$last['page'],$last['first'],$last['last']]);
        test_assert_same(['rows'=>[],'page'=>1,'pages'=>1,'first'=>0,'last'=>0,'total'=>0],
            DashboardInvoiceFilter::historyPage([],null));
    },
    'Invoice service filters use exact owner-projected IDs and never guess from similar names' => static function (): void {
        $one=['id'=>8,'status'=>'paid','billed_service_id'=>11,'billed_service_name'=>'Workshop','due_at'=>'2026-04-25'];
        $two=['id'=>7,'status'=>'overdue','billed_service_id'=>'12','billed_service_name'=>'Workshop','due_at'=>'2026-04-25'];
        $mixed=['id'=>6,'status'=>'paid','billed_service_id'=>null,'billed_service_name'=>null,'due_at'=>'2026-04-25'];
        $rows=[$one,$two,$mixed];
        $scope=DashboardInvoiceFilter::apply($rows,'paid','workshop','2026-04-25',null,'11');
        test_assert_same([$one],$scope['rows']);
        test_assert_same('11',$scope['service']);
        test_assert_same([],DashboardInvoiceFilter::apply($rows,null,null,null,null,'99')['rows']);
        $bad=DashboardInvoiceFilter::apply($rows,'paid',null,null,null,['11']);
        test_assert_same([$one,$mixed],$bad['rows']);
        test_assert_true(str_contains($bad['notice'],'No service filter was applied.'));
    },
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


    'Invoice due dates include both endpoints and retain status search order and amounts' => static function (): void {
        $a=['id'=>8,'status'=>'paid','billed_service_name'=>'Studio mail','due_at'=>'2026-04-24 23:59:59','total_amount'=>'19.00'];
        $b=['id'=>7,'status'=>'unpaid','billed_service_name'=>'Studio hosting','due_at'=>'2026-04-25 00:00:00','total_amount'=>'44.10'];
        $c=['id'=>6,'status'=>'overdue','billed_service_name'=>'Other hosting','due_at'=>'2026-04-26 23:59:59','total_amount'=>'12.30'];
        $d=['id'=>5,'status'=>'unpaid','billed_service_name'=>'Studio hosting','due_at'=>null,'total_amount'=>'20.30'];
        $e=['id'=>4,'status'=>'unpaid','billed_service_name'=>'Studio backup','due_at'=>'2026-04-26 00:00:00','total_amount'=>'8.00'];
        $rows=[$a,$b,$c,$d,$e];
        test_assert_same([$b,$e],DashboardInvoiceFilter::apply($rows,'needs_payment','studio','2026-04-25','2026-04-26')['rows']);
        test_assert_same([$b],DashboardInvoiceFilter::apply($rows,'needs_payment',null,'2026-04-25','2026-04-25')['rows']);
        test_assert_same([$a,$b],DashboardInvoiceFilter::apply($rows,null,null,null,'2026-04-25')['rows']);
        test_assert_same([$c,$e],DashboardInvoiceFilter::apply($rows,null,null,'2026-04-26')['rows']);
        test_assert_same([$a,$b,$c,$d,$e],DashboardInvoiceFilter::apply($rows,null)['rows']);
        foreach ([['2026-02-29',null],[null,'2026-04-25 00:00:00'],[['2026-04-25'],null],['2026-04-26','2026-04-25']] as [$start,$end]) {
            $invalid=DashboardInvoiceFilter::apply($rows,'needs_payment','studio',$start,$end);
            test_assert_same([$b,$d,$e],$invalid['rows']);
            test_assert_same('', $invalid['dueFrom']);
            test_assert_same('', $invalid['dueThrough']);
            test_assert_true(str_contains($invalid['notice'],'No due-date filter was applied.'));
        }
    },
];
