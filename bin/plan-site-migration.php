<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Installer/RecoveryFileTree.php';
require_once dirname(__DIR__) . '/src/Installer/CustomSiteMigrationReport.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}
$arguments = array_slice($_SERVER['argv'] ?? [], 1);
$reviewedProfiles = ($arguments[0] ?? null) === '--verify-checkpoint';
$verify = $reviewedProfiles || ($arguments[0] ?? null) === '--verify-candidate';
if ($verify) {
    array_shift($arguments);
}
$source = $arguments[0] ?? null;
$target = $arguments[1] ?? null;
$reference = $arguments[2] ?? null;
if (!is_string($source) || !is_string($target) || ($reference !== null && !is_string($reference))
    || ($verify && $reference === null) || count($arguments) > 3) {
    fwrite(STDERR, "Usage: php bin/plan-site-migration.php SOURCE_FIXTURE TARGET_FIXTURE [PREVIOUS_REPORT]\n"
        . "       php bin/plan-site-migration.php --verify-candidate SOURCE_FIXTURE TARGET_FIXTURE EXPECTED_SOURCE_SHA256\n"
        . "       php bin/plan-site-migration.php --verify-checkpoint SOURCE_FIXTURE TARGET_FIXTURE REVIEW_CHECKPOINT_SHA256\n");
    exit(64);
}

set_error_handler(static function (): never {
    throw new RuntimeException('Migration fixture inspection failed.');
});

try {
    $migration = new App\Installer\CustomSiteMigrationReport();
    $report = $verify ? $migration->verifyCandidate($source, $target, $reference, $reviewedProfiles) : $migration->inspect($source, $target, $reference);
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    exit($report['decision'] === 'blocked' ? 2 : 0);
} catch (Throwable) {
    // Input paths, exception text, and file contents may contain private material.
    fwrite(STDERR, $verify
        ? "Candidate verification blocked. Check the local fixture paths, export format, and expected source SHA-256 (64 lowercase hexadecimal characters).\n"
        : "Dry run blocked. Check the synthetic fixture layout, local paths, export format, and previous report.\n");
    exit(2);
}
