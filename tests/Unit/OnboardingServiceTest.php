<?php

declare(strict_types=1);

use App\Services\OnboardingService;

return [
    'hosting-only onboarding does not require builder enrollment' => static function (): void {
        $service = ['id'=>1,'service_type'=>'website_hosting','status'=>'active','builder_enabled'=>0,
            'website'=>['publish_status'=>'published'],'domains'=>[],'certificates'=>[],'child_services'=>[]];
        $checklist = (new OnboardingService())->serviceChecklist($service);
        $steps = json_encode($checklist, JSON_THROW_ON_ERROR);
        test_assert_true(!str_contains($steps, '/builder'));
        test_assert_true(!str_contains($steps, 'Build and publish'));
        test_assert_true(str_contains($steps, 'Review your website'));
    },
    'onboarding service highlights domain setup for active hosting without a domain' => static function (): void {
        $service = [
            'id' => 44,
            'service_type' => 'website_hosting',
            'status' => 'active',
            'suspension_reason' => null,
            'website' => [
                'publish_status' => 'draft',
                'import_jobs' => [],
            ],
            'domains' => [],
            'certificates' => [],
            'child_services' => [],
        ];

        $checklist = (new OnboardingService())->serviceChecklist($service);

        test_assert_same(5, $checklist['total']);
        test_assert_same('Connect your domain', $checklist['next_step']['title']);
        test_assert_same('action', $checklist['next_step']['status']);
        test_assert_true(str_contains((string) $checklist['next_step']['action_url'], '#primary-domain'));
    },
    'onboarding service marks mailbox creation as the next action for active email services' => static function (): void {
        $service = [
            'id' => 77,
            'service_type' => 'email_service',
            'status' => 'active',
            'suspension_reason' => null,
            'parent_service' => [
                'id' => 12,
                'name' => 'Starter Hosting',
            ],
            'domains' => [[
                'id' => 1,
                'status' => 'dns_ready',
            ]],
            'mailboxes' => [],
            'mail_forwarders' => [],
        ];

        $checklist = (new OnboardingService())->serviceChecklist($service);

        test_assert_same('Create your first mailbox', $checklist['next_step']['title']);
        test_assert_same('/services/77#business-email', $checklist['next_step']['action_url']);
    },
];
