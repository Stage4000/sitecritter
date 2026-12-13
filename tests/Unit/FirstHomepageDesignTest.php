<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

return [
    'homepage examples open as editable drafts and render as complete single-page sites' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            $pdo = $app->db()->pdo();
            $pdo->exec('ALTER TABLE templates ADD COLUMN created_at TEXT;
                ALTER TABLE templates ADD COLUMN updated_at TEXT;
                ALTER TABLE template_pages ADD COLUMN seo_title TEXT;
                ALTER TABLE template_pages ADD COLUMN seo_description TEXT;
                ALTER TABLE template_pages ADD COLUMN content_json TEXT;
                ALTER TABLE template_pages ADD COLUMN created_at TEXT;
                ALTER TABLE template_pages ADD COLUMN updated_at TEXT;');
            $layouts = [];
            foreach (['film-society', 'cycle-repair', 'bread-club'] as $design) {
                $json = file_get_contents(dirname(__DIR__, 2) . "/docs/builder-homepages/$design.json");
                $pages = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
                test_assert_count(1, $pages);
                $home = $pages[0];
                $input = $home['content']['sections'];
                $parsed = BuilderBlockStack::parse(json_encode($input, JSON_THROW_ON_ERROR), [], '');
                foreach ($parsed as $index => $section) {
                    test_assert_same($input[$index]['style']['layout'], $section['style']['layout']);
                }
                $layouts[] = $parsed[0]['style']['layout'];
                $id = $app->templates()->createTemplate([
                    'name'=>$design, 'category'=>'Studio', 'description'=>$home['seo_description'],
                    'accent_color'=>$home['content']['theme']['accent'], 'is_active'=>1, 'template_pages_json'=>$json,
                ], null);
                $template = $app->templates()->templateWithPages($id);
                $draft = $app->builder()->createPageDraftForCustomerService(1, 10, (int) $template['pages'][0]['id']);
                test_assert_same($input, $draft['block_stack']);
                $app->builder()->applyTemplate(1, 10, $id, null);
                $release = $app->builder()->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', '');
                $html = $release['files']['index.html'];
                test_assert_true(str_contains($html, $parsed[0]['heading']));
                test_assert_same(1, substr_count($html, '<h1'));
                test_assert_true(str_contains($html, $parsed[count($parsed) - 1]['submit_label']));
            }
            test_assert_count(3, array_unique($layouts));
        } finally {
            $fixture->cleanup();
        }
    },
];
