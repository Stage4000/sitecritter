<?php
declare(strict_types=1);

use App\Services\SavedMailDnsGuide;

return [
    'Email DNS checklist separates saved records by exact zone and flags sample or ambiguous entries' => static function (): void {
        $row=static fn(string $zone,string $type,string $host,string $value):array=>['zone_name'=>$zone,'type'=>$type,'host'=>$host,'value'=>$value];
        $domain='first.example.invalid';
        $second='second.example.invalid';
        $records=[
            $row($domain,'MX','@','mail.first.example.invalid'),
            $row($domain,'TXT',$domain.'.','"v=spf1 -all"'),
            $row($domain,'TXT','@','v=spf1 mx -all'),
            $row($domain,'TXT','default._domainkey.'.$domain.'.','v=DKIM1; k=rsa; p=replace-with-public-key'),
            $row($domain,'TXT','_dmarc','v=DMARC1; p=none'),
            $row($second,'CNAME','selector._domainkey','key.provider.example.invalid.'),
            $row($second,'MX','@','.'),
            $row($second,'TXT','_extra','v=spf1 -all'),
            $row($second,'TXT','selector._domainkey.' . $domain . '.','v=DKIM1; p=not-ours'),
            $row('foreign.example.invalid','TXT','@','v=spf1 -all'),
        ];
        $guide=SavedMailDnsGuide::summarize([['domain_name'=>strtoupper($domain).'.'],['domain_name'=>$second],['domain_name'=>'<script>']],$records);
        test_assert_same([$domain,$second],array_column($guide,'domain'));
        test_assert_same(['MX'=>'Saved','SPF'=>'Review multiple saved SPF entries','DKIM'=>'Review an empty or sample key','DMARC'=>'Saved'],$guide[0]['entries']);
        test_assert_same(['MX'=>'Review the saved no-mail MX entry','SPF'=>'Not listed here','DKIM'=>'Saved delegation, not checked','DMARC'=>'Not listed here'],$guide[1]['entries']);
        test_assert_true(!str_contains(json_encode($guide,JSON_THROW_ON_ERROR),'not-ours'));
    },
    'Empty or unrelated rows stay unknown rather than implying configuration or delivery' => static function (): void {
        $zone='only.example.invalid';
        $unknown=SavedMailDnsGuide::summarize([['domain_name'=>$zone]],[
            ['zone_name'=>$zone,'host'=>'@','type'=>'MX','value'=>''],
            ['zone_name'=>$zone,'host'=>'_dmarc','type'=>'TXT','value'=>'unrelated information'],
            ['zone_name'=>$zone,'host'=>'@','type'=>'TXT','value'=>'v=spf10'],
            ['zone_name'=>'other.example.invalid','host'=>'@','type'=>'TXT','value'=>'v=spf1 -all'],
        ]);
        test_assert_same(array_fill_keys(['MX','SPF','DKIM','DMARC'],'Not listed here'),$unknown[0]['entries']);
        test_assert_same([],SavedMailDnsGuide::summarize([],[]));
    },
];
