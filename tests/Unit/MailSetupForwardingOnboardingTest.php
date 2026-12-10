<?php

declare(strict_types=1);

use App\Services\OnboardingService;

return [
    'mail setup respects a linked hold and only confirms enabled record state' => static function (): void {
        $policy = new OnboardingService();
        $service = ['id'=>77,'service_type'=>'email_service','status'=>'active','parent_service'=>['id'=>44],
            'domains'=>[['id'=>12,'is_primary'=>1,'status'=>'ssl_active','domain_name'=>'current.example.invalid']],
            'mailboxes'=>[['status'=>'active']], 'mail_forwarders'=>[['status'=>'active']]];
        $service['parent_hold_service_id'] = 44;
        $paused = $policy->serviceChecklist($service);
        test_assert_same('Email service on hold', $paused['next_step']['title']);
        test_assert_same('/services/77#business-email', $paused['next_step']['action_url']);
        test_assert_same('blocked',$paused['steps'][2]['status']);
        test_assert_same('blocked',$paused['steps'][3]['status']);
        test_assert_same(null,$paused['steps'][3]['action_url']);
        unset($service['parent_hold_service_id']);
        $service['mailboxes'][0]['service_hold'] = 1;
        $service['mail_forwarders'][0]['status'] = 'paused';
        $record = $policy->serviceChecklist($service);
        test_assert_same('blocked',$record['steps'][2]['status']);
        test_assert_same('action',$record['steps'][3]['status']);
        test_assert_same('Review saved forwarders',$record['steps'][3]['action_label']);
        test_assert_true($record['steps'][3]['optional']);
        $service['mailboxes'][] = ['status'=>'active'];
        $service['mail_forwarders'][] = ['status'=>'active'];
        $record = $policy->serviceChecklist($service);
        test_assert_same(100,$record['progress']);
        test_assert_true(str_contains($record['steps'][3]['description'], 'Delivery has not been checked'));
        $service['mail_forwarders'] = [['id'=>44]];
        $record = $policy->serviceChecklist($service);
        test_assert_same(100,$record['progress']);
        test_assert_same('waiting',$record['steps'][3]['status']);
        test_assert_true($record['steps'][3]['optional']);
    },
];
