<?php
declare(strict_types=1);
use App\Services\SavedDnsRecordFilter;
return [
    'Saved DNS filtering is a stable subset and preserves exact values TTL and zero priority' => static function (): void {
        $records = [
            ['type'=>'TXT','zone_name'=>'first.example.test','value'=>'v=DKIM1;  p=<literal>','ttl'=>300,'priority'=>null],
            ['type'=>'MX','zone_name'=>'first.example.test','value'=>'mail.example.test','priority'=>0],
            ['type'=>'txt','zone_name'=>'second.example.test','value'=>'other  value'],
        ];
        $copy=$records;
        $result=SavedDnsRecordFilter::apply($records,' txt ');
        test_assert_same('TXT',$result['type']);
        test_assert_same(['MX','TXT'],$result['types']);
        test_assert_same([$records[0],$records[2]],$result['records']);
        test_assert_same($copy,$records);
        test_assert_same(0,SavedDnsRecordFilter::apply($records,'MX')['records'][0]['priority']);
        test_assert_same($records,SavedDnsRecordFilter::apply($records,null)['records']);
    },
    'Saved DNS filter invalid input recovers to provided records without inventing types' => static function (): void {
        $records=[['type'=>'A','value'=>'192.0.2.1']];
        foreach ([[],42,'TXT','<script>',str_repeat('A',17)] as $bad) {
            $result=SavedDnsRecordFilter::apply($records,$bad);
            test_assert_same('',$result['type']);test_assert_same($records,$result['records']);
            test_assert_true($result['notice']!=='');
            test_assert_same(['A'],$result['types']);
        }
        test_assert_same([],SavedDnsRecordFilter::apply([],'MX')['records']);
    },
    'Saved DNS host search combines literally with type and cannot search record values' => static function (): void {
        $records = [
            ['type'=>'TXT','host'=>'selector._domainkey','value'=>'v=DKIM1'],
            ['type'=>'TXT','host'=>'@','value'=>'selector._domainkey'],
            ['type'=>'MX','host'=>'selector._domainkey','value'=>'mail.example.test'],
        ];
        test_assert_same([$records[0]],SavedDnsRecordFilter::apply($records,'TXT','SELECTOR')['records']);
        test_assert_same([] ,SavedDnsRecordFilter::apply($records,'TXT','*')['records']);
        test_assert_same($records,SavedDnsRecordFilter::apply($records,null,[])['records']);
        test_assert_true(SavedDnsRecordFilter::apply($records,null,[])['notice'] !== '');
        test_assert_same($records,SavedDnsRecordFilter::apply($records,null,str_repeat('a',121))['records']);
        $invalidType = SavedDnsRecordFilter::apply($records,'AAAA','SELECTOR');
        test_assert_same([$records[0],$records[2]],$invalidType['records']);
        test_assert_true(str_contains($invalidType['notice'],'The host filter still applies.'));
        $invalidHost = SavedDnsRecordFilter::apply($records,'TXT',[]);
        test_assert_same([$records[0],$records[1]],$invalidHost['records']);
        test_assert_true(str_contains($invalidHost['notice'],'The type filter still applies.'));
    },
    'Saved DNS zone filter resolves only exact case-insensitive zones and does not broaden stale selections' => static function (): void {
        $records = [
            ['type'=>'TXT','zone_name'=>'First.example.test','host'=>'@','value'=>'first'],
            ['type'=>'TXT','zone_name'=>'second.example.test','host'=>'@','value'=>'second'],
            ['type'=>'A','zone_name'=>'First.example.test','host'=>'@','value'=>'192.0.2.1'],
        ];
        $shown = SavedDnsRecordFilter::apply($records,'TXT','@','FIRST.EXAMPLE.TEST');
        test_assert_same(['first.example.test','second.example.test'],$shown['zones']);
        test_assert_same('first.example.test',$shown['zone']);
        test_assert_same([$records[0]],$shown['records']);
        foreach (['example.test','third.example.test',['first.example.test']] as $invalid) {
            $result=SavedDnsRecordFilter::apply($records,'TXT','@',$invalid);
            test_assert_same([],$result['records']);
            test_assert_true(str_contains($result['notice'],'not available'));
        }
    },
];
