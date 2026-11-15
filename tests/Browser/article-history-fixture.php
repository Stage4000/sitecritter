<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
$_SESSION = ['_csrf_token' => 'synthetic-history-token'];
$service = ['id' => 10];
$website = ['name' => 'Synthetic Blog'];
$canEdit = true;
$workspaceSection = 'articles';
$article = ['id' => 1, 'content' => ['title' => 'Saved title']];
$values = ['title' => 'Saved title', 'body' => 'Saved message'];
$revision = 1;
$notice = '';
$unsaved = false;
$assets = [];
$revisions = [];
echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Article history fixture</title></head><body>';
require dirname(__DIR__, 2) . '/views/customer/article-editor.php';
echo '</body></html>';
