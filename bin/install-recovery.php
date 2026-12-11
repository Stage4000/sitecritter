<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Installer/RecoveryBundle.php';
require_once dirname(__DIR__) . '/src/Installer/RecoveryFileTree.php';

set_error_handler(static function(int $severity, string $message): never {
    throw new RuntimeException('Recovery I/O failed.');
});

try {
    $bundle = new App\Installer\RecoveryBundle();
    if (($argv[1] ?? '') === 'create' && count($argv) === 6) {
        $result = $bundle->create($argv[2], $argv[3], $argv[4], $argv[5]);
    } elseif (($argv[1] ?? '') === 'verify' && count($argv) === 6) {
        $result = $bundle->verify($argv[2], $argv[3], $argv[4], $argv[5]);
    } elseif (($argv[1] ?? '') === 'capture-tree' && count($argv) === 4) {
        $result = (new App\Installer\RecoveryFileTree())->capture($argv[2], $argv[3]);
    } elseif (($argv[1] ?? '') === 'verify-tree' && count($argv) === 4) {
        $result = (new App\Installer\RecoveryFileTree())->inspect($argv[2], $argv[3]);
    } elseif (($argv[1] ?? '') === 'restore-tree' && count($argv) === 5) {
        $result = (new App\Installer\RecoveryFileTree())->restore($argv[2], $argv[3], $argv[4]);
    } else {
        throw new RuntimeException('Usage: create STAGING NEW_BUNDLE FROM_COMMIT TARGET_COMMIT | verify BUNDLE SHA256 FROM_COMMIT TARGET_COMMIT | capture-tree SOURCE NEW_ARCHIVE | verify-tree ARCHIVE SHA256 | restore-tree ARCHIVE SHA256 NEW_DESTINATION');
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    if ($error instanceof RuntimeException && $error->getCode() === App\Installer\RecoveryBundle::destinationSpaceErrorCode()) {
        fwrite(STDERR, "Recovery bundle not started: choose a destination with free space for all five artifacts and at least 1 MiB extra.\n");
        exit(1);
    }
    // File names and exception output may expose private staging/configuration.
    fwrite(STDERR, "Recovery operation rejected. Check canonical paths, private prepared artifacts, pinned versions where applicable, trusted manifest digest and complete inventory. Existing destinations were not replaced. Retain partial output for inspection. Updates remain disabled.\n");
    exit(1);
}
