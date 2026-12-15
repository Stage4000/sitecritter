<?php

declare(strict_types=1);

use App\Installer\BuilderStarterLibrary;
use Tests\Support\BuilderPublicationFixture;
use Tests\Support\BuilderStarterSchema;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderStarterSchema.php';

$fixture = new BuilderPublicationFixture();
try {
    $app = $fixture->app;
    BuilderStarterSchema::prepare($app->db()->pdo());
    $sites = [];
    $media = [];
    BuilderStarterLibrary::install($app);
    foreach ($app->templates()->activeTemplates() as $definition) {
        $id = (int) $definition['id'];
        $template = $app->templates()->templateWithPages($id);
        if ($template['pages'][0]['content']['version'] !== 2) {
            continue;
        }
        $app->builder()->applyTemplate(1, 10, $id, null);
        $review = $fixture->publication->review(1, 10);
        $candidate = $review['candidate'];
        if ($candidate === null) {
            throw new RuntimeException($definition['name'] . ' failed review ' . json_encode($review['report']['issues'], JSON_THROW_ON_ERROR));
        }
        foreach ($candidate['files'] as $file => $bytes) {
            if (str_starts_with($file, 'media/')) {
                $media['/' . $file] = base64_encode($bytes);
            }
        }
        foreach ($template['pages'] as $page) {
            $path = trim($page['slug'], '/');
            $sites[] = [
                'name' => $definition['name'], 'path' => $path,
                'demo' => $app->builder()->templatePreview($template, (int) $page['id']),
                'release' => $candidate['files'][($path === '' ? '' : $path . '/') . 'index.html'],
            ];
        }
    }
    echo json_encode(['sites' => $sites, 'media' => $media], JSON_THROW_ON_ERROR);
} finally {
    $fixture->cleanup();
}
