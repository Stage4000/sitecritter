<?php

declare(strict_types=1);

use App\Http\Request;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

return [
    'Builder page creation validates one source before rendering an editor' => static function (): void {
        with_builder_draft_controller(static function (BuilderDraftControllerApplication $app, BuilderSocialLinksFixture $fixture): void {
            $path = '/services/10/builder/pages/create';
            $request = static fn (array $query): array => builder_draft_response(
                $app->router()->dispatch(new Request('GET', $path, $query, [], '', []), $app)
            );
            $before = (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_pages')->fetchColumn();
            test_assert_same(200, $request(['template_page_id' => ''])['status']);
            $copy = $request(['copy_page_id' => (string) $fixture->contactPageId]);
            test_assert_same(200, $copy['status']);
            test_assert_true(str_contains($copy['body'], 'data-builder-copy-guide'));
            foreach ([
                ['copy_page_id' => ['1']],
                ['copy_revision' => '1'],
                ['copy_page_id' => '1', 'copy_revision' => ['1']],
                ['copy_page_id' => '1', 'copy_revision' => '0'],
                ['copy_page_id' => '1', 'copy_revision' => '01'],
                ['copy_page_id' => '1', 'copy_revision' => (string) PHP_INT_MAX . '0'],
                ['copy_page_id' => (string) PHP_INT_MAX . '0'],
                ['template_page_id' => ['1']],
                ['template_page_id' => '1a'],
                ['copy_page_id' => (string) $fixture->contactPageId, 'template_page_id' => '1'],
            ] as $query) {
                $response = $request($query);
                test_assert_same(302, $response['status']);
                test_assert_same('/services/10/builder', $response['headers']['Location']);
            }
            test_assert_same($before, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
        });
    },
    'copy saved Builder page prefills a separate unpublished draft without changing the source' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $builder = $fixture->application()->builder();
            $sourceId = $builder->createPage(1, 10, [
                'title' => 'Services', 'slug' => '/services', 'seo_title' => 'Services SEO',
                'seo_description' => 'Original description', 'hero_heading' => 'Our services',
                'hero_body' => 'Saved customer-authored content.', 'form_enabled' => '1',
            ], null);
            $pdo = $fixture->application()->db()->pdo();
            $before = (int) $pdo->query('SELECT COUNT(*) FROM website_pages')->fetchColumn();
            $draft = $builder->copyPageDraftForCustomerService(1, 10, $sourceId);
            test_assert_same($before, (int) $pdo->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            test_assert_same('Copy of Services', $draft['page']['title']);
            test_assert_same('/services-2', $draft['page']['slug']);
            test_assert_same(0, $draft['page']['is_homepage']);
            test_assert_same('Services SEO', $draft['page']['seo_title']);
            test_assert_same('Saved customer-authored content.', $draft['editor']['hero_body']);

            $view = new \App\View\View(dirname(__DIR__, 2) . '/views', $fixture->application());
            $form = $view->render('customer/builder-page-form', $draft + ['mode' => 'create']);
            test_assert_true(str_contains($form, 'data-builder-copy-guide'));
            test_assert_true(str_contains($form, 'Saved customer-authored content.'));
            test_assert_true(str_contains($form, 'name="block_stack_json"'));
            test_assert_true(str_contains($form, 'value="/services-2"'));
            $searchEditor = $view->render('customer/builder-page-form', $draft + [
                'mode' => 'create',
                'pixabay' => ['enabled' => true, 'query' => 'garden', 'error' => null, 'results' => []],
            ]);
            test_assert_true(preg_match(
                '#<form id="builder-image-search" method="get" action="/services/10/builder/pages/create">\s*<input type="hidden" name="copy_page_id" value="' . $sourceId . '">#',
                $searchEditor
            ) === 1);
            test_assert_true(str_contains($searchEditor, 'name="pixabay_q" form="builder-image-search"'));
            test_assert_true(str_contains($searchEditor, 'name="copy_revision" value="' . $draft['copied_page_revision'] . '"'));
            $reopened = $builder->copyPageDraftForCustomerService(1, 10, (int) $draft['copied_page_id']);
            test_assert_same($draft['editor'], $reopened['editor']);
            $index = $view->render('customer/builder-index', $builder->websiteForCustomerService(1, 10));
            test_assert_true(str_contains($index, '/builder/pages/create?copy_page_id=' . $sourceId));

            $copyId = $builder->createPage(1, 10, array_merge($draft['page'], $draft['editor']), null);
            $copy = $builder->pageForCustomerService(1, 10, $copyId);
            $source = $builder->pageForCustomerService(1, 10, $sourceId);
            test_assert_same(0, (int) $copy['page']['is_published']);
            test_assert_same(null, $copy['page']['published_revision_id']);
            test_assert_same('/services', $source['page']['slug']);
            test_assert_same('Saved customer-authored content.', $copy['editor']['hero_body']);
            test_assert_true(!is_file($fixture->root . '/published/services-2/index.html'));
        } finally {
            unset($builder, $pdo, $view);
            $fixture->cleanup();
        }
    },
    'Copy links require the revision the owner saw and cannot be reused for previews, members or another customer' => static function (): void {
        with_builder_draft_controller(static function ($app, $fixture): void {
            $path = '/services/10/builder/pages/create';
            $request = static fn (array $query): array => builder_draft_response(
                $app->router()->dispatch(new Request('GET', $path, $query, [], '', []), $app)
            );
            $pdo = $app->db()->pdo();
            $id = $fixture->contactPageId;
            $revision = static fn (): string => (string) $pdo->query(
                'SELECT current_revision_id FROM website_pages WHERE id = ' . $id
            )->fetchColumn();
            $query = ['copy_page_id' => (string) $id, 'copy_revision' => $revision()];
            $copy = $request($query);
            test_assert_same(200, $copy['status']);
            test_assert_same('private, no-store', $copy['headers']['Cache-Control']);
            test_assert_same(404, $request($query + ['design' => 'studio', 'design_preview' => '1'])['status']);
            $app->builder()->saveDraft(1, 10, $id, [
                'title' => 'Newer draft', 'slug' => '/contact', 'hero_body' => 'Newer copy',
            ], 7);
            $changes = static fn (): int => (int) $pdo->query('SELECT total_changes()')->fetchColumn();
            $before = $changes();
            $stale = $request($query);
            test_assert_same(302, $stale['status']);
            test_assert_same('/services/10/builder#builder-pages-heading', $stale['headers']['Location']);
            test_assert_same($before, $changes());
            $query['copy_revision'] = $revision();
            test_assert_same(200, $request($query)['status']);
            $app->signedIn['customer_id'] = 2;
            $foreign = $request($query);
            test_assert_same(302, $foreign['status']);
            test_assert_true(!str_contains($foreign['body'], 'Newer copy'));
            $app->signedIn['customer_id'] = 1;
            $save = $pdo->prepare('UPDATE website_page_revisions SET content_json = ? WHERE id = ?');
            $members = ['mode' => 'members', 'offer_id' => 1, 'offer_revision' => 2, 'visitor_copy' => 'Subscribers only'];
            $save->execute([json_encode([
                'version' => 2, 'page_access' => $members,
                'sections' => [['type' => 'content', 'heading' => 'Reserved article']],
            ], JSON_THROW_ON_ERROR), $revision()]);
            $before = $changes();
            $blocked = $request($query);
            test_assert_same(302, $blocked['status']);
            test_assert_true(!str_contains($blocked['body'], 'Reserved article'));
            $editor = builder_draft_request($app, '/services/10/builder/pages/' . $fixture->homePageId, [], 'GET');
            test_assert_same(200, $editor['status']);
            test_assert_true(!str_contains($editor['body'], 'data-copy-saved-page="' . $id . '"'));
            test_assert_same($before, $changes());
        });
    },
    'Page copies reject unreadable drafts, wrong asset owners and private project placements including held blocks' => static function (): void {
        with_builder_draft_controller(static function ($app, $fixture): void {
            $pdo = $app->db()->pdo();
            $id = $fixture->contactPageId;
            $revision = (int) $pdo->query('SELECT current_revision_id FROM website_pages WHERE id = ' . $id)->fetchColumn();
            $save = $pdo->prepare('UPDATE website_page_revisions SET content_json = ? WHERE id = ?');
            $copy = static fn (): array => $app->builder()->copyPageDraftForCustomerService(1, 10, $id, $revision);
            $private = \App\Services\BuilderPrivateProjectMedia::route(10, str_repeat('a', 32));
            $schema = ['version' => 2, 'sections' => [['type' => 'content', 'heading' => 'Welcome']]];
            foreach ([
                ['page_access' => null], ['version' => 9], ['hide_from_navigation' => 1], ['exclude_from_search' => '0'],
                ['share_card' => false], ['share_card' => '/uploads/service-20/foreign.jpg'],
                ['sections' => [['type' => 'hero', 'image_url' => '/uploads/service-20/foreign.jpg']]],
                ['sections' => [['type' => 'unknown']]], ['sections' => [['type' => 'gallery', 'items' => 'broken']]],
                ['sections' => [['type' => 'hero', 'image_url' => $private]]],
                ['sections' => [['type' => 'cards', 'items' => [['image_url' => $private]]]]],
                ['sections' => [['type' => 'gallery', 'draft_only' => true, 'items' => [$private]]]],
            ] as $invalid) {
                $save->execute([json_encode($invalid + $schema, JSON_THROW_ON_ERROR), $revision]);
                test_assert_throws($copy, RuntimeException::class);
            }
            $index = builder_draft_request($app, '/services/10/builder', [], 'GET');
            test_assert_same(200, $index['status']);
            test_assert_true(str_contains($index['body'], 'Private project pictures stay on this page'));
            test_assert_true(!str_contains($index['body'], 'create?copy_page_id=' . $id));
            $save->execute(['{broken', $revision]);
            test_assert_throws($copy, RuntimeException::class);
        });
    },
    'Long page copies keep legal addresses, inherit the new title and never transfer a homepage marker' => static function (): void {
        with_builder_draft_controller(static function ($app, $fixture): void {
            $builder = $app->builder();
            $slug = '/' . str_repeat('a', 254);
            $title = str_repeat('é', 255);
            $id = $builder->createPage(1, 10, ['title' => $title, 'slug' => $slug, 'hero_heading' => 'Heading'], 7);
            $builder->createPage(1, 10, ['title' => 'Taken', 'slug' => substr($slug, 0, 253) . '-2'], 7);
            $next = $builder->copyPageDraftForCustomerService(1, 10, $id);
            test_assert_same(255, mb_strlen($next['page']['title'], 'UTF-8'));
            test_assert_same(substr($slug, 0, 253) . '-3', $next['page']['slug']);
            test_assert_same('', $next['page']['seo_title']);
            $root = $builder->copyPageDraftForCustomerService(1, 10, $fixture->homePageId);
            test_assert_same(0, $root['page']['is_homepage']);
            test_assert_same('/home-2', $root['page']['slug']);
        });
    },
    'Versioned page saves defend the homepage when an old form submits a stale checkbox or omits it' => static function (): void {
        with_builder_draft_controller(static function ($app, $fixture): void {
            $pdo = $app->db()->pdo();
            $base = '/services/10/builder/pages';
            $home = $fixture->homePageId;
            $data = ['_csrf' => 'synthetic-browser-token', 'title' => 'New heading', 'hero_body' => 'New body'];
            $root = static fn (): array => $pdo->query('SELECT id, slug FROM website_pages WHERE is_homepage = 1')->fetchAll();
            $before = $root();
            $bad = builder_draft_request($app, $base . '/' . $home, $data + ['slug' => '/moved']);
            test_assert_same(422, $bad['status']);
            test_assert_true(str_contains($bad['body'], 'Change the saved homepage'));
            test_assert_same($before, $root());
            test_assert_same(302, builder_draft_request($app, $base . '/' . $home, $data + ['slug' => '/'])['status']);
            test_assert_same(302, builder_draft_request($app, $base . '/' . $fixture->contactPageId,
                $data + ['slug' => '/contact', 'is_homepage' => '1'])['status']);
            test_assert_same(302, builder_draft_request($app, $base, $data + ['slug' => '/fresh', 'is_homepage' => '1'])['status']);
            test_assert_same($before, $root());
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM website_pages WHERE slug = '/fresh' AND is_homepage = 0")->fetchColumn());
        });
    },
    'copy source lookup is scoped to the signed-in customer and website' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $builder = $fixture->application()->builder();
            foreach ([[2, 10, $fixture->homePageId], [1, 10, 999999]] as [$customer, $service, $page]) {
                $blocked = false;
                try {
                    $builder->copyPageDraftForCustomerService($customer, $service, $page);
                } catch (RuntimeException) {
                    $blocked = true;
                }
                test_assert_true($blocked, 'Unauthorized or missing source must not be copied.');
            }
        } finally {
            unset($builder);
            $fixture->cleanup();
        }
    },
];
