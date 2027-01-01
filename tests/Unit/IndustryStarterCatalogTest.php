<?php

declare(strict_types=1);

use App\Installer\BuilderStarterLibrary;
use App\Services\AdvisoryStarter;
use App\Services\AutoRepairStarter;
use App\Services\BuilderBlockStack;
use App\Services\BuilderLibraryMedia;
use App\Services\BuilderReleaseAssets;
use App\Services\IndustryStarterCatalog;
use App\Services\TemplatePreviewContent;
use Tests\Support\BuilderPublicationFixture;
use Tests\Support\BuilderStarterSchema;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

require_once dirname(__DIR__) . '/Support/BuilderStarterSchema.php';

return [
    'existing service starters keep their own local preview after a catalog upgrade without trusting a partial match' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            BuilderStarterSchema::prepare($app->db()->pdo());
            $definitions = array_column(IndustryStarterCatalog::definitions(), null, 'name');
            $originals = ['Neighborhood Auto Repair' => AutoRepairStarter::originalPages(), 'Advisory Studio' => AdvisoryStarter::originalPages()];
            $saved = [];
            foreach ($originals as $name => $pages) {
                $entry = $definitions[$name];
                $entry['template_pages_json'] = json_encode($pages, JSON_THROW_ON_ERROR);
                $id = $app->templates()->createTemplate($entry, null);
                $saved[$name] = $app->templates()->templateWithPages($id);
            }
            BuilderStarterLibrary::install($app);
            foreach ($saved as $name => $template) {
                $id = (int) $template['id'];
                test_assert_same($template, $app->templates()->templateWithPages($id));
                $urls = [];
                foreach ($template['pages'] as $page) {
                    $urls[$page['id']] = '/templates/' . $id . '/preview?page=' . $page['id'];
                }
                foreach ($template['pages'] as $index => $page) {
                    $source = $originals[$name][$index]['content']['sections'][0];
                    $html = $app->builder()->templatePreview($template, (int) $page['id']);
                    test_assert_true(str_contains($html, e($source['heading'])));
                    test_assert_true(str_contains($html, e($source['button']['label'])));
                    test_assert_true(!str_contains($html, '<script') && !str_contains($html, '<form'));
                    if ($index === 0) {
                        test_assert_true(str_contains($html, 'href="' . $urls[$template['pages'][1]['id']] . '"'));
                    }
                }

                $home = (int) $template['pages'][0]['id'];
                $new = json_decode($definitions[$name]['template_pages_json'], true, 512, JSON_THROW_ON_ERROR);
                $mixed = $template;
                $mixed['pages'][1]['content'] = $new[1]['content'];
                test_assert_same(null, TemplatePreviewContent::starter($mixed, $urls, $home));
                $modified = $template;
                $modified['pages'][2]['content']['sections'][0]['heading'] = 'PRIVATE_OWNER_EDIT';
                test_assert_same(null, TemplatePreviewContent::starter($modified, $urls, $home));
                test_assert_true(!str_contains($app->builder()->templatePreview($modified, (int) $template['pages'][2]['id']), 'PRIVATE_OWNER_EDIT'));
                $template['theme']['accent'] = '#225566';
                test_assert_same(null, TemplatePreviewContent::starter($template, $urls, $home));
            }
            test_assert_same(null, $fixture->publication->selected(1, 10));
        } finally {
            $fixture->cleanup();
        }
    },
    'optional industry starters use complete internal navigation and render every page as a draft' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            BuilderStarterSchema::prepare($app->db()->pdo());
            $definitions = IndustryStarterCatalog::definitions();
            test_assert_same(['Advisory Studio', 'Guesthouse and Local Stay', 'Neighborhood Auto Repair',
                'Supper Club and Private Dining', 'Textile Design Studio', 'Walking Holiday Guide'], array_column($definitions, 'name'));
            $homeDesigns = [];
            foreach ($definitions as $definition) {
                $pages = json_decode($definition['template_pages_json'], true, 32, JSON_THROW_ON_ERROR);
                $slugs = array_column($pages, 'slug');
                test_assert_same(3, count(array_unique($slugs)));
                test_assert_same(1, count(array_filter(array_column($pages, 'is_homepage'))));
                $forms = 0;
                foreach ($pages as $page) {
                    $sections = $page['content']['sections'];
                    test_assert_same(2, $page['content']['version']);
                    test_assert_same($sections, BuilderBlockStack::parse(json_encode($sections, JSON_THROW_ON_ERROR), [], ''));
                    test_assert_same($sections[0]['heading'], $page['seo_title']);
                    test_assert_true(trim($page['seo_description']) !== '');
                    if ($page['is_homepage']) {
                        $homeDesigns[] = $sections[0]['style']['layout'];
                    }
                    $targets = $slugs;
                    if (array_filter($sections, static fn (array $section): bool => $section['type'] === 'form' && $section['enabled'])) {
                        $targets[] = '#contact';
                    }
                    test_assert_true(in_array($sections[0]['button']['url'], $targets, true));
                    foreach ($sections as $section) {
                        if ($section['type'] === 'form' && $section['enabled']) {
                            $forms++;
                            test_assert_true(!$section['collect_phone']);
                        }
                        foreach (array_merge([$section], $section['items'] ?? []) as $item) {
                            if (!empty($item['button']['label'])) {
                                test_assert_true(in_array($item['button']['url'], $targets, true));
                            }
                        }
                    }
                }
                test_assert_same(1, $forms);
                $id = $app->templates()->createTemplate($definition, null);
                $template = $app->templates()->templateWithPages($id);
                foreach ($template['pages'] as $source) {
                    $draft = $app->builder()->createPageDraftForCustomerService(1, 10, (int) $source['id']);
                    test_assert_same($source['content']['sections'], $draft['block_stack']);
                }
                $app->builder()->applyTemplate(1, 10, $id, null);
                $saved = $app->builder()->websiteForCustomerService(1, 10)['website']['pages'];
                $review = $fixture->publication->review(1, 10);
                $release = $review['candidate'];
                test_assert_true($release !== null, $definition['name'] . ' must pass the full release review.');
                BuilderReleaseAssets::verify($release);
                test_assert_same($slugs, array_column($saved, 'slug'));
                foreach ($saved as $i => $page) {
                    $html = $app->builder()->previewHtml(1, 10, (int) $page['id']);
                    test_assert_true(str_contains($html, e($pages[$i]['content']['sections'][0]['heading'])));
                    test_assert_true(str_contains($html, e($pages[$i]['content']['sections'][0]['button']['label'])));
                    $path = ltrim($page['slug'] === '/' ? '/index.html' : $page['slug'] . '/index.html', '/');
                    $file = $release['files'][$path];
                    test_assert_true(str_contains($file, e($pages[$i]['content']['sections'][0]['heading'])));
                    test_assert_true(!str_contains($file, '/assets/builder-demos/'));
                    $hero = $pages[$i]['content']['sections'][0];
                    if (!empty($hero['image_url'])) {
                        $bytes = BuilderLibraryMedia::read($hero['image_url']);
                        $asset = 'media/' . hash('sha256', $bytes) . '.webp';
                        test_assert_same($bytes, $release['files'][$asset]);
                        test_assert_true(str_contains($file, 'src="/' . $asset . '"'));
                        test_assert_true(str_contains($file, e(BuilderLibraryMedia::alternative($hero['image_url']))));
                    }
                    test_assert_same(0, (int) $page['is_published']);
                }
            }
            test_assert_same(count($definitions), count(array_unique($homeDesigns)));
            test_assert_same(null, $fixture->publication->selected(1, 10));
        } finally {
            gc_collect_cycles();
            $fixture->cleanup();
        }
    },
];
