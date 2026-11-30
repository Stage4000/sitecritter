<?php

declare(strict_types=1);

session_start();

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$policy = new App\Services\AutomationSchedulePolicy();
$pendingTypes = $app->queue()->pendingTypes($policy->jobTypes());
$queued = 0;

foreach ($policy->definitionsToQueue($pendingTypes) as $definition) {
    $jobId = $app->queue()->dispatch((string) $definition['type'], (array) $definition['payload'], null);
    $queued++;
    echo 'Queued ' . $definition['type'] . ' as job #' . $jobId . PHP_EOL;
}

if ($queued === 0) {
    echo 'No scheduled jobs were queued.' . PHP_EOL;
}

$blogReleases = (new App\Services\BlogCheckedPublication($app))->publishDueSchedules();
if ($blogReleases['selected'] > 0 || $blogReleases['review'] > 0) {
    echo 'Blog releases selected: ' . $blogReleases['selected'] . '. Blog releases needing review: ' . $blogReleases['review'] . '.' . PHP_EOL;
}
