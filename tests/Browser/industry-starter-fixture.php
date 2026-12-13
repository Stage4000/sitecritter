<?php

declare(strict_types=1);

use App\Installer\BuilderStarterLibrary;
use Tests\Support\BuilderSocialLinksFixture;
use Tests\Support\BuilderStarterSchema;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderStarterSchema.php';

$fixture = new BuilderSocialLinksFixture();
try {
    $app = $fixture->application();
    BuilderStarterSchema::prepare($app->db()->pdo());
    $sites = [];
    BuilderStarterLibrary::install($app);
    foreach ($app->templates()->activeTemplates() as $definition) {
        $id = (int) $definition['id'];
        $template = $app->templates()->templateWithPages($id);
        if ($template['pages'][0]['content']['version'] !== 2) {
            continue;
        }
        $app->builder()->applyTemplate(1, 10, $id, null);
        $candidate = $app->builder()->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', '');
        foreach ($template['pages'] as $page) {
            $path = trim($page['slug'], '/');
            $sites[] = [
                'name' => $definition['name'], 'path' => $path,
                'demo' => $app->builder()->templatePreview($template, (int) $page['id']),
                'release' => $candidate['files'][($path === '' ? '' : $path . '/') . 'index.html'],
            ];
        }
    }
    echo json_encode($sites, JSON_THROW_ON_ERROR);
} finally {
    $fixture->cleanup();
}
