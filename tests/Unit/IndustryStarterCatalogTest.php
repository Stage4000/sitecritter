<?php

declare(strict_types=1);

use App\Services\IndustryStarterCatalog;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

return [
    'optional industry starters use complete internal navigation and render every page as a draft' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            $app->db()->pdo()->exec('DROP TABLE template_pages; DROP TABLE templates;
                CREATE TABLE templates(id INTEGER PRIMARY KEY,name TEXT,category TEXT,description TEXT,theme_json TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT);
                CREATE TABLE template_pages(id INTEGER PRIMARY KEY,template_id INTEGER,title TEXT,slug TEXT,seo_title TEXT,seo_description TEXT,is_homepage INTEGER,sort_order INTEGER,content_json TEXT,created_at TEXT,updated_at TEXT);');
            $definitions = IndustryStarterCatalog::definitions();
            test_assert_same(['Advisory Studio', 'Guesthouse and Local Stay', 'Neighborhood Auto Repair'], array_column($definitions, 'name'));
            foreach ($definitions as $definition) {
                $pages = json_decode($definition['template_pages_json'], true, 32, JSON_THROW_ON_ERROR);
                $slugs = array_column($pages, 'slug');
                test_assert_same(3, count(array_unique($slugs)));
                test_assert_same(1, count(array_filter(array_column($pages, 'is_homepage'))));
                foreach ($pages as $page) {
                    $sections = $page['content']['sections'];
                    test_assert_same(['hero', 'content', 'features'], array_column($sections, 'type'));
                    test_assert_true(in_array($sections[0]['button']['url'], $slugs, true));
                }
                $id = $app->templates()->createTemplate($definition, null);
                $app->builder()->applyTemplate(1, 10, $id, null);
                $saved = $app->builder()->websiteForCustomerService(1, 10)['website']['pages'];
                test_assert_same($slugs, array_column($saved, 'slug'));
                foreach ($saved as $i => $page) {
                    $html = $app->builder()->previewHtml(1, 10, (int) $page['id']);
                    test_assert_true(str_contains($html, e($pages[$i]['content']['sections'][0]['heading'])));
                    test_assert_true(str_contains($html, e($pages[$i]['content']['sections'][0]['button']['label'])));
                }
            }
        } finally {
            gc_collect_cycles();
            $fixture->cleanup();
        }
    },
];
