<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Installer/RecoveryBundle.php';

set_error_handler(static function(int $severity, string $message): never {
    throw new RuntimeException('Recovery I/O failed.');
});

try {
    $bundle = new App\Installer\RecoveryBundle();
    if (($argv[1] ?? '') === 'create' && count($argv) === 6) {
        $result = $bundle->create($argv[2], $argv[3], $argv[4], $argv[5]);
    } elseif (($argv[1] ?? '') === 'verify' && count($argv) === 6) {
        $result = $bundle->verify($argv[2], $argv[3], $argv[4], $argv[5]);
    } else {
        throw new RuntimeException('Usage: php bin/install-recovery.php create STAGING NEW_BUNDLE FROM_COMMIT TARGET_COMMIT | verify BUNDLE MANIFEST_SHA256 FROM_COMMIT TARGET_COMMIT');
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(0);
} catch (Throwable) {
    // File names and exception output may expose private staging/configuration.
    fwrite(STDERR, "Recovery bundle rejected. Check canonical paths, private prepared artifacts, pinned versions, trusted manifest digest and complete inventory. Existing bundles were not replaced. Updates remain disabled.\n");
    exit(1);
}
