<?php
declare(strict_types=1);

use App\Services\OnboardingService;

return [
    'Website onboarding reviews existing domains when the primary is missing or ambiguous' => static function (): void {
        $service = ['id'=>44,'name'=>'Fixture custom website','service_type'=>'website_hosting','status'=>'active',
            'website'=>['id'=>8],'connection_workspace_available'=>true];
        $domain = ['id'=>12,'is_primary'=>1,'status'=>'ssl_active','domain_name'=>'current.example.invalid'];
        $second = ['id'=>13,'is_primary'=>1,'status'=>'dns_ready','domain_name'=>'secondary.example.invalid'];
        $policy = new OnboardingService();
        foreach ([[$domain,$second],[array_replace($domain,['is_primary'=>0])]] as $domains) {
            $current = $service + ['domains'=>$domains];
            $list = $policy->serviceChecklist($current);
            test_assert_same('/services/44#domains',$list['next_step']['action_url']);
            test_assert_same('Review connected domains',$list['next_step']['action_label']);
            test_assert_same('blocked',$list['steps'][2]['status']);
            $current['onboarding'] = $list;
            test_assert_same('/services/44#domains',$policy->dashboardSummary([$current])['action_url']);
        }
        $empty = $policy->serviceChecklist($service + ['domains'=>[]]);
        test_assert_same('/services/44#primary-domain',$empty['next_step']['action_url']);
        test_assert_same('Attach domain',$empty['next_step']['action_label']);
    },
];
