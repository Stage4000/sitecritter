<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$mode = $argv[1] ?? 'populated';
if (!in_array($mode, ['populated', 'empty', 'older', 'payments'], true)) {
    throw new InvalidArgumentException('Unknown synthetic mode.');
}
$website = ['name' => 'Synthetic workshop'];
$service = ['id' => 10, 'service_type' => 'website_hosting'];
$canEdit = true;
$authUser = ['roles' => ['customer']];
$workspaceSection = 'paid-access';
$workspaceOfferIndex = true;
$offersPath = '/services/10/paid-access';
$canAcceptPayments = $mode === 'payments';
$before = $mode === 'older' ? 4 : null;
$nextBefore = $mode === 'populated' ? 2 : null;
$offers = in_array($mode, ['empty', 'older'], true) ? [] : [
    ['id' => 9, 'revision' => 3, 'name' => 'Workshop tutorials', 'amount_minor' => 1250, 'currency' => 'USD', 'term' => 'once'],
    ['id' => 8, 'revision' => 1, 'name' => 'Monthly studio notes', 'amount_minor' => 400, 'currency' => 'USD', 'term' => 'monthly'],
];
$bootstrap = getenv('FORMS_BOOTSTRAP_CSS');
if (!is_string($bootstrap) || !is_file($bootstrap)) {
    throw new RuntimeException('Local Bootstrap CSS is required.');
}
echo '<!doctype html><html lang="en" data-bs-theme="light"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
echo '<style>', file_get_contents($bootstrap), file_get_contents(dirname(__DIR__, 2) . '/public/assets/app.css'),
    file_get_contents(dirname(__DIR__, 2) . '/public/assets/panel-product.css'), '</style>';
echo '<body class="site-product-panel"><main id="sitecritter-app-main">';
require dirname(__DIR__, 2) . '/views/customer/paid-access-index.php';
echo '</main></body></html>';
