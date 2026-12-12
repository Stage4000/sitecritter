<?php
declare(strict_types=1);

use App\Services\SiteHealthChecklist;

return [
    'A saved active website or certificate does not erase its lifecycle hold' => static function (): void {
        $health = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $service=['id'=>73,'service_type'=>'website_hosting','status'=>'active',
            'website'=>['builder_enrolled'=>1,'publish_status'=>'published'],
            'domains'=>[['id'=>3,'is_primary'=>1,'status'=>'ssl_active','domain_name'=>'custom.example.test']],
            'certificates'=>[['domain_id'=>3,'status'=>'active','provider'=>'acme-dns01-certbot',
                'common_name'=>'custom.example.test','issued_at'=>'2026-11-16 00:00:00','expires_at'=>'2026-12-16 00:00:00']]];
        test_assert_same('https://custom.example.test/',$health->savedPublicAddress($service,$now));
        foreach ([['status'=>'suspending'], ['status'=>'suspended'], ['status'=>'on_hold'], ['status'=>'reactivating'],
            ['parent_hold_service_id'=>'39'], ['suspension_reason'=>'INTERNAL_DO_NOT_DISCLOSE']] as $flags) {
            $held = array_replace($service,$flags);
            $checks = $health->checks($held,$now);
            test_assert_same(null,$health->savedPublicAddress($held,$now));
            test_assert_same(['Domain and DNS','HTTPS','Website delivery','Backup record and coverage'], array_column($checks,'title'));
            test_assert_same('on hold',$checks[2]['state']);
            test_assert_same('/services/73#website',$checks[2]['action_url']);
            test_assert_same('',$checks[2]['verified_at']);
            test_assert_true(!str_contains($checks[2]['description'],'INTERNAL_DO_NOT_DISCLOSE'));
        }
        // An entirely separate service type is not a website delivery claim.
        test_assert_true(!$health->deliveryHeld(array_replace($service,['service_type'=>'email_hosting','status'=>'suspended'])));
        test_assert_true(!$health->deliveryHeld($service));
    },
    'Held raw hosting without a website row still reports custom files outside Builder backup coverage' => static function (): void {
        $health = new SiteHealthChecklist();
        $service = ['id'=>73,'service_type'=>'website_hosting','status'=>'suspended','events'=>[['event_type'=>'raw_hosting_prepaid']]];
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $paged = array_replace($service, ['raw_prepaid_marker_count'=>'1', 'events'=>[]]);
        foreach ([$service, $paged] as $record) {
            $checks = $health->checks($record, $now);
            test_assert_same('on hold',$checks[2]['state']);
            test_assert_same('not covered',$checks[3]['state']);
            test_assert_true(str_contains($checks[3]['description'],'do not protect this custom website'));
        }
    },
];
