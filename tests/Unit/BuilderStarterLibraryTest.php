<?php

declare(strict_types=1);

use App\Installer\BuilderStarterLibrary;
use App\Services\BuilderBlockStack;
use Tests\Support\BuilderSocialLinksFixture;
use Tests\Support\BuilderStarterSchema;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderStarterSchema.php';

return [
    'illustrations require explicit opt-in for a matching hero' => static function (): void {
        $style = ['layout' => 'hero-document-cover'];
        test_assert_true(!isset(BuilderBlockStack::options($style, 'hero')['illustrated']));
        test_assert_true(!isset(BuilderBlockStack::options($style + ['illustrated' => 'true'], 'hero')['illustrated']));
        $style['illustrated'] = true;
        test_assert_true(isset(BuilderBlockStack::options($style, 'hero')['illustrated']));
        test_assert_true(!isset(BuilderBlockStack::options($style, 'content')['illustrated']));
        $style['layout'] = 'split';
        test_assert_true(!isset(BuilderBlockStack::options($style, 'hero')['illustrated']));
    },
    'a fresh catalog exposes complete editable sites and individual page starters in Builder' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            BuilderStarterSchema::prepare($app->db()->pdo());
            BuilderStarterLibrary::install($app);
            $website = $app->builder()->websiteForCustomerService(1, 10)['website'];
            $choices = array_column($website['available_templates'], null, 'name');
            test_assert_count(19, $choices);
            $layouts = [];
            foreach (['Listening Room', 'Pottery Workshop', 'Seasonal Florist'] as $name) {
                $choice = $choices[$name];
                test_assert_count(3, $choice['page_options']);
                $template = $app->templates()->templateWithPages((int) $choice['id']);
                $slugs = array_column($template['pages'], 'slug');
                foreach ($template['pages'] as $page) {
                    $draft = $app->builder()->createPageDraftForCustomerService(1, 10, (int) $page['id']);
                    $sections = $page['content']['sections'];
                    test_assert_same($sections, $draft['block_stack']);
                    test_assert_same($sections, BuilderBlockStack::parse(json_encode($sections, JSON_THROW_ON_ERROR), [], ''));
                    if ($page['is_homepage']) {
                        $layouts[] = $sections[0]['style']['layout'];
                    }
                    foreach ($sections as $section) {
                        foreach (array_merge([$section], $section['items'] ?? []) as $item) {
                            if (!empty($item['button']['label'])) {
                                test_assert_true(in_array($item['button']['url'], $slugs, true));
                            }
                        }
                    }
                }
            }
            test_assert_count(3, array_unique($layouts));
        } finally {
            $fixture->cleanup();
        }
    },
    'each installed design pairs every draft link with the matching isolated page preview' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            BuilderStarterSchema::prepare($app->db()->pdo());
            BuilderStarterLibrary::install($app);
            $website = $app->builder()->websiteForCustomerService(1, 10)['website'];
            $service = ['id' => 10];
            $mode = 'create';
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/partials/builder-starters.php';
                $html = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $doc = new DOMDocument();
            $doc->loadHTML('<meta charset="utf-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($doc);
            test_assert_same(0, $xpath->query('//form')->length);
            $rows = $xpath->query('//li[@data-starter-page]');
            test_assert_same(count($website['template_page_options']), $rows->length);
            $index = 0;
            foreach ($website['available_templates'] as $template) {
                $id = (int) $template['id'];
                $source = $app->templates()->templateWithPages($id);
                foreach ($template['page_options'] as $option) {
                    $pageId = (int) $option['page_id'];
                    $links = $xpath->query('./a', $rows->item($index++));
                    test_assert_same(2, $links->length);
                    test_assert_same('/services/10/builder/pages/create?template_page_id=' . $pageId, $links->item(0)->getAttribute('href'));
                    test_assert_same('/templates/' . $id . '/preview?page=' . $pageId, $links->item(1)->getAttribute('href'));
                    test_assert_same('noopener noreferrer', $links->item(1)->getAttribute('rel'));
                    test_assert_true($app->builder()->templatePreview($source, $pageId) !== null);
                }
            }
            test_assert_same($website['pages'], $app->builder()->websiteForCustomerService(1, 10)['website']['pages']);
        } finally {
            $fixture->cleanup();
        }
    },
    'an upgrade preserves existing and disabled templates and never reapplies them to sites' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            $pdo = $app->db()->pdo();
            BuilderStarterSchema::prepare($pdo);
            $app->templates()->seedDefaults();
            $existing = $app->templates()->createTemplate(BuilderStarterLibrary::definitions()[0], null);
            $pdo->exec("UPDATE templates SET is_active = 0 WHERE id = $existing;
                UPDATE template_pages SET title = 'Studio edit' WHERE template_id = $existing");
            $read = static fn (string $table): array => $pdo->query("SELECT * FROM $table ORDER BY id")->fetchAll();
            $pages = $read('website_pages');
            $original = $read('template_pages');
            BuilderStarterLibrary::install($app);
            test_assert_count(18, $app->templates()->activeTemplates());
            test_assert_same($original, array_slice($read('template_pages'), 0, count($original)));
            $snapshot = array_map($read, ['templates', 'template_pages', 'audit_logs']);
            BuilderStarterLibrary::install($app);
            test_assert_same($snapshot, array_map($read, ['templates', 'template_pages', 'audit_logs']));
            test_assert_same($pages, $read('website_pages'));
        } finally {
            $fixture->cleanup();
        }
    },
];
