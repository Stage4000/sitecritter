<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}
require_once dirname(__DIR__) . '/src/Support/UniqueJsonObjectKeys.php';
require_once dirname(__DIR__) . '/src/Installer/LegacyPlanParity.php';

use App\Installer\LegacyPlanParity;

$arguments = array_slice($_SERVER['argv'] ?? [], 1);
$checkpoint = null;
if ($arguments !== []) {
    if (count($arguments) !== 2 || $arguments[0] !== '--expected-source'
        || preg_match('/\A[a-f0-9]{64}\z/D', $arguments[1]) !== 1) {
        fwrite(STDERR, "Usage: php bin/review-legacy-plan-parity.php [--expected-source SHA256] < observations.json\n");
        exit(64);
    }
    $checkpoint = $arguments[1];
}
try {
    $input = stream_get_contents(STDIN, LegacyPlanParity::MAX_BYTES + 1);
    if ($input === false) { throw new RuntimeException(); }
    $result = LegacyPlanParity::review($input, $checkpoint);
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
    exit($result['decision'] === 'matched' ? 0 : 2);
} catch (Throwable) {
    fwrite(STDERR, "Parity review blocked: provide only valid, bounded redacted observations. No changes were made.\n");
    exit(2);
}
