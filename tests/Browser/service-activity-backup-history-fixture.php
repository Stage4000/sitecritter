<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
parse_str($argv[1] ?? '', $query);
$activityCategoryInput = $query['activity_category'] ?? null;
$activityPageInput = $query['activity_page'] ?? null;
$service = ['id'=>10, 'events'=>[
    ['event_type'=>'dns_ready','message'=>'Nameserver check','created_at'=>'2026-12-07'],
    ['event_type'=>'raw_hosting_prepaid','message'=>'Initial payment received. Service period awaits verified availability.','created_at'=>'2026-12-07'],
    ['event_type'=>'raw_hosting_prepaid_other','message'=>'Other saved hosting update','created_at'=>'2026-12-07'],
]];
for ($id = 18; $id >= 1; $id--) {
    $service['events'][] = ['event_type'=>'backup_completed','message'=>$id === 2 ? 'Backup created at /srv/private/SYNTHETIC_BACKUP_PATH' : 'Backup #' . $id . ' completed.','created_at'=>'2026-12-06'];
}
?>
<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body><main class="container py-3"><?php require dirname(__DIR__,2) . '/views/customer/partials/service-activity.php'; ?></main></body></html>
