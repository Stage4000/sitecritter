<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
$options = [];
foreach (array_slice($argv ?? [], 1) as $arg) {
    if ($arg === '--workers-stopped' && !isset($options['stopped'])) {
        $options['stopped'] = true;
        continue;
    }
    if (preg_match('/\A--(job|attempt)=([1-9][0-9]*)\z/D', $arg, $matches) === 1
        && !isset($options[$matches[1]])
        && filter_var($matches[2], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) !== false) {
        $options[$matches[1]] = (int) $matches[2];
        continue;
    }
    fwrite(STDERR, "Invalid or duplicate option.\n");
    exit(64);
}
if (!isset($options['stopped'], $options['job'], $options['attempt'])) {
    fwrite(STDERR, "Usage: php bin/quarantine-interrupted-offsite.php --workers-stopped --job=N --attempt=N\n"
        . "Independently stop all workers; this command does not verify process state or retry an upload.\n");
    exit(64);
}
try {
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $app->queue()->quarantineInterruptedOffsite($options['job'], $options['attempt'], true);
    fwrite(STDOUT, "Offsite transfer marked for review. Its saved receipt was preserved and no transfer was retried.\n");
} catch (Throwable) {
    fwrite(STDERR, "Offsite transfer could not be confirmed for review. Check the exact job and attempt.\n");
    exit(75);
}
