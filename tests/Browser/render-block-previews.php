<?php

declare(strict_types=1);

use App\Services\BuilderAuthoredCatalog;
use Tests\Support\BuilderSectionLibraryFixture;

require dirname(__DIR__) . '/bootstrap.php';
require __DIR__ . '/../Support/BuilderSectionLibraryFixture.php';

// Only the offline generator calls this script. Never accept customer blocks or URLs.
$output = $argv[1] ?? '';
if ($output === '' || !is_dir($output) || count(scandir($output) ?: []) !== 2) {
    throw new RuntimeException('Use an empty scratch directory.');
}
$fixture = new BuilderSectionLibraryFixture();
try {
    $catalog = BuilderAuthoredCatalog::snapshot();
    $builder = $fixture->app->builder();
    $entries = [];
    foreach ($catalog as $index => $design) {
        $block = $design['content'];
        $id = $design['id'];
        if (isset($entries[$id]) || $id !== $block['style']['layout']) {
            throw new RuntimeException('Ambiguous Builder preview identity.');
        }
        $html = $builder->sectionPreviewHtml(1, 10, $block);
        if (file_put_contents($output . '/' . $index . '.html', $html) !== strlen($html)) {
            throw new RuntimeException('Incomplete preview document.');
        }
        $entries[$id] = [
            'index' => $index,
            'fingerprint' => hash('sha256', json_encode($block, JSON_THROW_ON_ERROR)),
        ];
    }
    echo json_encode($entries, JSON_THROW_ON_ERROR);
} finally {
    $fixture->close();
}
