<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Installer/InstallProgress.php';

$path = $argv[1] ?? '/var/lib/unified-hosting-installer/status.json';
try {
    $progress = new App\Installer\InstallProgress();
    $status = $progress->read($path);
    echo $progress->render($status);
    exit($status['state'] === 'failed' ? 1 : 0);
} catch (Throwable) {
    fwrite(STDERR, "Installer status unavailable or invalid. Inspect the root-private installer status file.\n");
    exit(1);
}
