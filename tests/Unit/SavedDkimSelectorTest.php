<?php
declare(strict_types=1);

use App\Services\SavedMailDnsGuide;

return [
    'Saved DKIM guidance treats conflicts per selector and per exact owned zone' => static function (): void {
        $zone = 'first.example.invalid';
        $other = 'second.example.invalid';
        $row = static fn (string $type,string $host,string $value,string $domain='first.example.invalid'): array =>
            ['zone_name'=>$domain,'type'=>$type,'host'=>$host,'value'=>$value];
        $key = $row('TXT','selector._domainkey','v=DKIM1; p=KEY_VALUES_DO_NOT_APPEAR');
        $delegate = $row('CNAME','SELECTOR._DOMAINKEY.first.example.invalid.','target.example.invalid.');
        foreach ([
            [[$key,$delegate],'Review conflicting saved DKIM entries: a selector has both a key and a delegation'],
            [[$delegate,$key],'Review conflicting saved DKIM entries: a selector has both a key and a delegation'],
            [[$key,$row('TXT','Selector._DomainKey.first.example.invalid.','p=second')],'Review multiple saved DKIM records for one selector'],
            [[$delegate,$delegate],'Review multiple saved DKIM records for one selector'],
            [[$row('CNAME','selector._domainkey','.')],'Review the saved DKIM delegation destination'],
            [[$row('CNAME','selector._domainkey','')],'Review the saved DKIM delegation destination'],
            [[$row('CNAME','selector._domainkey','https://target.example.invalid.')],'Review the saved DKIM delegation destination'],
            [[$row('TXT','selector._domainkey','')],'Review an empty or sample key'],
            [[$row('TXT','selector._domainkey','v=DKIM1; p=')],'Review an empty or sample key'],
            [[$key,$row('TXT','next._domainkey','p=another'),$row('CNAME','third._domainkey','target.example.invalid.')],'Saved'],
            [[$delegate],'Saved delegation, not checked'],
            [[$key,$row('CNAME','selector._domainkey','target.example.invalid.',$other)],'Saved'],
        ] as [$rows,$expected]) {
            $foreign = $row('TXT','SELECTOR._DOMAINKEY.first.example.invalid.','p=foreign',$other);
            $result = SavedMailDnsGuide::summarize([['domain_name'=>$zone],['domain_name'=>$other]],[$foreign,...$rows]);
            test_assert_same($expected,$result[0]['entries']['DKIM']);
            $public = json_encode($result,JSON_THROW_ON_ERROR);
            test_assert_true(!str_contains($public,'target.example.invalid') && !str_contains($public,'KEY_VALUES_DO_NOT_APPEAR'));
        }
    },
];
