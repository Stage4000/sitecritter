<?php
declare(strict_types=1);

$args = $_SERVER['argv'] ?? $argv ?? [];
array_shift($args);
$options = [];
foreach ($args as $arg) {
    if ($arg === '--workers-stopped' && !isset($options['workers_stopped'])) { $options['workers_stopped'] = true; continue; }
    if (preg_match('/^--(job|attempt)=([1-9][0-9]*)$/D', $arg, $match) && !isset($options[$match[1]])
        && filter_var($match[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
        $options[$match[1]] = (int) $match[2]; continue;
    }
    fwrite(STDERR, 'Invalid or duplicate recovery argument.' . PHP_EOL); exit(2);
}
if (!isset($options['workers_stopped'], $options['job'], $options['attempt'])) {
    fwrite(STDERR, 'Usage: php bin/recover-lifecycle-job.php --workers-stopped --job=N --attempt=N' . PHP_EOL
        . 'Stop all workers and confirm no attempt can still execute before asserting --workers-stopped. This command does not stop or verify processes.' . PHP_EOL);
    exit(2);
}
try {
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $status = $app->queue()->recoverInterrupted($options['job'], $options['attempt'], true);
    echo 'Lifecycle job #' . $options['job'] . ' recovery recorded: ' . $status . '. Attempt budget preserved; no runtime effects executed.' . PHP_EOL;
    exit($status === 'queued' ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Lifecycle recovery blocked: ' . $error->getMessage() . PHP_EOL); exit(1);
}
