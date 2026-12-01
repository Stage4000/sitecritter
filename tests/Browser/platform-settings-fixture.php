<?php

declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
$canManageGrants = ($argv[1] ?? '') === 'owner';
$stripePaymentsCredential = $stripeWebhookCredential = $pixabayCredential = $namesiloCredential =
    ['label' => 'Configured · hidden', 'canReplace' => true];
if (($argv[1] ?? '') === 'unavailable') {
    $namesiloCredential = ['label' => 'Unavailable', 'canReplace' => false];
}
$platformName = 'Synthetic Site';
$platformEnvironment = 'Synthetic development';
$namesiloMarkup = '12.50';
$namesiloExampleRates = ['Registration' => ['cost' => '10.00', 'estimate' => '11.25', 'fetched_at' => '2026-12-01 UTC']];
$_SESSION = ['_csrf_token' => 'synthetic-settings-token'];
require dirname(__DIR__, 2) . '/views/admin/platform-settings.php';
