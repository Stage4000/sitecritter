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
if (($query['timeline_fixture'] ?? '') === '1') {
    $service['events'] = [
        ['event_type'=>'dns_ready','message'=>'Recorded after midnight','created_at'=>'2026-12-07T00:15:00Z'],
        ['event_type'=>'website_ready','message'=>'Recorded with local offset','created_at'=>'2026-12-06T19:25:00-05:00'],
        ['event_type'=>'backup_completed','message'=>'Backup #17 completed.','created_at'=>'2026-12-06'],
        ['event_type'=>'domain_changed','message'=>'Saved without a usable date','created_at'=>'2099-12-06'],
        ['event_type'=>'mailbox_failed','message'=>'Synthetic private provider detail','created_at'=>'2026-12-06 12:00:00'],
    ];
}
?>
<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body><main class="container py-3"><?php require dirname(__DIR__,2) . '/views/customer/partials/service-activity.php'; ?></main></body></html>
