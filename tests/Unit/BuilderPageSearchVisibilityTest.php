<?php

declare(strict_types=1);

use App\Hosting\CheckedBuilderReleaseHttp;
use Tests\Support\BuilderPublicationFixture;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'native Builder saves the search preference on the draft and legacy publishing serves noindex without removing the page' => static function (): void {
        with_builder_draft_controller(static function (BuilderDraftControllerApplication $app, BuilderSocialLinksFixture $fixture): void {
            $id = $fixture->contactPageId;
            $url = '/services/10/builder/pages/' . $id;
            $noindex = '<meta name="robots" content="noindex">';
            $builder = $app->builder();
            $builder->publishWebsite(1, 10, null);
            $before = $fixture->publishedHtml('contact/index.html');
            test_assert_true(!str_contains($before, $noindex));
            $fields = ['_csrf'=>'synthetic-browser-token', 'title'=>'Contact','slug'=>'/contact',
                'hero_heading'=>'Contact','hero_body'=>'The page remains public.', 'exclude_from_search'=>'1'];
            $saved = builder_draft_request($app, $url, $fields);
            test_assert_same(302, $saved['status']);
            test_assert_same($before, $fixture->publishedHtml('contact/index.html'));
            test_assert_true(str_contains($builder->previewHtml(1, 10, $id), $noindex));
            $editor = builder_draft_request($app, $url, [], 'GET');
            test_assert_true(preg_match('~id="builder-page-exclude-search"[^>]*checked~s', $editor['body']) === 1);
            test_assert_true(str_contains($editor['body'], 'this does not make it private'));

            $invalid = builder_draft_request($app, $url, array_replace($fields, ['exclude_from_search' => 'wrong']));
            test_assert_same(422, $invalid['status']);
            $builder->saveDraft(1, 10, $id, ['title'=>'Contact','slug'=>'/contact','hero_heading'=>'Contact','hero_body'=>'The page remains public.'], null);
            test_assert_true(str_contains($builder->previewHtml(1, 10, $id), $noindex), 'A form which did not submit the option must preserve it.');
            $builder->publishWebsite(1, 10, null);
            $live = $fixture->publishedHtml('contact/index.html');
            test_assert_true(str_contains($live, $noindex));
            test_assert_true(str_contains($live, 'The page remains public.'));
        });
    },
    'checked public output serves the exact noindex preference and excludes only that page from its sitemap' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $serve = new CheckedBuilderReleaseHttp($fixture->publication);
            $get = static fn (string $path): array => builder_draft_response($serve->respond(1, 10, 'site.customer-1.invalid', 'GET', $path));
            $noindex = '<meta name="robots" content="noindex">';
            $pageId = $fixture->source->contactPageId;
            $app = $fixture->app;
            $contactUrl = '<loc>https://site.customer-1.invalid/contact/</loc>';
            $fixture->publish();
            $plain = $get('/contact/');
            $sitemap = $get('/sitemap.xml');
            test_assert_same(200, $plain['status']);
            test_assert_true(!str_contains($plain['body'], $noindex));
            test_assert_true(str_contains($sitemap['body'], $contactUrl));

            $fields = ['title'=>'Contact','slug'=>'/contact','hero_heading'=>'Contact','hero_body'=>'Public landing page stays online.'];
            $app->builder()->saveDraft(1, 10, $pageId, $fields + ['exclude_from_search'=>'1'], null);
            test_assert_same($plain, $get('/contact/'));
            test_assert_same($sitemap, $get('/sitemap.xml'));
            $hiddenRelease = $fixture->publish();
            $hidden = $get('/contact/');
            test_assert_same(200, $hidden['status']);
            test_assert_true(str_contains($hidden['body'], $noindex));
            test_assert_true(str_contains($hidden['body'], 'Public landing page stays online.'));
            test_assert_true(str_contains($get('/')['body'], 'href="/contact/"'), 'Search visibility must not change menu navigation.');
            $hiddenSitemap = $get('/sitemap.xml');
            test_assert_same(200, $hiddenSitemap['status']);
            test_assert_true(str_contains($hiddenSitemap['body'], '<loc>https://site.customer-1.invalid/</loc>'));
            test_assert_true(!str_contains($hiddenSitemap['body'], $contactUrl));

            $app->builder()->saveDraft(1, 10, $pageId, $fields + ['exclude_from_search'=>'0'], null);
            test_assert_same($hidden, $get('/contact/'));
            $fixture->publish();
            test_assert_true(!str_contains($get('/contact/')['body'], $noindex));
            test_assert_true(str_contains($get('/sitemap.xml')['body'], $contactUrl));
            $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $hiddenRelease);
            test_assert_same($hidden, $get('/contact/'));
            test_assert_same($hiddenSitemap, $get('/sitemap.xml'));
        } finally { $fixture->cleanup(); }
    },
];
