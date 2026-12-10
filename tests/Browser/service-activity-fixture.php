<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
parse_str($argv[1] ?? '', $query);
$activityCategoryInput = $query['activity_category'] ?? null;
$activityPageInput = $query['activity_page'] ?? null;
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER);
    CREATE TABLE service_events(id INTEGER PRIMARY KEY, service_id INTEGER,event_type TEXT,message TEXT,created_at TEXT);
    INSERT INTO services VALUES(10,1),(11,2);
    INSERT INTO service_events VALUES(19,10,'dns_ready','Nameserver check','2026-12-07'),
        (20,11,'backup_completed','Foreign backup is not part of this history','2026-12-07');");
$event = $pdo->prepare("INSERT INTO service_events VALUES(?,10,?,?,'2026-12-06')");
for ($id = 1; $id <= 18; $id++) {
    $event->execute([$id, $id === 2 ? 'backup_completed' : 'backup_queued',
        $id === 2 ? 'Backup created at /srv/private/SYNTHETIC_PAGED_BACKUP_PATH' : 'Backup receipt '.$id]);
}
$pdo->exec('PRAGMA query_only=ON');
$service = ['id'=>10];
$serviceActivity = \App\Services\ServiceActivity::storedPage($pdo, 1, 10, $activityCategoryInput, $activityPageInput);
?>
<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body><main class="container py-3"><?php require dirname(__DIR__,2) . '/views/customer/partials/service-activity.php'; ?></main></body></html>
