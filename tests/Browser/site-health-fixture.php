<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';
$_SESSION = ['_csrf_token'=>'synthetic-health-token'];
$id = match ($argv[1] ?? '') {
    '902' => 902,
    '21' => 21,
    '22' => 22,
    '23' => 23,
    '24' => 24,
    '25' => 25,
    '26' => 26,
    '27' => 27,
    '28' => 28,
    '29' => 29,
    '30' => 30,
    '31' => 31,
    '32' => 32,
    '33' => 33,
    '34' => 34,
    '35' => 35,
    '36' => 36,
    '37' => 37,
    '38' => 38,
    '39' => 39,
    '40' => 40,
    '41' => 41,
    default => 10,
};
$service = ['id'=>$id,'product_name'=>'Hosting','name'=>'Synthetic website '.$id,'service_type'=>'website_hosting',
    'status'=>'runtime_ready','billing_status'=>'paid','storage_gb'=>5,'email_accounts'=>0,'builder_enabled'=>1,
    'suspension_reason'=>null,'suspended_at'=>null,'parent_service'=>null,'website'=>null,'backups'=>[],
    'events'=>[],'domains'=>[],'dns_records'=>[],'certificates'=>[],'child_services'=>[],'mailboxes'=>[],
    'mail_forwarders'=>[],'mail_settings'=>['hostname'=>'mail.example.test','imap_port'=>993,'pop_port'=>995,'smtp_port'=>465,'security'=>'SSL/TLS'],
    'dns_nameservers'=>['ns1.example.test','ns2.example.test']];
if (in_array($id, [10, 32, 34, 39], true)) {
    $service['domains'] = [['id'=>2,'is_primary'=>1,'domain_name'=>'synthetic.example.test','status'=>'pending_dns',
        'dns_target'=>'203.0.113.1','delegation_checked_at'=>gmdate('Y-m-d H:i:s',time()-172800),
        'delegation_error'=>null,'registrar_provider'=>null,'registrar_status'=>null,'expires_at'=>null]];
    $service['certificates'] = [['id'=>1,'domain_id'=>2,'domain_name'=>'synthetic.example.test','common_name'=>'synthetic.example.test',
        'status'=>'pending','provider'=>'internal-simulated','issued_at'=>null,'expires_at'=>null,'last_error'=>null]];
    $service['website'] = ['id'=>1,'builder_enrolled'=>1,'publish_status'=>'failed','site_path'=>'/synthetic/unpublished','pages'=>[]];
    $service['backups'] = [['id'=>1,'status'=>'completed','backup_type'=>'manual','completed_at'=>gmdate('Y-m-d H:i:s',time()-3600),
        'created_at'=>gmdate('Y-m-d H:i:s',time()-3600),'storage_path'=>'/synthetic/backup','size_bytes'=>123,'last_error'=>null,
        'content_summary'=>['has_website'=>true,'coverage'=>App\Services\BackupRecoveryScope::coverage(true),
            'integrity'=>['sha256'=>str_repeat('a',64),'size_bytes'=>123]]]];
}
if ($id === 34) {
    $service['website']['publish_status'] = 'published';
    array_unshift($service['backups'], ['id'=>2,'status'=>'failed','backup_type'=>'manual','completed_at'=>null,
        'created_at'=>gmdate('Y-m-d H:i:s',time()-240),'storage_path'=>null,'size_bytes'=>null,'last_error'=>'PRIVATE_BACKUP_FAILURE']);
    if (($argv[2] ?? '') !== '') {
        // A burst of newer records arrives between the overview and exact lookup.
        for ($later = 3; $later <= 14; $later++) {
            array_unshift($service['backups'], ['id'=>$later,'status'=>'queued','backup_type'=>'manual','completed_at'=>null,
                'created_at'=>gmdate('Y-m-d H:i:s',time()-120),'storage_path'=>null,'size_bytes'=>null,'last_error'=>null]);
        }
    }
}
if ($id === 39) {
    $service['website']['publish_status'] = 'published';
    // The older request completed later, after a retry.
    $service['backups'][0]['created_at'] = gmdate('Y-m-d H:i:s', time()-10800);
    array_unshift($service['backups'], ['id'=>2,'status'=>'completed','backup_type'=>'manual',
        'completed_at'=>gmdate('Y-m-d H:i:s',time()-7300),'created_at'=>gmdate('Y-m-d H:i:s',time()-9000),
        'storage_path'=>'/synthetic/conflicting-backup','size_bytes'=>124,'last_error'=>null,
        'content_summary'=>$service['backups'][0]['content_summary']]);
    $service['backup_restores'] = [
        ['id'=>73,'service_id'=>39,'backup_id'=>1,'status'=>'failed','created_at'=>'2026-12-09 21:00:00',
            'requested_by_name'=>'Fixture owner','last_error'=>'PRIVATE_RESTORE_FIXTURE'],
        ['id'=>74,'service_id'=>39,'backup_id'=>2,'status'=>'completed','created_at'=>'2026-12-09 21:01:00',
            'requested_by_name'=>'Fixture owner'],
    ];
    $restoreReferenceInput = $argv[4] ?? null;
}
$backupReferenceInput = $argv[2] ?? null;
if ($id === 22) {
    $service['builder_enabled'] = 0;
    $service['website'] = ['id'=>2,'builder_enrolled'=>1,'publish_status'=>'unpublished',
        'published_at'=>gmdate('Y-m-d H:i:s',time()-1800),'site_path'=>'/synthetic/unpublished','pages'=>[]];
}
if ($id === 902) {
    $service['events'] = [['event_type'=>'raw_hosting_prepaid','message'=>'Synthetic prepared website.','created_at'=>'2026-12-08 12:00:00']];
}
if ($id === 23) {
    $service['status'] = 'active';
    $service['builder_enabled'] = 0;
    $service['website'] = ['id'=>3,'builder_enrolled'=>0,'publish_status'=>'failed','site_path'=>'/synthetic/existing-site','pages'=>[]];
}
if (in_array($id, [24, 25, 26, 27, 28, 29, 30, 31, 33, 35, 36, 37, 38, 40, 41], true)) {
    $service['status'] = 'active';
    $service['domains'] = [['id'=>2,'is_primary'=>1,'domain_name'=>'custom.example.test','status'=>'ssl_active',
        'dns_target'=>'203.0.113.1','delegation_checked_at'=>gmdate('Y-m-d H:i:s'),
        'delegation_error'=>null,'registrar_provider'=>null,'registrar_status'=>null,'expires_at'=>null]];
    $service['certificates'] = [['id'=>1,'domain_id'=>$id === 25 ? 3 : 2,
        'domain_name'=>'custom.example.test','common_name'=>match ($id) { 37 => 'former.example.test', 38 => null, default => 'custom.example.test' },'status'=>'active',
        'provider'=>match ($id) { 26 => 'internal-simulated', 27 => 'legacy-issuer', default => 'acme-dns01-certbot' },'issued_at'=>gmdate('Y-m-d H:i:s',time()-3600),
        'expires_at'=>gmdate('Y-m-d H:i:s',time()+86400*(in_array($id, [24, 30], true) ? 1 : 60)),'last_error'=>null]];
}
if ($id === 37) {
    $service['certificates'][0]['issued_at'] = gmdate('Y-m-d H:i:s',time()-2*86400);
    $service['certificates'][0]['expires_at'] = gmdate('Y-m-d H:i:s',time()-86400);
    $service['certificates'][0]['last_error'] = 'PRIVATE_STALE_CERTIFICATE_DETAIL';
}
if ($id === 38) {
    $service['certificates'][0]['status'] = 'pending';
}
if ($id === 33) {
    $managedRenewalWindow = 'auto';
    if (($argv[4] ?? '') === 'renewal_hold') {
        $service['suspension_reason'] = 'PRIVATE_RENEWAL_HOLD';
    }
    if (($argv[4] ?? '') === 'renewal_domain_pending') {
        $service['domains'][0]['status'] = 'pending_dns';
    }
    $service['domains'][0]['delegation_checked_at'] = gmdate('Y-m-d H:i:s',time()-2*86400);
    $service['certificates'][0]['issued_at'] = gmdate('Y-m-d H:i:s',time()-20*86400);
    $service['certificates'][0]['expires_at'] = gmdate('Y-m-d H:i:s',time()+25*86400);
}
if ($id === 28 || $id === 29) {
    $savedConnectionObservation = ['id'=>900 + $id, 'completedAt'=>'2026-12-06T21:30:00Z','stale'=>$id === 29,
        'dns'=>'passed','tls'=>'unavailable','content'=>'not_checked'];
}
if (in_array($id, [30, 31, 32], true)) {
    $savedConnectionObservation = ['id'=>900 + $id, 'completedAt'=>'2026-12-06T21:30:00Z','stale'=>$id === 31,
        'dns'=>'failed','tls'=>'not_checked','content'=>'failed'];
}
if (in_array($id, [35, 36], true)) {
    $service['status'] = 'active';
    $savedConnectionObservation = ['id'=>900 + $id, 'completedAt'=>'2026-12-06T21:30:00Z',
        'stale'=>$id === 36, 'dns'=>'passed', 'tls'=>'passed', 'content'=>'passed',
        'tlsExpiresAt'=>'2026-12-07T12:00:00Z', 'tlsExpiryAttention'=>$id === 35];
}
$service['connection_workspace_available'] = $id !== 40;
if ($id === 40 || $id === 41) {
    $service['status'] = 'active';
    $service['parent_hold_service_id'] = $id === 41 ? 42 : null;
    $savedConnectionObservation = ['id'=>900 + $id, 'completedAt'=>'2026-12-06T21:30:00Z','stale'=>false,
        'dns'=>'failed','tls'=>'not_checked','content'=>'failed'];
}
$publicationView = $argv[3] ?? '';
// The general health fixture exercises saved records whose plan no longer includes Builder.
if ($id === 10 && $publicationView === '') { $service['builder_enabled'] = 0; }
if ($id === 24 && in_array($publicationView, ['cert-missing-issued','cert-future-issued','cert-inverted-dates'], true)) {
    $service['certificates'][0]['issued_at'] = match ($publicationView) {
        'cert-missing-issued' => null,
        'cert-future-issued' => gmdate('Y-m-d H:i:s',time()+3600),
        default => gmdate('Y-m-d H:i:s',time()-3600),
    };
    if ($publicationView === 'cert-inverted-dates') {
        $service['certificates'][0]['expires_at'] = gmdate('Y-m-d H:i:s',time()-7200);
    }
}
$onboarding = (new App\Services\OnboardingService())->serviceChecklist($service);
echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Health fixture</title><body class="site-product-panel">';
if ($publicationView === 'builder' && $id === 10) {
    $website = $service['website'] + ['name'=>$service['name'],'published_at'=>null,
        'theme'=>['business_name'=>''],'assets'=>[],'import_jobs'=>[],'recent_submissions'=>[],'available_templates'=>[]];
    $authUser = ['roles'=>['customer']];
    require dirname(__DIR__,2).'/views/customer/builder-index.php';
} else {
    if (($argv[4] ?? '') === 'expiry' && ($id === 40 || $id === 41)) {
        $service['status'] = 'active';
        $service['connection_workspace_available'] = true;
        $service['parent_hold_service_id'] = null;
        $savedConnectionObservation = ['id'=>900 + $id, 'completedAt'=>'2026-12-06T21:30:00Z',
            'stale'=>false, 'dns'=>'passed', 'tls'=>'passed', 'content'=>$id === 40 ? 'failed' : 'passed'];
        if ($id === 40) {
            $savedConnectionObservation['verificationExpired'] = true;
        } else {
            $savedConnectionObservation += ['tlsExpiresAt'=>'2026-12-06T21:40:00Z',
                'tlsExpiryAttention'=>true, 'observedCertificateExpired'=>true];
        }
        $onboarding = (new App\Services\OnboardingService())->serviceChecklist($service);
    }
    if (($argv[4] ?? '') === 'recorded-hold' && $id === 41) {
        $service['parent_hold_service_id'] = null;
        $service['suspension_reason'] = 'Fixture delivery hold';
    }
    if (isset($savedConnectionObservation)) {
        $savedConnectionObservation += ['domainId'=>2, 'hostname'=>$service['domains'][0]['domain_name']];
    }
    require dirname(__DIR__,2).'/views/customer/service-detail.php';
}
echo '</body></html>';
