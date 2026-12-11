<?php
declare(strict_types=1);

use App\Services\SiteHealthChecklist;

return [
    'A saved suspension on an otherwise active website pauses HTTPS launch shortcuts and automatic renewal expectations' => static function (): void {
        $now = new DateTimeImmutable('2026-12-11 12:00:00 UTC');
        $policy = new SiteHealthChecklist();
        $service = ['id'=>24, 'service_type'=>'website_hosting', 'status'=>'active',
            'domains'=>[['id'=>2,'is_primary'=>1,'domain_name'=>'public.example.test','status'=>'ssl_active']],
            'certificates'=>[['id'=>3,'domain_id'=>2,'status'=>'active','provider'=>'acme-dns01-certbot',
                'common_name'=>'public.example.test','issued_at'=>'2026-12-11 11:00:00','expires_at'=>'2026-12-20 11:00:00']]];
        test_assert_same('https://public.example.test/', $policy->savedPublicAddress($service, $now));
        test_assert_same('recorded', $policy->checks($service, $now, 'auto')[1]['state']);
        foreach (['private memo', '0'] as $reason) {
            $held = ['suspension_reason'=>$reason] + $service;
            test_assert_same(null, $policy->savedPublicAddress($held, $now));
            $https = $policy->checks($held, $now, 'auto')[1];
            test_assert_same('expiring soon', $https['state']);
            test_assert_true(!str_contains($https['description'], 'automatic renewal window'));
            test_assert_same('/services/24#saved-certificate-3', $https['action_url']);
            test_assert_same('2026-12-11 11:00:00 UTC', $https['recorded_at']);
            test_assert_same('', $https['verified_at']);
        }
        foreach (['', '  '] as $reason) {
            test_assert_same('https://public.example.test/', $policy->savedPublicAddress(['suspension_reason'=>$reason] + $service, $now));
        }
    },
];
