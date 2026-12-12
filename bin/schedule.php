<?php

declare(strict_types=1);

session_start();

$app = require dirname(__DIR__) . '/bootstrap/app.php';
try {
    $queued = (new App\Services\ScheduledSweepAdmission($app))->queueMissing();
} catch (Throwable) {
    fwrite(STDERR, 'Scheduled sweep admission could not be confirmed. Check the queue before retrying.' . PHP_EOL);
    exit(1);
}

if ($queued === null) {
    echo 'Another scheduler is admitting sweep jobs.' . PHP_EOL;
} elseif ($queued === []) {
    echo 'No scheduled jobs were queued.' . PHP_EOL;
} else {
    foreach ($queued as $job) {
        echo 'Queued ' . $job['type'] . ' as job #' . $job['id'] . PHP_EOL;
    }
}

$blogReleases = (new App\Services\BlogCheckedPublication($app))->publishDueSchedules();
if ($blogReleases['selected'] > 0 || $blogReleases['review'] > 0) {
    echo 'Blog releases selected: ' . $blogReleases['selected'] . '. Blog releases needing review: ' . $blogReleases['review'] . '.' . PHP_EOL;
}

try {
    $prunedRecovery = App\Services\AccountPasswordRecovery::fromApplication($app)->pruneExpired();
} catch (Throwable) {
    fwrite(STDERR, 'Expired account recovery cleanup could not be confirmed.' . PHP_EOL);
    exit(1);
}
if ($prunedRecovery > 0) {
    echo 'Expired account recovery records removed: ' . $prunedRecovery . PHP_EOL;
}
