<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Installer/RecoveryBundle.php';
require_once dirname(__DIR__) . '/src/Installer/RecoveryFileTree.php';

set_error_handler(static function(int $severity, string $message): never {
    throw new RuntimeException('Recovery I/O failed.');
});

try {
    $bundle = new App\Installer\RecoveryBundle();
    $argv = $argv ?? [];
    $command = $argv[1] ?? '';
    if ($command === 'create' && count($argv) === 6) {
        $result = $bundle->create($argv[2], $argv[3], $argv[4], $argv[5]);
    } elseif ($command === 'verify' && count($argv) === 6) {
        $result = $bundle->verify($argv[2], $argv[3], $argv[4], $argv[5]);
    } elseif (in_array($command, ['capture-tree', 'plan-capture-tree', 'restore-tree', 'plan-restore-tree'], true)) {
        $restore = str_ends_with($command, 'restore-tree');
        $planOnly = str_starts_with($command, 'plan-');
        $count = $restore ? 5 : 4;
        $reserve = 0;
        if (count($argv) === $count + 1 && preg_match('/^--keep-free-bytes=(0|[1-9][0-9]*)$/D', $argv[$count], $match)) {
            $reserve = filter_var($match[1], FILTER_VALIDATE_INT);
            if ($reserve === false) {
                throw new RuntimeException('Invalid recovery reserve.');
            }
        } elseif (count($argv) !== $count) {
            throw new RuntimeException('Invalid tree operation.');
        }
        $tree = new App\Installer\RecoveryFileTree();
        $result = $restore
            ? $tree->restore($argv[2], $argv[3], $argv[4], $reserve, $planOnly)
            : $tree->capture($argv[2], $argv[3], $reserve, $planOnly);
    } elseif ($command === 'verify-tree' && count($argv) === 4) {
        $result = (new App\Installer\RecoveryFileTree())->inspect($argv[2], $argv[3]);
    } else {
        throw new RuntimeException('Usage: create STAGING NEW_BUNDLE FROM_COMMIT TARGET_COMMIT | verify BUNDLE SHA256 FROM_COMMIT TARGET_COMMIT | [plan-]capture-tree SOURCE NEW_ARCHIVE [--keep-free-bytes=N] | verify-tree ARCHIVE SHA256 | [plan-]restore-tree ARCHIVE SHA256 NEW_DESTINATION [--keep-free-bytes=N]');
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(($result['status'] ?? '') === 'insufficient_space' ? 2 : 0);
} catch (Throwable $error) {
    if ($error instanceof RuntimeException && $error->getCode() === App\Installer\RecoveryFileTree::destinationSpaceErrorCode()) {
        fwrite(STDERR, "File recovery not started. Check destination space and the requested reserve with plan-capture-tree or plan-restore-tree.\n");
        exit(1);
    }
    if ($error instanceof RuntimeException && $error->getCode() === App\Installer\RecoveryBundle::destinationSpaceErrorCode()) {
        fwrite(STDERR, "Recovery bundle not started: choose a destination with free space for all five artifacts and at least 1 MiB extra.\n");
        exit(1);
    }
    // File names and exception output may expose private staging/configuration.
    fwrite(STDERR, "Recovery operation rejected. Check canonical paths, private prepared artifacts, pinned versions where applicable, trusted manifest digest and complete inventory. Existing destinations were not replaced. Retain partial output for inspection. Updates remain disabled.\n");
    exit(1);
}
