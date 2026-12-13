<?php

declare(strict_types=1);

use App\Services\IndustryStarterCatalog;
use Tests\Support\BuilderSocialLinksFixture;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

$fixture = new BuilderSocialLinksFixture();
try {
    $app = $fixture->application();
    $app->db()->pdo()->exec('DROP TABLE template_pages; DROP TABLE templates;
        CREATE TABLE templates(id INTEGER PRIMARY KEY,name TEXT,category TEXT,description TEXT,theme_json TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT);
        CREATE TABLE template_pages(id INTEGER PRIMARY KEY,template_id INTEGER,title TEXT,slug TEXT,seo_title TEXT,seo_description TEXT,is_homepage INTEGER,sort_order INTEGER,content_json TEXT,created_at TEXT,updated_at TEXT);');
    $sites = [];
    foreach (IndustryStarterCatalog::definitions() as $definition) {
        $id = $app->templates()->createTemplate($definition, null);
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
