<?php

declare(strict_types=1);

use App\Application;
use App\Services\AuthoritativeDnsInventory;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
$args = array_slice($argv ?? [], 1);
$after = 0;
if ($args !== []) {
    $arg = $args[0];
    if (count($args) !== 1 || preg_match('/\A--after-zone=(0|[1-9][0-9]*)\z/D', $arg, $match) !== 1
        || ($after = filter_var($match[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]])) === false) {
        fwrite(STDERR, "Usage: php bin/dns-publication-inventory.php [--after-zone=N]\n");
        exit(64);
    }
}
try {
    /** @var Application $app */
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $report = (new AuthoritativeDnsInventory())->page($app->db()->pdo(), $after);
    fwrite(STDOUT, json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
    exit($report['findings'] === [] ? 0 : 2);
} catch (Throwable) {
    fwrite(STDERR, "Saved DNS inventory is unavailable; no review was confirmed.\n");
    exit(75);
}
