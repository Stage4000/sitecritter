<?php

declare(strict_types=1);

use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

return [
    'first blank page still suggests the homepage without creating stored content' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            $app->db()->pdo()->exec('DELETE FROM website_page_revisions; DELETE FROM website_pages');
            $draft = $app->builder()->createPageDraftForCustomerService(1, 10);
            test_assert_same('/', $draft['page']['slug']);
            test_assert_same(1, $draft['page']['is_homepage']);
            test_assert_same('', $draft['page']['title']);
            test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            test_assert_true(!is_file($fixture->root . '/published/index.html'));
        } finally {
            $fixture->cleanup();
        }
    },
    'additional blank pages suggest free slugs across repeated creation without replacing the homepage' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $builder = $fixture->application()->builder();
            foreach (['/new-page', '/new-page-2', '/new-page-3'] as $slug) {
                $draft = $builder->createPageDraftForCustomerService(1, 10);
                test_assert_same($slug, $draft['page']['slug']);
                test_assert_same(0, $draft['page']['is_homepage']);
                test_assert_same('', $draft['page']['title']);
                $id = $builder->createPage(1, 10, array_merge($draft['page'], $draft['editor'], [
                    'title' => 'Authored additional page', 'hero_heading' => 'Authored hero', 'hero_body' => 'Authored page body.',
                ]), null);
                $stored = $fixture->application()->builder()->pageForCustomerService(1, 10, $id);
                test_assert_same($slug, $stored['page']['slug']);
                test_assert_same('Authored page body.', $stored['editor']['hero_body']);
            }
            $pdo = $fixture->application()->db()->pdo();
            test_assert_same($fixture->homePageId, (int) $pdo->query('SELECT id FROM website_pages WHERE is_homepage = 1')->fetchColumn());
            test_assert_same(5, (int) $pdo->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
        } finally {
            $fixture->cleanup();
        }
    },
];
