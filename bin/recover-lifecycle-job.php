<?php

declare(strict_types=1);

use App\Services\InterruptedLifecycleReview;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

function invalid_recovery_options(): never
{
    fwrite(STDERR, "Review: --review --job=N --attempt=N\n"
        . "Record: --workers-stopped --job=N --attempt=N --effect=none|reconciled|unknown "
        . "--review-sha256=HEX --evidence-sha256=HEX\n"
        . "Stop all workers and confirm the old attempt cannot run. This command does not stop processes.\n");
    exit(2);
}

$options = [];
$args = $_SERVER['argv'] ?? $argv ?? [];
foreach (array_slice($args, 1) as $arg) {
    if (preg_match('/\A--(review|workers-stopped)\z/D', $arg, $match)) {
        $value = true;
    } elseif (preg_match('/\A--(job|attempt)=([1-9][0-9]*)\z/D', $arg, $match)
        && filter_var($match[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
        $value = (int) $match[2];
    } elseif (preg_match('/\A--(effect)=(none|reconciled|unknown)\z/D', $arg, $match)
        || preg_match('/\A--(review-sha256|evidence-sha256)=([0-9a-f]{64})\z/D', $arg, $match)) {
        $value = $match[2];
    } else { invalid_recovery_options(); }
    if (isset($options[$match[1]])) { invalid_recovery_options(); }
    $options[$match[1]] = $value;
}
if (!is_int($options['job'] ?? null) || !is_int($options['attempt'] ?? null)) {
    invalid_recovery_options();
}
if (isset($options['review'])) {
    if (count($options) !== 3) { invalid_recovery_options(); }
} elseif (($options['workers-stopped'] ?? null) !== true || !is_string($options['effect'] ?? null)
    || !is_string($options['evidence-sha256'] ?? null) || !is_string($options['review-sha256'] ?? null)) {
    invalid_recovery_options();
}

try {
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    if (isset($options['review'])) {
        echo json_encode(InterruptedLifecycleReview::read($app, $options['job'], $options['attempt']),
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
        exit(0);
    }
    $status = $app->queue()->recoverInterrupted($options['job'], $options['attempt'], $options['workers-stopped'],
        $options['effect'], $options['evidence-sha256'], $options['review-sha256']);
    echo 'Lifecycle job #' . $options['job'] . ' recovery recorded as ' . $status . ".\n";
    if ($status === 'held') {
        fwrite(STDERR, "Keep the attempt isolated. Reconcile the external effect before another decision.\n");
    }
    exit($status === 'queued' ? 0 : 1);
} catch (Throwable) {
    fwrite(STDERR, "Recovery blocked. Keep workers stopped and review the exact attempt and service again.\n");
    exit(1);
}
