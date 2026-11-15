<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Installer/RecoveryFileTree.php';
require_once dirname(__DIR__) . '/src/Installer/CustomSiteMigrationReport.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}
$arguments = $_SERVER['argv'] ?? [];
$source = $arguments[1] ?? null;
$target = $arguments[2] ?? null;
$previous = $arguments[3] ?? null;
if (!is_string($source) || !is_string($target) || ($previous !== null && !is_string($previous)) || count($arguments) > 4) {
    fwrite(STDERR, "Usage: php bin/plan-site-migration.php SOURCE_FIXTURE TARGET_FIXTURE [PREVIOUS_REPORT]\n");
    exit(64);
}

set_error_handler(static function (): never {
    throw new RuntimeException('Migration fixture inspection failed.');
});

try {
    $report = (new App\Installer\CustomSiteMigrationReport())->inspect($source, $target, $previous);
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    exit($report['decision'] === 'blocked' ? 2 : 0);
} catch (Throwable) {
    // Input paths, exception text, and file contents may contain private material.
    fwrite(STDERR, "Dry run blocked. Check the synthetic fixture layout, local paths, export format, and previous report.\n");
    exit(2);
}
