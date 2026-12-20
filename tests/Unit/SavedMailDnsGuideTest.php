<?php
declare(strict_types=1);

use App\Services\SavedMailDnsGuide;

return [
    'Email DNS checklist separates saved records by exact zone and flags sample or ambiguous entries' => static function (): void {
        $row=static fn(string $zone,string $type,string $host,string $value,?int $priority=null):array=>['zone_name'=>$zone,'type'=>$type,'host'=>$host,'value'=>$value,'priority'=>$priority];
        $domain='first.example.invalid';
        $second='second.example.invalid';
        $records=[
            $row($domain,'MX','@','mail.first.example.invalid',10),
            $row($domain,'TXT',$domain.'.','"v=spf1 -all"'),
            $row($domain,'TXT','@','v=spf1 mx -all'),
            $row($domain,'TXT','default._domainkey.'.$domain.'.','v=DKIM1; k=rsa; p=replace-with-public-key'),
            $row($domain,'TXT','_dmarc','v=DMARC1; p=none'),
            $row($second,'CNAME','selector._domainkey','key.provider.example.invalid.'),
            $row($second,'MX','@','.',0),
            $row($second,'TXT','_extra','v=spf1 -all'),
            $row($second,'TXT','selector._domainkey.' . $domain . '.','v=DKIM1; p=not-ours'),
            $row('foreign.example.invalid','TXT','@','v=spf1 -all'),
        ];
        $guide=SavedMailDnsGuide::summarize([['domain_name'=>strtoupper($domain).'.'],['domain_name'=>$second],['domain_name'=>'<script>']],$records);
        test_assert_same([$domain,$second],array_column($guide,'domain'));
        test_assert_same(['MX'=>'Saved','SPF'=>'Review multiple saved SPF entries','DKIM'=>'Review an empty or sample key','DMARC'=>'Saved policy: no action requested'],$guide[0]['entries']);
        test_assert_same(['MX'=>'Review the saved no-mail MX entry','SPF'=>'Not listed here','DKIM'=>'Saved delegation, not checked','DMARC'=>'Not listed here'],$guide[1]['entries']);
        test_assert_true(!str_contains(json_encode($guide,JSON_THROW_ON_ERROR),'not-ours'));
    },
    'Saved MX guide distinguishes conflicting no-mail rows from valid or incomplete exchanger records' => static function (): void {
        $zone='only.example.invalid';
        $row=static fn(string $value,mixed $priority,string $host='@'):array=>[
            'zone_name'=>$zone,'host'=>$host,'type'=>'MX','value'=>$value,'priority'=>$priority];
        $valid=$row('mail.'.$zone.'.','10');
        $null=$row('.',0);
        $empty=$row(" \t ",10);
        $foreignEmpty=array_replace($empty,['zone_name'=>'foreign.example.invalid']);
        foreach ([
            [[$valid,$null],'Review conflicting saved MX entries: no-mail and mail servers are both listed'],
            [[$null,$row('.','0')],'Review more than one saved no-mail MX entry'],
            [[$row('.',10)],'Review the saved MX destination or priority'],
            [[$row('https://mail.example.invalid',10)],'Review the saved MX destination or priority'],
            [[$row('192.0.2.7',10)],'Review the saved MX destination or priority'],
            [[$row('mail.example.invalid..',10)],'Review the saved MX destination or priority'],
            [[$valid,$row('mail2.example.invalid',null)],'Review the saved MX destination or priority'],
            [[$row('mail.example.invalid',65536)],'Review the saved MX destination or priority'],
            [[$row('mail.example.invalid',65535),$valid],'Saved'],
            [[$row('.',0,'mail.'.$zone.'.'),$valid],'Saved'],
            [[$null],'Review the saved no-mail MX entry'],
            [[$empty],'Review the saved MX destination or priority'],
            [[$valid,$empty],'Review the saved MX destination or priority'],
            [[$null,$empty],'Review the saved MX destination or priority'],
            [[$valid,$null,$empty],'Review conflicting saved MX entries: no-mail and mail servers are both listed'],
            [[$valid,$foreignEmpty,$row('',10,'sub.'.$zone.'.')],'Saved'],
        ] as [$records,$expected]) {
            $other=array_replace($null,['zone_name'=>'foreign.example.invalid']);
            $entries=SavedMailDnsGuide::summarize([['domain_name'=>$zone]],[$other,...$records])[0]['entries'];
            test_assert_same($expected,$entries['MX']);
        }
    },
    'DMARC shows saved preferences without exposing reporting destinations or claiming live enforcement' => static function (): void {
        $zone='only.example.invalid';
        $row=static fn(string $value,string $host='_dmarc'):array=>[
            'zone_name'=>$zone,'host'=>$host,'type'=>'TXT','value'=>$value];
        $domains=[['domain_name'=>$zone]];
        foreach ([
            ['v=DMARC1; p=reject; t=y; rua=mailto:PRIVATE_REPORT@example.invalid','Saved policy: reject requested; testing mode requested'],
            ['"V = DMARC1; p=Quarantine; t=n;"','Saved policy: quarantine requested'],
            ['v=DMARC1; rua=mailto:PRIVATE_REPORT@example.invalid','No explicit policy saved (defaults to none)'],
            ['v=DMARC1; p=reject; p=none','Review the saved DMARC policy or testing setting'],
            ['v=DMARC1; p=reject; t=y; t=n','Review the saved DMARC policy or testing setting'],
            ['v=DMARC1; p=hold','Review the saved DMARC policy or testing setting'],
            ['v=dmarc1; p=reject','Review the saved DMARC policy or testing setting'],
            ['v=DMARC1; p=reject; v=DMARC1','Review the saved DMARC policy or testing setting'],
            ['v=DMARC1; p=reject; x='.str_repeat('a',4100),'Review the saved DMARC policy or testing setting'],
        ] as [$value,$expected]) {
            $guide=SavedMailDnsGuide::summarize($domains,[$row($value,'_dmarc.'.$zone.'.'),$row('v=DMARC1; p=none','other')]);
            test_assert_same($expected,$guide[0]['entries']['DMARC']);
            test_assert_true(!str_contains(json_encode($guide,JSON_THROW_ON_ERROR),'PRIVATE_REPORT'));
        }
        $guide=SavedMailDnsGuide::summarize($domains,[$row('v=DMARC1; p=reject'),$row('v=DMARC1; p=none')]);
        test_assert_same('Review multiple saved DMARC entries',$guide[0]['entries']['DMARC']);
    },
    'Empty or unrelated rows stay unknown rather than implying configuration or delivery' => static function (): void {
        $zone='only.example.invalid';
        $unknown=SavedMailDnsGuide::summarize([['domain_name'=>$zone]],[
            ['zone_name'=>$zone,'host'=>'sub.'.$zone.'.','type'=>'MX','value'=>''],
            ['zone_name'=>$zone,'host'=>'_dmarc','type'=>'TXT','value'=>'unrelated information'],
            ['zone_name'=>$zone,'host'=>'@','type'=>'TXT','value'=>'v=spf10'],
            ['zone_name'=>'other.example.invalid','host'=>'@','type'=>'TXT','value'=>'v=spf1 -all'],
        ]);
        test_assert_same(array_fill_keys(['MX','SPF','DKIM','DMARC'],'Not listed here'),$unknown[0]['entries']);
        test_assert_same([],SavedMailDnsGuide::summarize([],[]));
    },
];
