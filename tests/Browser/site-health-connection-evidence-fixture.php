<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';

$id = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
if (!in_array($id,[30,31,40,41,42,43,44,45,46,47,48,49,50,51,52,53],true)) { exit(1); }
$host = $id === 53 ? str_repeat(str_repeat('z', 63) . '.', 3) . str_repeat('a', 56) . '.test' : 'custom.example.test';
$service = [
    'id'=>$id,'service_type'=>'website_hosting','product_name'=>'Hosting','name'=>'Synthetic connection website',
    'status'=>'active','billing_status'=>'paid','builder_enabled'=>0,'storage_gb'=>8,'email_accounts'=>0,
    'connection_workspace_available'=>true,'parent_hold_service_id'=>null,
    'suspension_reason'=>null,'suspended_at'=>null,'parent_service'=>null,'website'=>null,
    'backups'=>[],'events'=>[],'dns_records'=>[],'child_services'=>[],'mailboxes'=>[],'mail_forwarders'=>[],
    'dns_nameservers'=>['ns1.example.test','ns2.example.test'],
    'mail_settings'=>['hostname'=>'mail.example.test','imap_port'=>993,'pop_port'=>995,'smtp_port'=>465,'security'=>'SSL/TLS'],
    'domains'=>[['id'=>2,'is_primary'=>1,'domain_name'=>$host,'status'=>'ssl_active',
        'dns_target'=>'203.0.113.1','delegation_checked_at'=>gmdate('Y-m-d H:i:s'),'delegation_error'=>null,
        'registrar_provider'=>null,'registrar_status'=>null,'expires_at'=>null]],
    'certificates'=>[['id'=>1,'domain_id'=>2,'domain_name'=>$host,'common_name'=>$host,'status'=>'active',
        'provider'=>'acme-dns01-certbot','issued_at'=>gmdate('Y-m-d H:i:s',time()-3600),
        'expires_at'=>gmdate('Y-m-d H:i:s',time()+60*86400),'last_error'=>null]],
];
if ($id === 52) {
    $service['backups'] = [['id'=>952,'status'=>'failed','last_error'=>'synthetic private backup error',
        'created_at'=>gmdate('Y-m-d H:i:s',time()-1800),'backup_type'=>'manual','size_bytes'=>null]];
}
$savedConnectionObservation = [
    'id'=>900+$id,'domainId'=>$id === 43 ? 3 : 2,'hostname'=>$id === 41 ? 'former.example.test' : $host,
    'completedAt'=>gmdate('Y-m-d\TH:i:s\Z',time()-(in_array($id,[31,46],true) ? 1200 : 60)), 'stale'=>in_array($id,[31,46],true),
    'dns'=>match($id) { 30,31,52 => 'failed', 49 => 'unavailable', default => 'passed' },
    'tls'=>match($id) { 30,31,49,52 => 'not_checked', 42,45,46,47,48,51,53 => 'passed', 50 => 'unavailable', default => 'failed' },
    'content'=>match($id) { 42 => 'failed', 48,53 => 'passed', default => 'not_checked' },
    'verificationExpired'=>$id === 44,
    'observedCertificateExpired'=>in_array($id,[45,46],true),
    'tlsExpiryAttention'=>in_array($id,[45,47],true),
];
$_SESSION = ['_csrf_token'=>'synthetic-health-evidence'];
$onboarding = (new App\Services\OnboardingService())->serviceChecklist($service);
require dirname(__DIR__, 2) . '/views/customer/service-detail.php';
