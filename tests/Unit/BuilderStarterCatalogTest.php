<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderStarterSchema.php';

/** Real template seed/apply/preview over the existing owned SQLite fixture. */
function builder_starter_catalog_fixture(): array
{
    $fixture = new Tests\Support\BuilderSocialLinksFixture();
    try {
        $app = $fixture->application();$pdo = $app->db()->pdo();
        $pdo->exec('DROP TABLE template_pages; DROP TABLE templates;
            CREATE TABLE templates(id INTEGER PRIMARY KEY,name TEXT,category TEXT,description TEXT,theme_json TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT);
            CREATE TABLE template_pages(id INTEGER PRIMARY KEY,template_id INTEGER,title TEXT,slug TEXT,seo_title TEXT,seo_description TEXT,is_homepage INTEGER,sort_order INTEGER,content_json TEXT,created_at TEXT,updated_at TEXT);');
        $app->templates()->seedDefaults();
        return [$fixture, $app];
    } catch (Throwable $error) { $fixture->cleanup();throw $error; }
}

return [
    'A whole design cannot discard the revisions a selected or withdrawn release needs' => static function (): void {
        $fixture = new Tests\Support\BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $pdo = $app->db()->pdo();
            Tests\Support\BuilderStarterSchema::prepare($pdo);
            $app->templates()->seedDefaults();
            $template = (int) $app->templates()->activeTemplates()[0]['id'];
            $builder = $app->builder();
            $current = static fn (): array => $builder->websiteForCustomerService(1, 10)['website'];
            $session = static fn (): string => App\Services\BuilderReplacementReview::version($current());
            $beforeRelease = $session();
            $selected = $fixture->publish();
            $protect = static function () use ($builder, $template, $pdo, $current, $session): void {
                $snapshot = static fn (): array => [
                    $current()['pages'], $current()['theme_json'],
                    $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn(),
                    $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn(),
                    $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),
                ];
                $before = $snapshot();
                foreach ([$session(), null] as $approval) {
                    test_assert_throws(static fn () => $builder->applyTemplate(1, 10, $template, 1, $approval),
                        RuntimeException::class, 'Add pages');
                    test_assert_true(!$pdo->inTransaction());
                    test_assert_same($before, $snapshot());
                }
            };

            test_assert_throws(static fn () => $builder->applyTemplate(1, 10, $template, 1, $beforeRelease),
                RuntimeException::class, 'Nothing was replaced');
            $protect();
            test_assert_same($selected, $fixture->publication->selected(1, 10)['id']);
            $fixture->publication->withdraw(1, 10, 1, $fixture->revision());
            test_assert_same(null, $fixture->publication->selected(1, 10));
            $protect();
            $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $selected);
            test_assert_same($selected, $fixture->publication->selected(1, 10)['id']);
        } finally {
            $fixture->cleanup();
        }
    },
    'Replacement review refuses unreadable page lists without issuing an approval' => static function (): void {
        foreach ([[], ['pages' => [null]]] as $invalid) {
            test_assert_throws(static fn () => App\Services\BuilderReplacementReview::hasPublicationHistory($invalid),
                RuntimeException::class, 'unavailable for template replacement');
            test_assert_throws(static fn () => App\Services\BuilderReplacementReview::version($invalid),
                RuntimeException::class, 'unavailable for template replacement');
        }
    },
    'Replacing a design protects edits even when the page count and addresses do not change' => static function (): void {
        [$fixture, $app] = builder_starter_catalog_fixture();
        try {
            $builder = $app->builder();
            $pdo = $app->db()->pdo();
            $templateId = (int) $app->templates()->activeTemplates()[0]['id'];
            $website = static fn (): array => $builder->websiteForCustomerService(1, 10)['website'];
            $review = static fn (): string => App\Services\BuilderReplacementReview::version($website());
            $assertHeld = static function (string $version) use ($builder, $website, $templateId, $pdo): void {
                $before = $website();
                $events = $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn();
                test_assert_throws(static fn () => $builder->applyTemplate(1, 10, $templateId, null, $version),
                    RuntimeException::class, 'Nothing was replaced');
                test_assert_true(!$pdo->inTransaction());
                test_assert_same($events, $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
                test_assert_same($before['pages'], $website()['pages']);
                test_assert_same($before['theme_json'], $website()['theme_json']);
            };
            $pageId = $builder->createPage(1, 10, ['title'=>'Workshop', 'slug'=>'/workshop'], null);
            $version = $review();
            $builder->saveDraft(1, 10, $pageId, ['title'=>'Workshop', 'slug'=>'/workshop',
                'content_mode'=>'blocks', 'block_stack_json'=>'[{"type":"content","heading":"Updated workshop","body":"Saved after review."}]'], null);
            $assertHeld($version);
            $version = $review();
            $pdo->exec("UPDATE websites SET theme_json = '{\"accent\":\"#184e46\"}' WHERE id = 20");
            $assertHeld($version);
        } finally { $fixture->cleanup(); }
    },
    'Starter catalog adds distinct event and product workflows without replacing the original six templates' => static function (): void {
        [$fixture, $app] = builder_starter_catalog_fixture();
        try {
            $templates = $app->templates()->activeTemplates();test_assert_count(10, $templates);
            $byName = array_column($templates, null, 'name');
            foreach (['Local Services Starter', 'Nonprofit Storytelling', 'Restaurant and Cafe Launch', 'Freelancer Portfolio Pro', 'Real Estate Listing Starter', 'Fitness Studio Membership', 'Community Event and Workshop', 'Product Launch and Early Access'] as $name) {
                test_assert_true(isset($byName[$name]), 'Missing starter: ' . $name);
            }
            foreach (['Community Event and Workshop' => ['/', '/schedule', '/attend'], 'Product Launch and Early Access' => ['/', '/product', '/early-access']] as $name => $slugs) {
                $template = $app->templates()->templateWithPages((int) $byName[$name]['id']);
                test_assert_same($slugs, array_column($template['pages'], 'slug'));
                test_assert_same(1, array_sum(array_map(static fn (array $p): int => (int) $p['is_homepage'], $template['pages'])));
            }
        } finally { $fixture->cleanup(); }
    },
    'New starter calls to action resolve to an actual page or enabled inquiry form with no external assets' => static function (): void {
        [$fixture, $app] = builder_starter_catalog_fixture();
        try {
            foreach ($app->templates()->activeTemplates() as $summary) {
                if (!in_array($summary['name'], ['Community Event and Workshop', 'Product Launch and Early Access'], true)) { continue; }
                $template = $app->templates()->templateWithPages((int) $summary['id']);$slugs = array_column($template['pages'], 'slug');$forms = 0;
                foreach ($template['pages'] as $page) {
                    $sections = $page['content']['sections'];$hasForm = false;
                    foreach ($sections as $section) {
                        test_assert_true(in_array($section['type'], ['hero', 'content', 'features', 'form'], true));
                        if ($section['type'] === 'form') { test_assert_same(true, $section['enabled']);$hasForm = true;$forms++; }
                    }
                    foreach ($sections as $section) {
                        if ($section['type'] !== 'hero') { continue; }
                        $url = $section['button']['url'];test_assert_true(in_array($url, $slugs, true) || ($url === '#contact' && $hasForm), 'Unresolved starter link: ' . $url);
                    }
                    test_assert_true(!str_contains(json_encode($page['content'], JSON_THROW_ON_ERROR), 'https://'));
                }
                test_assert_same(1, $forms);
            }
        } finally { $fixture->cleanup(); }
    },
    'Actual builder applies and previews all six new template pages using self-contained styles and existing forms' => static function (): void {
        [$fixture, $app] = builder_starter_catalog_fixture();
        try {
            $count = 0;
            foreach ($app->templates()->activeTemplates() as $template) {
                if (!in_array($template['name'], ['Community Event and Workshop', 'Product Launch and Early Access'], true)) { continue; }
                $app->builder()->applyTemplate(1, 10, (int) $template['id'], null);
                $context = $app->builder()->websiteForCustomerService(1, 10);test_assert_same('draft', $context['website']['publish_status']);
                foreach ($context['website']['pages'] as $page) {
                    $html = $app->builder()->previewHtml(1, 10, (int) $page['id']);$count++;
                    test_assert_true(str_contains($html, '<style>') && str_contains($html, '<h1>') && str_contains($html, 'Preview mode'));
                    test_assert_true(!str_contains($html, 'rel="stylesheet"') && !str_contains($html, '<script') && !str_contains($html, '<iframe'));
                    test_assert_same(0, (int) $page['is_published']);
                    if (in_array($page['slug'], ['/attend', '/early-access'], true)) {
                        test_assert_true(str_contains($html, 'Sending is off in preview.'));
                        test_assert_true(!str_contains($html, '/forms/submit/'));
                        test_assert_true(str_contains($html, 'not reserved') || str_contains($html, 'No account, subscription, or access entitlement'));
                    }
                }
            }
            test_assert_same(6, $count);
            test_assert_true(!is_file($fixture->root . '/published/index.html'), 'Applying/previewing must not publish output');
        } finally { $fixture->cleanup(); }
    },
    'Initial seeding is non-destructive and does not overwrite an existing edited catalog' => static function (): void {
        [$fixture, $app] = builder_starter_catalog_fixture();
        try {
            $pdo = $app->db()->pdo();$pdo->exec("UPDATE templates SET description='Owner-edited fixture description' WHERE name='Community Event and Workshop'");
            $before = $pdo->query('SELECT * FROM templates ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $pages = $pdo->query('SELECT * FROM template_pages ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $audit = $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            $app->templates()->seedDefaults();
            test_assert_same($before, $pdo->query('SELECT * FROM templates ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($pages, $pdo->query('SELECT * FROM template_pages ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($audit, $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        } finally { $fixture->cleanup(); }
    },
    'Retail and pet-care starters add six distinct pages with local navigation and one explicit inquiry each' => static function (): void {
        [$fixture, $app] = builder_starter_catalog_fixture();
        try {
            $templates = array_column($app->templates()->activeTemplates(), null, 'name');
            $pdo = $app->db()->pdo();test_assert_same(30, (int) $pdo->query('SELECT COUNT(*) FROM template_pages')->fetchColumn());
            foreach (['Independent Bookshop and Reading Room' => ['/', '/shelves', '/visit'], 'Pet Sitting and Home Visits' => ['/', '/care', '/meet']] as $name => $expected) {
                test_assert_true(isset($templates[$name]));$template = $app->templates()->templateWithPages((int) $templates[$name]['id']);
                test_assert_same($expected, array_column($template['pages'], 'slug'));$forms = 0;
                test_assert_same(1, array_sum(array_column($template['pages'], 'is_homepage')));
                foreach ($template['pages'] as $page) {
                    $sections = $page['content']['sections'];$hasForm = count(array_filter($sections, static fn (array $s): bool => $s['type'] === 'form' && $s['enabled'] === true)) === 1;
                    foreach ($sections as $section) {
                        test_assert_true(in_array($section['type'], ['hero', 'features', 'content', 'form'], true));
                        if ($section['type'] === 'form') { $forms++;test_assert_true(str_contains($section['intro'], 'Do not'));test_assert_true(str_contains($section['success_message'], 'No ')); }
                        if ($section['type'] === 'hero') { test_assert_true(in_array($section['button']['url'], $expected, true) || ($hasForm && $section['button']['url'] === '#contact')); }
                    }
                    test_assert_true(!str_contains(json_encode($page['content'], JSON_THROW_ON_ERROR), '://'));
                }
                test_assert_same(1, $forms);
            }
        } finally { $fixture->cleanup(); }
    },
    'Actual retail and pet-care previews remain drafts with labelled forms and no form submission or output publication' => static function (): void {
        [$fixture, $app] = builder_starter_catalog_fixture();
        try {
            $rendered = 0;$formPages = 0;
            foreach ($app->templates()->activeTemplates() as $template) {
                if (!in_array($template['name'], ['Independent Bookshop and Reading Room', 'Pet Sitting and Home Visits'], true)) { continue; }
                $app->builder()->applyTemplate(1, 10, (int) $template['id'], null);
                $context = $app->builder()->websiteForCustomerService(1, 10);test_assert_same('draft', $context['website']['publish_status']);
                foreach ($context['website']['pages'] as $page) {
                    $html = $app->builder()->previewHtml(1, 10, (int) $page['id']);$rendered++;
                    test_assert_same(0, (int) $page['is_published']);test_assert_same(1, substr_count($html, '<h1>'));test_assert_true(str_contains($html, '<h2>'));
                    test_assert_true(str_contains($html, 'name="viewport" content="width=device-width, initial-scale=1"'));
                    test_assert_true(str_contains($html, 'font-size: clamp(') && str_contains($html, 'flex-wrap: wrap') && str_contains($html, 'repeat(auto-fit, minmax(min(100%, 260px), 1fr))'));
                    test_assert_true(!str_contains($html, '<script') && !str_contains($html, '<iframe') && !str_contains($html, '<img') && !str_contains($html, 'rel="stylesheet"'));
                    if (in_array($page['slug'], ['/visit', '/meet'], true)) {
                        $formPages++;test_assert_true(str_contains($html, 'Sending is off in preview.'));
                        test_assert_true(!str_contains($html, '/forms/submit/'));
                        test_assert_true(str_contains($html, '<button type="button" disabled>'));
                        $document = new DOMDocument();
                        test_assert_true($document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING));
                        $xpath = new DOMXPath($document);
                        $labels = ['name' => 'Name', 'email' => 'Email', 'phone' => 'Phone (optional)', 'message' => 'Message Up to 5,000 characters'];
                        foreach ($labels as $field => $text) {
                            $tag = $field === 'message' ? 'textarea' : 'input';
                            $match = "//label[{$tag}[@name='{$field}']]/span";
                            test_assert_same(1, $xpath->query($match)->length);
                            test_assert_same($text, $xpath->evaluate("normalize-space({$match})"));
                            test_assert_same($field === 'phone' ? 0 : 1, $xpath->query("//label/{$tag}[@name='{$field}' and @required]")->length);
                        }
                        test_assert_true(str_contains($html, 'No book, event place, or order') || str_contains($html, 'No visit, booking, payment, or care agreement'));
                    }
                }
            }
            test_assert_same(6, $rendered);test_assert_same(2, $formPages);
            test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_same([], array_values(array_diff(scandir($fixture->root . '/published'), ['.', '..'])));
        } finally { $fixture->cleanup(); }
    },
    'New starter button accents provide sufficient white-text contrast without adding renderer or asset dependencies' => static function (): void {
        [$fixture, $app] = builder_starter_catalog_fixture();
        try {
            foreach ($app->templates()->activeTemplates() as $template) {
                if (!in_array($template['name'], ['Independent Bookshop and Reading Room', 'Pet Sitting and Home Visits'], true)) { continue; }
                $full = $app->templates()->templateWithPages((int) $template['id']);
                foreach ($full['pages'] as $page) {
                    $hex = $page['content']['theme']['accent'];$linear = [];
                    foreach ([1, 3, 5] as $offset) { $v = hexdec(substr($hex, $offset, 2)) / 255;$linear[] = $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4; }
                    $luminance = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
                    test_assert_true(1.05 / ($luminance + 0.05) >= 4.5, 'White button text must retain 4.5:1 contrast.');
                }
            }
        } finally { $fixture->cleanup(); }
    },
];
