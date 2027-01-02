<?php

declare(strict_types=1);

use App\Services\HostingOfferBudget;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}
require_once dirname(__DIR__) . '/src/Support/UniqueJsonObjectKeys.php';
require_once dirname(__DIR__) . '/src/Services/MailboxSeatReservation.php';
require_once dirname(__DIR__) . '/src/Services/HostingOfferBudget.php';

if (count($_SERVER['argv'] ?? []) !== 1) {
    fwrite(STDERR, "Usage: php bin/review-hosting-offer.php < monthly-budget.json\n");
    exit(64);
}
try {
    $input = stream_get_contents(STDIN, HostingOfferBudget::MAX_BYTES + 1);
    if ($input === false) {
        throw new RuntimeException();
    }
    echo json_encode(HostingOfferBudget::compare($input), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable) {
    fwrite(STDERR, "No comparison. Supply the complete monthly budget in whole USD cents. See docs/hosting-offer-costs.md.\n");
    exit(2);
}
