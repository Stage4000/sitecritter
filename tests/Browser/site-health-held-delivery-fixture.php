<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';
$held = ($argv[1] ?? null) === 'held';
$service = [
    'id'=>73,'service_type'=>'website_hosting','status'=>'active','parent_hold_service_id'=>$held ? 39 : null,
    'suspension_reason'=>$held ? 'INTERNAL_DO_NOT_DISCLOSE' : null,
    'website'=>['builder_enrolled'=>1,'publish_status'=>'published'],
    'domains'=>[['id'=>2,'is_primary'=>1,'domain_name'=>'custom.example.test','status'=>'ssl_active',
        'delegation_checked_at'=>gmdate('Y-m-d H:i:s')]],
    'certificates'=>[['id'=>4,'domain_id'=>2,'status'=>'active','provider'=>'acme-dns01-certbot',
        'common_name'=>'custom.example.test','issued_at'=>gmdate('Y-m-d H:i:s',time()-3600),
        'expires_at'=>gmdate('Y-m-d H:i:s',time()+ 60*86400)]],
];
$savedConnectionObservation = null;
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body>
<?php require dirname(__DIR__, 2) . '/views/customer/partials/site-health.php'; ?>
<h2 id="website" tabindex="-1">Website details</h2>
</body></html>
