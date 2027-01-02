<?php

declare(strict_types=1);

// A misspelled review option must never fall back to a continuously running worker.
if (PHP_SAPI !== 'cli' || !isset($argv[0])) {
    exit(64);
}
$args = array_slice($argv, 1);
$once = ($args[0] ?? null) === '--once';
$expected = null;
if ($args !== [] && $args !== ['--once']) {
    if (!$once || count($args) !== 2
        || preg_match('/\A--expect-job=([1-9][0-9]*):([a-z][a-z0-9_.]*)\z/D', $args[1], $match) !== 1
        || (string) (int) $match[1] !== $match[1]) {
        fwrite(STDERR, 'Usage: php bin/worker.php [--once [--expect-job=ID:TYPE]]' . PHP_EOL);
        exit(64);
    }
    $expected = ['id' => (int) $match[1], 'type' => $match[2]];
}

session_start();
$app = require dirname(__DIR__) . '/bootstrap/app.php';
$workerName = php_uname('n') . '-worker';

// Use the same literal dispatch that the rollback preflight inspects.
try {
    $source = @file_get_contents(__FILE__, false, null, 0, 262145);
    if (!is_string($source) || strlen($source) > 262144) {
        throw new RuntimeException('Worker dispatch could not be read.');
    }
    $jobTypes = App\Services\WorkerQueueCompatibility::jobTypes($source);
} catch (Throwable) {
    fwrite(STDERR, 'Worker dispatch could not be verified. No attempt was claimed.' . PHP_EOL);
    exit(78);
}

if ($expected !== null && !in_array($expected['type'], $jobTypes, true)) {
    fwrite(STDERR, 'The reviewed job type is not available in this worker. No attempt was claimed.' . PHP_EOL);
    exit(78);
}

do {
    try {
        $job = $app->queue()->claimNext($workerName, $jobTypes, $expected);
    } catch (App\Services\UnsupportedWorkerJob $blocked) {
        fwrite(STDERR, 'Job #' . $blocked->jobId() . ' requires a compatible worker. No attempt was claimed.' . PHP_EOL);
        exit(78);
    } catch (Throwable) {
        fwrite(STDERR, 'Could not confirm a job claim. Review the queue before restarting the worker.' . PHP_EOL);
        exit(1);
    }

    if ($job === null) {
        if ($expected !== null) {
            fwrite(STDERR, 'The reviewed job is not next for a first attempt. No attempt was claimed.' . PHP_EOL);
            exit(75);
        }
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
        if (!is_array($job['payload'])) {
            throw new App\Services\InvalidJobPayload();
        }

        switch ($job['type']) {
            case 'service.provision':
                $app->provisioning()->handle($job);
                break;
            case 'billing.renewal_sweep':
                $app->billing()->handleRenewalSweep($job);
                break;
            case 'billing.collections_sweep':
                $app->billing()->handleCollectionsSweep();
                break;
            case 'domain.delegation_sweep':
                $app->domains()->handleDelegationSweep($job);
                break;
            case 'domain.verify_delegation':
                $app->domains()->handleDelegationCheck($job);
                break;
            case 'domain.register':
                $app->domains()->handleDomainRegistration($job);
                break;
            case 'domain.renew':
                $app->domains()->handleDomainRenewal($job);
                break;
            case 'domain.sync':
                $app->domains()->handleDomainSync($job);
                break;
            case 'domain.registrar_sync_sweep':
                $app->domains()->handleRegistrarSyncSweep($job);
                break;
            case 'dns.sync_zone':
                $app->dns()->handleZonePublication($job);
                break;
            case 'dns.reconcile_sweep':
                $app->dns()->handleReconciliationSweep($job);
                break;
            case 'ssl.request':
                $app->ssl()->handle($job);
                break;
            case 'ssl.renewal_sweep':
                $app->ssl()->handleRenewalSweep($job);
                break;
            case 'ssl.renew_certificate':
                $app->ssl()->handleRenewCertificate($job);
                break;
            case 'email.mailbox_reconcile_sweep':
                $app->email()->handleMailboxReconciliationSweep($job);
                break;
            case 'forms.deliver':
                $app->formDelivery()->handle($job);
                break;
            case 'notification.deliver':
                $app->notifications()->handleDelivery($job);
                break;
            case 'account.recovery.deliver':
                \App\Services\AccountPasswordRecovery::fromApplication($app)->deliver($job);
                break;
            case 'backup.create':
                $app->backups()->handle($job);
                break;
            case 'backup.daily_sweep':
                $app->backups()->handleDailySweep($job);
                break;
            case 'backup.offsite_replicate':
                $app->backups()->handleOffsiteReplication($job);
                break;
            case 'backup.restore':
                $app->backups()->handleRestore($job);
                break;
            case 'email.mailbox_provision':
                $app->email()->handleMailboxProvision($job);
                break;
            case 'site_import.process':
                $app->imports()->handle($job);
                break;
            case 'service.suspend':
                $app->operations()->handleSuspend($job);
                break;
            case 'service.reactivate':
                $app->operations()->handleReactivate($job);
                break;

            default:
                throw new RuntimeException('Unsupported job type.');
        }

        $accepted = $app->queue()->complete($jobId, $attemptId);
        echo ($accepted ? 'Completed ' : 'Stale completion ignored for ') . $reference . PHP_EOL;
        if ($expected !== null) {
            exit($accepted ? 0 : 1);
        }
    } catch (Throwable $throwable) {
        $retryable = !($throwable instanceof App\Services\InvalidJobPayload)
            && ((int) $job['attempts']) < ((int) $job['max_attempts']);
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
