<?php

declare(strict_types=1);

use App\Services\OffsiteSftpTrust;

// Run with the application account after rendering its environment and before
// the first database write. Never open an SFTP connection during installation.
try {
    $app = @require dirname(__DIR__) . '/bootstrap/app.php';
    if ($app->config('backup.offsite_enabled') !== true) {
        throw new RuntimeException('Expected enabled offsite replication.');
    }
    OffsiteSftpTrust::fromApplication($app);
} catch (Throwable) {
    fwrite(STDERR, "Check the offsite SFTP settings and a single readable known_hosts entry for the selected host and port.\n");
    exit(1);
}
