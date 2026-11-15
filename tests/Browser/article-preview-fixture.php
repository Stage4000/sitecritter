<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

$service = ['id' => 10];
$website = ['name' => 'Synthetic Blog preview'];
$canEdit = true;
$workspaceSection = 'articles';
$article = ['id' => 1, 'revision' => 2, 'content' => ['title' => 'Saved article', 'slug' => 'index', 'body' => '']];
$blogAccent = '#124a83';
$releaseCheck = ['missingBody' => true, 'reservedSlug' => true,
    'pagePaths' => ['collision' => null, 'uncheckablePageId' => null]];

echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Saved draft fixture</title></head><body>';
require dirname(__DIR__, 2) . '/views/customer/article-preview.php';
echo '</body></html>';
