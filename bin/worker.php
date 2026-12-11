<?php

declare(strict_types=1);

session_start();

$app = require dirname(__DIR__) . '/bootstrap/app.php';

$args = $_SERVER['argv'] ?? $argv ?? [];
$once = in_array('--once', $args, true);
$workerName = php_uname('n') . '-worker';

// The same registry admits and dispatches, so an old worker cannot spend
// an attempt on a job it does not understand or let later work pass it.
$handlers = [
    'service.provision' => static function (array $job) use ($app): void { $app->provisioning()->handle($job); },
    'billing.renewal_sweep' => static function (array $job) use ($app): void { $app->billing()->handleRenewalSweep($job); },
    'billing.collections_sweep' => static function () use ($app): void { $app->billing()->handleCollectionsSweep(); },
    'domain.delegation_sweep' => static function (array $job) use ($app): void { $app->domains()->handleDelegationSweep($job); },
    'domain.verify_delegation' => static function (array $job) use ($app): void { $app->domains()->handleDelegationCheck($job); },
    'domain.register' => static function (array $job) use ($app): void { $app->domains()->handleDomainRegistration($job); },
    'domain.renew' => static function (array $job) use ($app): void { $app->domains()->handleDomainRenewal($job); },
    'domain.sync' => static function (array $job) use ($app): void { $app->domains()->handleDomainSync($job); },
    'domain.registrar_sync_sweep' => static function (array $job) use ($app): void { $app->domains()->handleRegistrarSyncSweep($job); },
    'dns.sync_zone' => static function (array $job) use ($app): void { $app->dns()->handleZonePublication($job); },
    'dns.reconcile_sweep' => static function (array $job) use ($app): void { $app->dns()->handleReconciliationSweep($job); },
    'ssl.request' => static function (array $job) use ($app): void { $app->ssl()->handle($job); },
    'ssl.renewal_sweep' => static function (array $job) use ($app): void { $app->ssl()->handleRenewalSweep($job); },
    'ssl.renew_certificate' => static function (array $job) use ($app): void { $app->ssl()->handleRenewCertificate($job); },
    'email.mailbox_reconcile_sweep' => static function (array $job) use ($app): void { $app->email()->handleMailboxReconciliationSweep($job); },
    'forms.deliver' => static function (array $job) use ($app): void { $app->formDelivery()->handle($job); },
    'notification.deliver' => static function (array $job) use ($app): void { $app->notifications()->handleDelivery($job); },
    'backup.create' => static function (array $job) use ($app): void { $app->backups()->handle($job); },
    'backup.daily_sweep' => static function (array $job) use ($app): void { $app->backups()->handleDailySweep($job); },
    'backup.offsite_replicate' => static function (array $job) use ($app): void { $app->backups()->handleOffsiteReplication($job); },
    'backup.restore' => static function (array $job) use ($app): void { $app->backups()->handleRestore($job); },
    'email.mailbox_provision' => static function (array $job) use ($app): void { $app->email()->handleMailboxProvision($job); },
    'site_import.process' => static function (array $job) use ($app): void { $app->imports()->handle($job); },
    'service.suspend' => static function (array $job) use ($app): void { $app->operations()->handleSuspend($job); },
    'service.reactivate' => static function (array $job) use ($app): void { $app->operations()->handleReactivate($job); },
];
$jobTypes = array_keys($handlers);

do {
    try {
        $job = $app->queue()->claimNext($workerName, $jobTypes);
    } catch (App\Services\UnsupportedWorkerJob $blocked) {
        fwrite(STDERR, 'Job #' . $blocked->jobId() . ' requires a compatible worker. No attempt was claimed.' . PHP_EOL);
        exit(78);
    } catch (Throwable) {
        fwrite(STDERR, 'Could not confirm a job claim. Review the queue before restarting the worker.' . PHP_EOL);
        exit(1);
    }

    if (!$job) {
        if ($once) {
            echo 'No queued jobs.' . PHP_EOL;
            exit(0);
        }

        sleep(2);
        continue;
    }

    $jobId = (int) $job['id'];
    $attemptId = (int) ($job['attempt_id'] ?? 0) ?: null;
    $reference = 'job #' . $jobId . ($attemptId === null ? '' : ' (attempt #' . $attemptId . ')');
    echo 'Processing ' . $reference . PHP_EOL;

    try {
        $handlers[(string) $job['type']]($job);

        $accepted = $app->queue()->complete($jobId, $attemptId);
        echo ($accepted ? 'Completed ' : 'Stale completion ignored for ') . $reference . PHP_EOL;
    } catch (Throwable $throwable) {
        $retryable = ((int) $job['attempts']) < ((int) $job['max_attempts']);
        try {
            $accepted = $app->queue()->fail($jobId, $throwable, $retryable, $attemptId);
        } catch (Throwable) {
            fwrite(STDERR, 'Could not confirm failure recording for ' . $reference . '.' . PHP_EOL);
            exit(1);
        }
        echo ($accepted ? 'Failed ' : 'Stale failure ignored for ') . $reference . '.' . PHP_EOL;

        if ($once) {
            exit(1);
        }
    }
} while (true);
