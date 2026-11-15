<?php
declare(strict_types=1);

use App\Hosting\PhpFpmPoolConfig;
use App\Hosting\RuntimeTarget;

// Read-only rendering. There is deliberately no apply/start/reload mode.
$arguments = $argv ?? [];
if (PHP_SAPI !== 'cli' || count($arguments) !== 3) {
    fwrite(STDERR, "Usage: php bin/hosting-pool-config.php SERVICE_ID CUSTOMER_ID\n"); exit(64);
}
$ids = [];
foreach (array_slice($arguments, 1) as $argument) {
    if (preg_match('/\A[1-9][0-9]*\z/D', $argument) !== 1
        || filter_var($argument, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        fwrite(STDERR, "A valid service and customer identity are required.\n"); exit(64);
    }
    $ids[] = (int) $argument;
}
try {
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $service = $app->services()->forCustomer($ids[1], $ids[0]);
    if (!$service) { throw new RuntimeException('Service binding not found.'); }
    $target = RuntimeTarget::fromService($service, (string) $app->config('paths.sites'), $service['website'] ?? null);
    fwrite(STDOUT, (new PhpFpmPoolConfig())->render($target));
} catch (Throwable) {
    // Database/provider diagnostics or configuration values are not CLI output.
    fwrite(STDERR, "Unable to render PHP pool configuration; verify trusted service metadata and paths.\n"); exit(1);
}
