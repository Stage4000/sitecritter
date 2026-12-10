<?php

declare(strict_types=1);

use App\Services\RawSiteRestoreReview;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_RAW_RESTORE_REVIEW') !== '1') {
    fwrite(STDERR, "Private raw restore review is disabled.\n");
    exit(78);
}
if (count($argv ?? []) !== 1) {
    fwrite(STDERR, "Supply one canonical review record on stdin. No apply mode exists.\n");
    exit(64);
}

try {
    $input = stream_get_contents(STDIN, 4097);
    if (!is_string($input) || strlen($input) > 4096) {
        throw new DomainException('Review input is unavailable.');
    }
    $bytes = rtrim($input, "\r\n");
    $plan = json_decode($bytes, true, 8, JSON_THROW_ON_ERROR);
    // A byte-for-byte canonical input check also refuses duplicate keys,
    // numeric coercion and alternate encodings of prior review records.
    if (!is_array($plan) || json_encode($plan, JSON_THROW_ON_ERROR) !== $bytes) {
        throw new DomainException('A canonical review record is required.');
    }
    require_once dirname(__DIR__) . '/src/Services/RawSiteRestoreReview.php';
    echo json_encode([
        'mode' => 'review_only',
        'review_sha256' => RawSiteRestoreReview::fingerprint($plan),
        'restore_authorized' => false,
    ], JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable) {
    fwrite(STDERR, "Raw restore review rejected. Verify the trusted backup receipt and a distinct destination on the same customer account.\n");
    exit(65);
}
