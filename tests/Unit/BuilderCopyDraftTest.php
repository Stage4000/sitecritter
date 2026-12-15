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
