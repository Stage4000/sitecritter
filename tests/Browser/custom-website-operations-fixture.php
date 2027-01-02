<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';

$mode = $argv[1] ?? 'owner';
$_SESSION = ['_csrf_token'=>'synthetic-custom-operations-token'];
$website = ['id'=>80,'builder_enrolled'=>0,'publish_status'=>'draft','site_path'=>'/fixture/custom-site','pages'=>[]];
if ($mode === 'builder') {
    $website['builder_enrolled'] = 1;
}
$service = [
    'id'=>51,'service_type'=>'website_hosting','product_name'=>'Hosting','name'=>'Existing custom website',
    'status'=>$mode === 'preparing' ? 'runtime_ready' : 'active',
    'billing_status'=>'paid','builder_enabled'=>$mode !== 'hosting-only','storage_gb'=>8,'email_accounts'=>0,
    'connection_workspace_available'=>$mode !== 'restricted',
    'parent_hold_service_id'=>$mode === 'held' ? 7 : null,
    'suspension_reason'=>null,'suspended_at'=>null,'parent_service'=>null,'website'=>$website,'backups'=>[],
    'events'=>[],'domains'=>$mode === 'missing' ? [] : [['id'=>2,'is_primary'=>1,'domain_name'=>'custom.example.test',
        'status'=>'dns_ready','dns_target'=>'203.0.113.1','delegation_checked_at'=>null,'delegation_error'=>null,
        'registrar_provider'=>null,'registrar_status'=>null,'expires_at'=>null]],
    'dns_records'=>[],'certificates'=>[],'child_services'=>[],'mailboxes'=>[],'mail_forwarders'=>[],
    'mail_settings'=>['hostname'=>'mail.example.test','imap_port'=>993,'pop_port'=>995,'smtp_port'=>465,'security'=>'SSL/TLS'],
    'dns_nameservers'=>['ns1.example.test','ns2.example.test'],
];
if (in_array($mode, ['failed-setup', 'failed-setup-contact', 'failed-setup-invalid-contact'], true)) {
    $publicSupportContact = App\Services\PublicSupportContact::fromConfiguration(match ($mode) {
        'failed-setup-contact' => 'help+setup@example.invalid',
        'failed-setup-invalid-contact' => 'help@example.invalid?subject=SYNTHETIC-PRIVATE',
        default => null,
    });
    $service['status'] = 'provisioning_failed';
    $service['domains'] = [];
} elseif ($mode === 'no-primary') {
    $service['domains'][0]['is_primary'] = 0;
} elseif ($mode === 'ambiguous-primary') {
    $service['domains'][] = array_replace($service['domains'][0], ['id'=>3,'domain_name'=>'second.example.test']);
}
if (str_starts_with($mode, 'attempt-')) {
    $service['status'] = 'queued';
    $service['website'] = null;
    $service['domains'] = [];
    $service['setup_progress'] = match ($mode) {
        'attempt-retry' => App\Services\WebsiteSetupProgress::Retry,
        'attempt-stopped' => App\Services\WebsiteSetupProgress::Stopped,
        'attempt-waiting' => App\Services\WebsiteSetupProgress::Waiting,
        'attempt-unconfirmed' => App\Services\WebsiteSetupProgress::Unconfirmed,
    };
}
$onboarding = (new App\Services\OnboardingService())->serviceChecklist($service);
require dirname(__DIR__, 2) . '/views/customer/service-detail.php';
