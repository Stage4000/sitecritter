<?php

declare(strict_types=1);

use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Single-page industry starter keeps the link review gate and recovers after adding the missing page' => static function (): void {
        $f = new Tests\Support\BuilderPublicationFixture();
        try {
            $app=$f->app;
            $db=$app->db()->pdo();
            $db->exec('DELETE FROM website_page_revisions; DELETE FROM website_pages; DROP TABLE template_pages; DROP TABLE templates;
                  CREATE TABLE templates(id INTEGER PRIMARY KEY,name TEXT,category TEXT,description TEXT,theme_json TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT);
                  CREATE TABLE template_pages(id INTEGER PRIMARY KEY,template_id INTEGER,title TEXT,slug TEXT,seo_title TEXT,seo_description TEXT,is_homepage INTEGER,sort_order INTEGER,content_json TEXT,created_at TEXT,updated_at TEXT);');
            $catalog=array_values(array_filter(App\Services\IndustryStarterCatalog::definitions(), static fn (array $item): bool => str_contains($item['name'],'Supper Club')));
            test_assert_same(1,count($catalog));
            $id=$app->templates()->createTemplate($catalog[0],null);
            $template=$app->templates()->templateWithPages($id);
            $menu=array_values(array_filter($template['pages'], static fn(array $page): bool => $page['slug']==='/menu'));
            test_assert_same(1,count($menu));
            $draft=$app->builder()->createPageDraftForCustomerService(1,10,(int)$menu[0]['id']);
            test_assert_same('/',$draft['page']['slug']);
            $item=$app->builder()->createPage(1,10,array_merge($draft['page'],$draft['editor']),null);
            $html=$app->builder()->previewHtml(1,10,$item);
            test_assert_true(str_contains($html,'Ask about a date')&&str_contains($html,'/gather'),'Saved starter needs to preserve the visible sample link');
            $review=$f->publication->review(1,10);
            test_assert_same(null,$review['candidate']);
            test_assert_true(str_contains(json_encode($review['report']['issues'],JSON_THROW_ON_ERROR),'/gather'));
            $app->builder()->createPage(1,10,['title'=>'Ask about a date','slug'=>'/gather','hero_heading'=>'Make an inquiry','hero_body'=>'Contact our sample dining team.'],null);
            $fixed=$f->publication->review(1,10);
            test_assert_true($fixed['candidate']!==null);
            test_assert_same(null,$f->publication->selected(1,10));
            test_assert_same([],glob($f->source->root.'/published/*'));
            $app->builder()->applyTemplate(1,10,$id,null);
            $full=$f->publication->review(1,10);
            test_assert_true($full['candidate']!==null, 'A whole design must keep its internal template links usable.');
            test_assert_same(null,$f->publication->selected(1,10));
            test_assert_same([],glob($f->source->root.'/published/*'));
        } finally {
            $f->cleanup();
        }
    },
    'create page preserves submitted content metadata ordering and contact form through reload preview and publish' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $input = [
                'title' => 'Synthetic landing', 'slug' => '/landing',
                'seo_title' => 'Synthetic search title', 'seo_description' => 'Synthetic search description.',
                'accent_color' => '#198754', 'hero_heading' => 'Meet our synthetic team',
                'hero_subheading' => 'Friendly local experts.', 'hero_body' => 'A customer-authored introduction.',
                'hero_image_url' => 'https://images.example.test/hero.jpg',
                'button_label' => 'Contact team', 'button_url' => '#contact',
                'content_heading' => 'Our story', 'content_body' => 'A customer-authored story.',
                'features_heading' => 'Our values', 'features_items' => "Helpful\nReliable",
                'gallery_heading' => 'Our work', 'gallery_images' => 'https://images.example.test/gallery.jpg',
                'form_enabled' => '1', 'form_heading' => 'Ask our team', 'form_intro' => 'Tell us about your project.',
                'form_submit_label' => 'Send inquiry', 'form_success_message' => 'Thank you, synthetic customer.',
                'form_layout' => 'stacked', 'form_phone' => 'hidden',
                'section_order' => 'content,hero,features,gallery,form',
            ];
            $pageId = $fixture->application()->builder()->createPage(1, 10, $input, null);
            $app = $fixture->application();
            $context = $app->builder()->pageForCustomerService(1, 10, $pageId);
            foreach (['title', 'slug', 'seo_title', 'seo_description'] as $key) {
                test_assert_same($input[$key], $context['page'][$key], 'Created page metadata must survive reload.');
            }
            foreach ($context['editor'] as $key => $value) {
                $expected = $key === 'features_items' ? implode(PHP_EOL, ['Helpful', 'Reliable']) : $input[$key];
                test_assert_same($expected, $value, 'Created content field lost: ' . $key);
            }
            test_assert_same(1, count($context['page']['revisions']), 'Creation must store one initial revision.');
            test_assert_same(0, (int) $context['page']['is_published']);
            test_assert_same(null, $context['page']['published_revision_id']);
            $preview = $app->builder()->previewHtml(1, 10, $pageId);
            test_assert_true(str_contains($preview, 'Sending is off in preview.'));
            test_assert_true(str_contains($preview, 'Thank you, synthetic customer.'));
            test_assert_true(!str_contains($preview, '/forms/submit/') && !str_contains($preview, '<form '));
            test_assert_true(!is_file($fixture->root . '/published/landing/index.html'), 'Creation and preview must not publish.');
            $app->builder()->publishWebsite(1, 10, null);
            $published = $fixture->publishedHtml('landing/index.html');
            test_assert_true(str_contains($published, 'action="https://platform.example.test/forms/submit/20/' . $pageId . '"'));
            test_assert_true(!str_contains($published, 'Thank you, synthetic customer.'));
            foreach ([$preview, $published] as $html) {
                foreach (['Synthetic search title', 'Synthetic search description.', 'A customer-authored story.',
                    'Meet our synthetic team', 'https://images.example.test/hero.jpg', 'https://images.example.test/gallery.jpg',
                    'Ask our team', 'Send inquiry', 'class="contact-shell contact-shell--stacked"'] as $text) {
                    test_assert_true(str_contains($html, $text), 'Created content missing from rendered output: ' . $text);
                }
                test_assert_true(strpos($html, '<h2>Our story</h2>') < strpos($html, '<h1>Meet our synthetic team</h1>'), 'Created section order must reach rendered output.');
                test_assert_true(!str_contains($html, 'name="phone"'));
            }
        } finally {
            $fixture->cleanup();
        }
    },
    'create page keeps template draft edits rather than substituting the default page' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            $pdo = $app->db()->pdo();
            $pdo->exec('ALTER TABLE template_pages ADD COLUMN content_json TEXT');
            $pdo->exec('ALTER TABLE template_pages ADD COLUMN seo_title TEXT');
            $pdo->exec('ALTER TABLE template_pages ADD COLUMN seo_description TEXT');
            $pdo->exec("INSERT INTO templates VALUES (17, 'Synthetic starter', 'Fixture', '', '{}', 1)");
            $insert = $pdo->prepare('INSERT INTO template_pages (id, template_id, title, slug, is_homepage, sort_order, content_json, seo_title, seo_description) VALUES (19, 17, :title, :slug, 0, 1, :content, :seo_title, :description)');
            $insert->execute([
                'title' => 'Template landing', 'slug' => '/template', 'seo_title' => 'Template SEO', 'description' => 'Template description.',
                'content' => json_encode(['version' => 1, 'theme' => ['accent' => '#198754'], 'sections' => [
                    ['type' => 'hero', 'heading' => 'Template hero', 'body' => 'Template body.'],
                    ['type' => 'form', 'enabled' => true, 'heading' => 'Template contact'],
                ]], JSON_THROW_ON_ERROR),
            ]);
            $draft = $app->builder()->createPageDraftForCustomerService(1, 10, 19);
            $input = array_merge($draft['page'], $draft['editor'], ['hero_heading' => 'Edited starter heading']);
            unset($input['form_enabled']); // The browser omits unchecked checkboxes.
            $pageId = $app->builder()->createPage(1, 10, $input, null);
            $stored = $fixture->application()->builder()->pageForCustomerService(1, 10, $pageId);
            test_assert_same('Edited starter heading', $stored['editor']['hero_heading']);
            test_assert_same('Template body.', $stored['editor']['hero_body']);
            test_assert_same('#198754', $stored['editor']['accent_color']);
            test_assert_same('Template SEO', $stored['page']['seo_title']);
            test_assert_same('Template description.', $stored['page']['seo_description']);
            test_assert_same('', $stored['editor']['form_enabled'], 'Unchecked create form must remain disabled.');
            test_assert_true(!str_contains($fixture->application()->builder()->previewHtml(1, 10, $pageId), 'class="contact-form"'));
            // A secondary template is a valid first page. Keep its source address for context only.
            $pdo->exec('DELETE FROM website_page_revisions; DELETE FROM website_pages');
            $first = $app->builder()->createPageDraftForCustomerService(1, 10, 19);
            test_assert_same('/template', $first['selected_template_page']['page_slug']);
            test_assert_same('/', $first['page']['slug']);
            test_assert_same(1, $first['page']['is_homepage']);
            $app->builder()->createPage(1, 10, array_merge($first['page'], $first['editor']), null);
            $release = $app->builder()->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', '');
            test_assert_true(str_contains($release['files']['index.html'], 'Template hero'));
            $next = $app->builder()->createPageDraftForCustomerService(1, 10, 19);
            test_assert_same('/template', $next['page']['slug']);
            test_assert_same(0, $next['page']['is_homepage']);
        } finally {
            $fixture->cleanup();
        }
    },
    'metadata-only page creation retains starter content and empty seo falls back to page title' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $builder = $fixture->application()->builder();
            $pageId = $builder->createPage(1, 10, ['title' => 'Metadata only', 'slug' => '/metadata', 'seo_title' => '  ', 'seo_description' => '  '], null);
            $context = $fixture->application()->builder()->pageForCustomerService(1, 10, $pageId);
            test_assert_same('Metadata only', $context['editor']['hero_heading']);
            test_assert_same('Metadata only', $context['page']['seo_title']);
            test_assert_same(null, $context['page']['seo_description']);
            test_assert_same('1', $context['editor']['form_enabled']);
            test_assert_same('split', $context['editor']['form_layout']);
            test_assert_same('optional', $context['editor']['form_phone']);
        } finally {
            $fixture->cleanup();
        }
    },
];
