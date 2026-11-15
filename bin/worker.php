<?php

declare(strict_types=1);

session_start();

$app = require dirname(__DIR__) . '/bootstrap/app.php';

$args = $_SERVER['argv'] ?? $argv ?? [];
$once = in_array('--once', $args, true);
$workerName = php_uname('n') . '-worker';

do {
    $job = $app->queue()->claimNext($workerName);

    if (!$job) {
        if ($once) {
            echo 'No queued jobs.' . PHP_EOL;
            exit(0);
        }

        sleep(2);
        continue;
    }

    echo 'Processing job #' . $job['id'] . ' (' . $job['type'] . ')' . PHP_EOL;

    try {
        switch ($job['type']) {
            case 'service.provision':
                $app->provisioning()->handle($job);
                break;
            case 'billing.renewal_sweep':
                $app->billing()->handleRenewalSweep($job);
                break;
            case 'billing.collections_sweep':
                $app->billing()->handleCollectionsSweep($job);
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
                throw new RuntimeException('Unsupported job type: ' . $job['type']);
        }

        $accepted = $app->queue()->complete((int) $job['id'], (int) ($job['attempt_id'] ?? 0) ?: null);
        echo ($accepted ? 'Completed job #' : 'Stale completion ignored for job #') . $job['id'] . PHP_EOL;
    } catch (Throwable $throwable) {
        $retryable = ((int) $job['attempts']) < ((int) $job['max_attempts']);
        $accepted = $app->queue()->fail(
            (int) $job['id'],
            $throwable->getMessage(),
            $retryable,
            (int) ($job['attempt_id'] ?? 0) ?: null
        );
        echo ($accepted ? 'Failed job #' : 'Stale failure ignored for job #') . $job['id'] . ': ' . $throwable->getMessage() . PHP_EOL;

        if ($once) {
            exit(1);
        }
    }
} while (true);
