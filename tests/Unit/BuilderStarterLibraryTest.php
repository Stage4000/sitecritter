<?php

declare(strict_types=1);

use App\Installer\BuilderStarterLibrary;
use App\Services\BuilderBlockStack;
use Tests\Support\BuilderSocialLinksFixture;
use Tests\Support\BuilderStarterSchema;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderStarterSchema.php';

return [
    'only unmodified bundled starters preview their authored sections and local navigation' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            BuilderStarterSchema::prepare($app->db()->pdo());
            BuilderStarterLibrary::install($app);
            $choices = array_column($app->templates()->activeTemplates(), null, 'name');
            foreach (array_merge(BuilderStarterLibrary::definitions(), [
                ['name' => 'Local Services Starter'], ['name' => 'Restaurant and Cafe Launch'],
            ]) as $definition) {
                $id = (int) $choices[$definition['name']]['id'];
                $template = $app->templates()->templateWithPages($id);
                $sample = $template;
                $targets = ['/templates/' . $id . '/preview', '#contact'];
                foreach ($template['pages'] as $page) {
                    $targets[] = '/templates/' . $id . '/preview?page=' . $page['id'];
                }
                foreach ($template['pages'] as $page) {
                    $html = $app->builder()->templatePreview($template, (int) $page['id']);
                    test_assert_true(str_contains($html, 'Fictional sample content.'));
                    test_assert_true(!str_contains($html, '<form ') && !str_contains($html, '<script'));
                    $dom = new DOMDocument();
                    $dom->loadHTML('<meta charset="utf-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                    $xpath = new DOMXPath($dom);
                    $sections = $page['content']['sections'];
                    $rendered = $xpath->query('//main//*[@data-builder-block]');
                    test_assert_same(count($sections), $rendered->length);
                    foreach ($sections as $index => $section) {
                        $element = $rendered->item($index);
                        test_assert_same($section['style']['layout'], $element->getAttribute('data-layout'));
                        test_assert_true(str_contains($element->textContent, $section['heading']));
                    }
                    foreach ($xpath->query('//a[@href]') as $link) {
                        test_assert_true(in_array($link->getAttribute('href'), $targets, true));
                    }
                }
                test_assert_same($sample, $template);
                $changed = $template;
                $changed['theme']['accent'] = '#010101';
                test_assert_true(str_contains($app->builder()->templatePreview($changed, (int) $template['pages'][0]['id']),
                    'class="template-demo template-demo--'));
                $changed = $template;
                $changed['pages'][2]['seo_title'] = 'PRIVATE_SEARCH_CANARY';
                $preview = $app->builder()->templatePreview($changed, (int) $template['pages'][2]['id']);
                test_assert_true(str_contains($preview, 'class="template-demo template-demo--'));
                test_assert_true(!str_contains($preview, 'PRIVATE_SEARCH_CANARY'));
                $template['pages'][1]['content']['sections'][0]['body'] = 'PRIVATE_EDIT_CANARY';
                $template['pages'][1]['content']['sections'][0]['button']['url'] = 'https://outside.example.invalid/private';
                foreach ($template['pages'] as $page) {
                    $html = $app->builder()->templatePreview($template, (int) $page['id']);
                    test_assert_true(str_contains($html, 'class="template-demo template-demo--'));
                    test_assert_true(!str_contains($html, 'PRIVATE_EDIT_CANARY') && !str_contains($html, 'outside.example.invalid'));
                }
            }
        } finally {
            $fixture->cleanup();
        }
    },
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
            test_assert_count(22, $choices);
            $layouts = [];
            foreach (['Listening Room', 'Pottery Workshop', 'Seasonal Florist', 'Architecture Photography', 'Bread and Pastry School', 'Pre-purchase Car Inspection'] as $name) {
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
                            if (($item['button']['url'] ?? '') === '#contact') {
                                test_assert_count(1, array_filter($sections, static fn (array $s): bool =>
                                    $s['type'] === 'form' && $s['enabled']));
                            } elseif (!empty($item['button']['label'])) {
                                test_assert_true(in_array($item['button']['url'], $slugs, true));
                            }
                        }
                    }
                }
            }
            test_assert_count(6, array_unique($layouts));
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
            $garage = array_column(BuilderStarterLibrary::definitions(), null, 'name')['Neighborhood Auto Repair'];
            $garageId = $app->templates()->createTemplate($garage, null);
            $repair = $app->templates()->templateWithPages($garageId);
            $home = (int) $repair['pages'][0]['id'];
            $preview = $app->builder()->templatePreview($repair, $home);
            test_assert_true(str_contains($preview, 'Repairs on your terms'));
            $existing = $app->templates()->createTemplate(BuilderStarterLibrary::definitions()[0], null);
            $pdo->exec("UPDATE templates SET is_active = 0 WHERE id = $existing;
                UPDATE template_pages SET title = 'Studio edit' WHERE template_id = $existing");
            $read = static fn (string $table): array => $pdo->query("SELECT * FROM $table ORDER BY id")->fetchAll();
            $pages = $read('website_pages');
            $original = $read('template_pages');
            BuilderStarterLibrary::install($app);
            test_assert_count(21, $app->templates()->activeTemplates());
            $choices = $app->templates()->homepageChoices();
            test_assert_count(21, $choices);
            test_assert_true(!in_array($existing, array_column($choices, 'template_id'), true));
            test_assert_true(!str_contains(json_encode($choices, JSON_THROW_ON_ERROR), 'Studio edit'));
            test_assert_same($original, array_slice($read('template_pages'), 0, count($original)));
            test_assert_same($repair, $app->templates()->templateWithPages($garageId));
            test_assert_same($preview, $app->builder()->templatePreview($app->templates()->templateWithPages($garageId), $home));
            $names = array_column($app->templates()->activeTemplates(), 'id', 'name');
            test_assert_same($garageId, (int) $names['Neighborhood Auto Repair']);
            test_assert_true((int) $names['Pre-purchase Car Inspection'] !== $garageId);
            $snapshot = array_map($read, ['templates', 'template_pages', 'audit_logs']);
            BuilderStarterLibrary::install($app);
            test_assert_same($snapshot, array_map($read, ['templates', 'template_pages', 'audit_logs']));
            test_assert_same($pages, $read('website_pages'));
        } finally {
            $fixture->cleanup();
        }
    },
];
