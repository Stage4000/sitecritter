<?php
declare(strict_types=1);

use App\Services\SiteHealthChecklist;

return [
    'A saved website delivery hold suppresses an otherwise valid HTTPS shortcut without erasing its records' => static function (): void {
        $now = new DateTimeImmutable('2026-12-11 12:00:00 UTC');
        $policy = new SiteHealthChecklist();
        $service = ['id'=>24, 'service_type'=>'website_hosting', 'status'=>'active',
            'domains'=>[['id'=>2,'is_primary'=>1,'domain_name'=>'public.example.test','status'=>'ssl_active']],
            'certificates'=>[['id'=>3,'domain_id'=>2,'status'=>'active','provider'=>'acme-dns01-certbot',
                'common_name'=>'public.example.test','issued_at'=>'2026-12-11 11:00:00','expires_at'=>'2027-01-12 11:00:00']]];
        test_assert_same('https://public.example.test/', $policy->savedPublicAddress($service, $now));
        foreach ([['parent_hold_service_id'=>12], ['suspension_reason'=>'private memo'], ['status'=>'suspended'], ['status'=>'on_hold']] as $hold) {
            $held = $hold + $service;
            test_assert_same(null, $policy->savedPublicAddress($held, $now));
            $https = $policy->checks($held, $now)[1];
            test_assert_same('/services/24#saved-certificate-3', $https['action_url']);
            test_assert_same('2026-12-11 11:00:00 UTC', $https['recorded_at']);
            test_assert_same('', $https['verified_at']);
        }
        test_assert_same('https://public.example.test/', $policy->savedPublicAddress(['suspension_reason'=>''] + $service, $now));
    },
];
