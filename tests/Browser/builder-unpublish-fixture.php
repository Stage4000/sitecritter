<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap.php';

$_SESSION = ['_csrf_token' => 'synthetic-builder-homepage-token'];
$mode = $argv[1] ?? 'published';
$service = ['id' => 317, 'product_name' => 'Website hosting', 'service_type' => 'website_hosting'];
$website = [
    'id' => 23, 'name' => 'Fixture website', 'publish_status' => $mode === 'draft' ? 'draft' : 'published',
    'published_at' => $mode === 'draft' ? null : '2026-12-02 08:00:00',
    'checked_release_binding' => $mode === 'checked',
    'pages' => [], 'theme' => ['business_name' => ''], 'assets' => [], 'import_jobs' => [],
    'recent_submissions' => [], 'available_templates' => [],
];
$authUser = ['roles' => ['customer']];

echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body>';
require dirname(__DIR__, 2) . '/views/customer/builder-index.php';
echo '</body></html>';
