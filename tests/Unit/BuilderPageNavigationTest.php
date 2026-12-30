<?php

declare(strict_types=1);

use Tests\Support\BuilderPublicationFixture;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'public menus accept canonical local page addresses without rewriting release paths' => static function (): void {
        foreach (['/', '/contact', '/resources/site-guide/', '/catalog/part_2'] as $path) {
            test_assert_same($path, App\Services\BuilderPageNavigation::href($path));
        }
        foreach ([null, 17, '', 'contact', '/Contact', '/catalog//guide', '/contact?view=all', 'https://example.invalid/contact'] as $input) {
            test_assert_same(null, App\Services\BuilderPageNavigation::href($input));
        }
    },
    'catalog menu links stay on their own preview route' => static function (): void {
        test_assert_same('/templates/12/preview?page=34', App\Services\BuilderPageNavigation::previewHref('/templates/12/preview', 34));
        test_assert_same(null, App\Services\BuilderPageNavigation::previewHref('/templates/12/preview', '34'));
        test_assert_same(null, App\Services\BuilderPageNavigation::previewHref('/templates/12/preview', 0));
        test_assert_same(null, App\Services\BuilderPageNavigation::previewHref('/other-page', 34));
    },
    'a customer can hide a draft landing page without changing its public output until publication' => static function (): void {
        with_builder_draft_controller(static function (BuilderDraftControllerApplication $app, BuilderSocialLinksFixture $fixture): void {
            $id = $fixture->contactPageId;
            $path = '/services/10/builder/pages/' . $id;
            $legacy = $fixture->application()->builder();
            $legacy->publishWebsite(1, 10, null);
            $before = $fixture->publishedHtml();
            $contact = '<a href="/contact">Contact</a>';
            test_assert_true(str_contains($before, $contact));

            $initialPage = $legacy->pageForCustomerService(1, 10, $id)['page'];
            $previousRevision = (string) $initialPage['current_revision_id'];
            $response = builder_draft_request($app, $path, [
                '_csrf' => 'synthetic-browser-token', 'title' => 'Contact', 'slug' => '/contact',
                'hide_from_navigation' => '1', 'hero_heading' => 'Contact', 'hero_body' => 'Contact the sample team.',
            ]);
            test_assert_same(302, $response['status']);
            $editor = builder_draft_request($app, $path, [], 'GET');
            test_assert_true(preg_match('~id="builder-page-hide-navigation"[^>]*checked~s', $editor['body']) === 1);
            test_assert_same($before, $fixture->publishedHtml());
            test_assert_true(!str_contains($legacy->previewHtml(1, 10, $fixture->homePageId), $contact));
            $stale = builder_draft_request($app, $path, [
                '_csrf' => 'synthetic-browser-token', 'title' => 'Contact', 'slug' => '/contact',
                'access_revision' => $previousRevision, 'hide_from_navigation' => '0',
            ]);
            test_assert_same(422, $stale['status']);
            test_assert_true(!str_contains($legacy->previewHtml(1, 10, $fixture->homePageId), $contact));

            $invalid = builder_draft_request($app, $path, [
                '_csrf' => 'synthetic-browser-token', 'title' => 'Contact', 'slug' => '/contact',
                'hide_from_navigation' => 'not-a-checkbox-value',
            ]);
            test_assert_same(422, $invalid['status']);
            test_assert_true(str_contains($invalid['body'], 'Choose whether this page appears in the site menu.'));
            $legacy->publishWebsite(1, 10, null);
            test_assert_true(!str_contains($fixture->publishedHtml(), $contact));
            test_assert_true(str_contains($fixture->publishedHtml('contact/index.html'), 'Contact the sample team.'));
        });
    },
    'checked release only changes the generated menu while direct pages and the sitemap remain intact' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $builder = $fixture->app->builder();
            $first = $fixture->publish();
            $initial = $fixture->publication->selectedDelivery(1, 10);
            test_assert_true(str_contains($initial['artifact']['files']['index.html'], '<a href="/contact/">Contact</a>'));
            $builder->saveDraft(1, 10, $fixture->source->contactPageId, [
                'title' => 'Contact', 'slug' => '/contact', 'hero_heading' => 'Contact',
                'hero_body' => 'Open this public landing page directly.', 'hide_from_navigation' => '1',
            ], null);
            $builder->saveDraft(1, 10, $fixture->source->homePageId, [
                'title' => 'Home', 'slug' => '/', 'hero_heading' => 'Home',
                'hero_body' => 'Public sample home.', 'is_homepage' => '1', 'hide_from_navigation' => '1',
            ], null);
            test_assert_same($initial, $fixture->publication->selectedDelivery(1, 10));
            test_assert_true($first !== $fixture->publish());
            $files = $fixture->publication->selectedDelivery(1, 10)['artifact']['files'];
            test_assert_true(!str_contains($files['index.html'], '<a href="/contact/">Contact</a>'));
            test_assert_true(str_contains($files['index.html'], '<a href="/" aria-current="page">Home</a>'));
            test_assert_true(str_contains($files['contact/index.html'], 'Open this public landing page directly.'));
            test_assert_true(str_contains($files['sitemap.xml'], 'https://site.customer-1.invalid/contact/'));
        } finally {
            $fixture->cleanup();
        }
    },
];
