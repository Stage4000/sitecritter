<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$directory = $argv[1] ?? '';
if ($directory === '' || (!is_dir($directory) && !mkdir($directory, 0700, true))) {
    throw new RuntimeException('Provide a writable fixture directory.');
}
$service = ['id' => 10];
$website = ['name' => 'Synthetic private forum'];
$canEdit = true;
$workspaceSection = 'forum';
$before = null;
$nextBefore = null;
$categories = [
    ['id' => 7, 'name' => 'Questions ' . str_repeat('LongName', 30), 'description' => "First line\n<script>window.forumInjected=true</script><img src=x onerror=alert(1)>", 'archived' => false, 'revision' => 1],
    ['id' => 8, 'name' => 'Questions " & <script>', 'description' => '', 'archived' => true, 'revision' => 2],
];
ob_start();
require dirname(__DIR__, 2) . '/views/customer/forum-index.php';
$content = ob_get_clean();
$css = file_get_contents(dirname(__DIR__, 2) . '/public/assets/app.css');
$html = '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Forum acceptance fixture</title><style>' . $css . '</style><main>' . $content . '</main></html>';
if (file_put_contents($directory . '/forum.html', $html) === false) {
    throw new RuntimeException('Unable to write forum fixture.');
}
