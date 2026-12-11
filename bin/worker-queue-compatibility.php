<?php

declare(strict_types=1);

use App\Application;
use App\Services\WorkerQueueCompatibility;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (!isset($argv[1]) || count($argv) !== 2) {
    fwrite(STDERR, "Usage: php bin/worker-queue-compatibility.php /absolute/path/to/target/bin/worker.php\n");
    exit(64);
}
try {
    $path = $argv[1];
    if (!str_starts_with($path, '/') || !is_file($path)) {
        throw new RuntimeException('A local regular worker file is required.');
    }
    $target = @file_get_contents($path, false, null, 0, 262145);
    $current = @file_get_contents(__DIR__ . '/worker.php', false, null, 0, 262145);
    if (!is_string($target) || !is_string($current) || max(strlen($current), strlen($target)) > 262144) {
        throw new RuntimeException('Worker source is unavailable or oversized.');
    }
    require_once dirname(__DIR__) . '/src/Services/WorkerQueueCompatibility.php';
    $known = WorkerQueueCompatibility::jobTypes($current);
    $supported = WorkerQueueCompatibility::jobTypes($target);
    /** @var Application $app */
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $report = ['target_worker_sha256'=>hash('sha256', $target)]
        + WorkerQueueCompatibility::inspect($app->db()->pdo(), $known, $supported);
    fwrite(STDOUT, json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
    exit($report['compatible'] ? 0 : 2);
} catch (Throwable) {
    fwrite(STDERR, "Queue compatibility is unverified. Keep workers stopped and review the target release and database.\n");
    exit(75);
}
