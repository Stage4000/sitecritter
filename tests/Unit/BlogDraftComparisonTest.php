<?php

declare(strict_types=1);

use App\Http\Request;
use App\Http\Response;
use App\Services\BlogDraftFilter;
use App\Services\BlogReleaseRenderer;
use Tests\Support\BlogCheckedPublicationFixture;

require_once dirname(__DIR__) . '/Support/BlogCheckedPublicationFixture.php';

return [
    'Draft comparison filters the current saved scope before paging without changing releases or drafts' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $blog = $f->app->blog();
            $content = ['title' => 'River <draft>', 'body' => 'Private article text.',
                'summary' => 'Literal 100%_! progress', 'category' => 'Coast & Country'];
            $old = $blog->saveDraft(1, 10, null, $content, 0, 1);
            $current = $blog->saveDraft(1, 10, null, ['title' => 'Harbor'] + $content, 0, 1);
            foreach ([$old, $current] as $article) {
                $candidate = $f->blog->prepare(1, 10, 1, $article, 1);
                $f->blog->select(1, 10, 1, $article, 1, $candidate['generation'], $candidate['id']);
            }
            $blog->saveDraft(1, 10, $old, ['title' => 'River revised'] + $content, 1, 1);
            $private = [];
            for ($n = 1; $n <= 26; $n++) {
                $private[] = $blog->saveDraft(1, 10, null, ['title' => "Coast $n"] + $content, 0, 1);
            }
            $blog->saveDraft(1, 10, null, ['title' => 'Different topic', 'category' => 'coast & country'] + $content, 0, 1);
            $blog->saveDraft(1, 10, null, ['title' => 'Different summary', 'summary' => 'Literal 100ABC!'] + $content, 0, 1);
            $delivery = $f->blog->selectedDelivery(1, 10);
            $f->pdo->exec('PRAGMA query_only=ON');
            $read = static fn (BlogDraftFilter $group, ?int $cursor = null): array => $blog->workspace(
                1, 10, before: $cursor, topic: 'Coast & Country', includeTopics: true,
                titleSearch: '100%_!', releaseFilter: $group
            );
            $totals = ['all' => 28, 'changed' => 1, 'missing' => 26, 'matching' => 1];
            $all = $read(BlogDraftFilter::All);
            test_assert_same('verified', $all['selectedBlogState']);
            test_assert_same($totals, $all['releaseCounts']);
            test_assert_same([$old => 1, $current => 1], $all['selectedBlogVersions']);
            test_assert_same(array_slice(array_reverse($private), 0, 25), array_column($all['articles'], 'id'));
            $changed = $read(BlogDraftFilter::Changed);
            test_assert_same([$old], array_column($changed['articles'], 'id'));
            test_assert_same([2], array_column($changed['articles'], 'revision'));
            test_assert_same([$current], array_column($read(BlogDraftFilter::Matching)['articles'], 'id'));
            $next = $read(BlogDraftFilter::Missing, $read(BlogDraftFilter::Missing)['nextBefore']);
            test_assert_same([$private[0]], array_column($next['articles'], 'id'));
            test_assert_same(null, $next['nextBefore']);
            test_assert_same($totals, $next['releaseCounts']);
            test_assert_same($delivery, $f->blog->selectedDelivery(1, 10));
            test_assert_throws(fn () => $blog->workspace(2, 10, releaseFilter: BlogDraftFilter::All), DomainException::class);
        } finally {
            $f->close();
        }
    },
    'Editing from a comparison keeps safe return filters through validation and save without changing the release' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        $session = $_SESSION ?? null;
        $_SESSION = ['_csrf_token' => 'draft-comparison-test'];
        try {
            $blog = $f->app->blog();
            $content = ['title' => 'Dawn patrol', 'body' => 'One morning.', 'category' => 'Tides & routes'];
            $id = $blog->saveDraft(1, 10, null, $content, 0, 1);
            $candidate = $f->blog->prepare(1, 10, 1, $id, 1);
            $f->blog->select(1, 10, 1, $id, 1, $candidate['generation'], $candidate['id']);
            $delivery = $f->blog->selectedDelivery(1, 10);
            $blog->saveDraft(1, 10, $id, ['body' => 'Next morning.'] + $content, 1, 1);

            $router = (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router();
            $path = '/services/10/articles/' . $id;
            $query = ['from_drafts' => '1', 'topic' => $content['category'], 'q' => '#' . $id,
                'check_release' => '1', 'before' => (string) ($id + 10), 'release_filter' => 'changed'];
            $expected = $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
            $form = ['_csrf' => 'draft-comparison-test', 'revision' => '2', 'body_mode' => 'plain',
                'slug' => 'dawn-patrol', 'summary' => '', 'author_name' => '', 'asset_id' => '', 'alt_text' => '',
                'seo_title' => '', 'seo_description' => ''] + $content;
            $post = static fn (array $fields): Response => $router->dispatch(new Request('POST', $path,
                $query + ['return_url' => '/other-site'], $fields + $form, '', []), $f->app);
            $invalid = $post(['title' => '', 'body' => 'Keep my revisions.']);
            test_assert_same(422, (new ReflectionProperty(Response::class, 'status'))->getValue($invalid));
            $html = (new ReflectionProperty(Response::class, 'body'))->getValue($invalid);
            test_assert_true(str_contains($html, 'action="' . e($expected) . '"'));
            test_assert_true(str_contains($html, 'Keep my revisions.'));
            $saved = $post(['body' => 'Third morning.']);
            test_assert_same(302, (new ReflectionProperty(Response::class, 'status'))->getValue($saved));
            test_assert_same($expected, (new ReflectionProperty(Response::class, 'headers'))->getValue($saved)['Location']);
            $current = $blog->workspace(1, 10, includeTopics: true, releaseFilter: BlogDraftFilter::Changed);
            test_assert_same([3], array_column($current['articles'], 'revision'));
            test_assert_same($delivery, $f->blog->selectedDelivery(1, 10));
        } finally {
            $f->close();
            if ($session === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $session;
            }
        }
    },
    'Website selection warns only for the scoped Blog and never approves a newer article' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        $session = $_SESSION ?? null;
        try {
            $_SESSION = [];
            $owner = ['roles' => ['customer']];
            test_assert_true($f->blog->canGuideOwner($owner));
            test_assert_same(false, $f->blog->canGuideOwner(['roles' => ['support', 'customer']]));
            test_assert_same(false, $f->blog->canGuideOwner(['support_mode' => 'admin_switch'] + $owner));
            $_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY] = [];
            test_assert_same(false, $f->blog->canGuideOwner($owner));
            $_SESSION = [];
            $blog = $f->app->blog();
            $id = $blog->saveDraft(1, 10, null, ['title' => 'River walk', 'body' => 'Friday.'], 0, 1);
            test_assert_same(false, $f->blog->hasSelection(1, 10));
            $first = $f->blog->prepare(1, 10, 1, $id, 1);
            $f->blog->select(1, 10, 1, $id, 1, 0, $first['id']);
            test_assert_same(true, $f->blog->hasSelection(1, 10));
            test_assert_same(false, $f->blog->hasSelection(2, 10));
            test_assert_same(false, $f->blog->hasSelection(1, 11));
            $blog->saveDraft(1, 10, $id, ['title' => 'River walk', 'body' => 'Private edits.'], 1, 1);
            $read = static fn (): array => $blog->workspace(1, 10, includeTopics: true, releaseFilter: BlogDraftFilter::Matching);
            $f->app->builder()->saveDraft(1, 10, $f->source->homePageId,
                ['title' => 'Home', 'slug' => '/', 'is_homepage' => 1, 'hero_heading' => 'Autumn walk', 'hero_body' => 'By the river.'], 1);
            test_assert_same('verified', $read()['selectedBlogState']);
            $f->publishBuilder();
            $held = $read();
            test_assert_same('builder-changed', $held['selectedBlogState']);
            test_assert_same([2], array_column($held['articles'], 'revision'));
            test_assert_true(!isset($held['releaseCounts']) && !isset($held['selectedBlogVersions']));
            test_assert_same(BlogDraftFilter::Matching, $held['requestedReleaseFilter']);
            test_assert_throws(fn () => $f->blog->selectedDelivery(1, 10), \App\Services\BlogConflict::class);
            $f->pdo->exec('DROP TABLE website_blog_release_heads');
            test_assert_same(null, $f->blog->hasSelection(1, 10));
            test_assert_same('unavailable', $read()['selectedBlogState']);
        } finally {
            $f->close();
            if ($session === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $session;
            }
        }
    },
    'Missing and unverifiable release records keep drafts available without speculative counts' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $blog = $f->app->blog();
            $id = $blog->saveDraft(1, 10, null, ['title' => 'Owner article', 'body' => 'Draft notes.'], 0, 1);
            $read = static fn (): array => $blog->workspace(1, 10, includeTopics: true, releaseFilter: BlogDraftFilter::Matching);
            $missing = $read();
            test_assert_same('none', $missing['selectedBlogState']);
            test_assert_same([$id], array_column($missing['articles'], 'id'));
            test_assert_true(!isset($missing['releaseCounts']));
            $candidate = $f->blog->prepare(1, 10, 1, $id, 1);
            $f->blog->select(1, 10, 1, $id, 1, $candidate['generation'], $candidate['id']);
            $f->pdo->exec("UPDATE website_blog_checked_releases SET payload_json='{}'");
            $unavailable = $read();
            test_assert_same('unavailable', $unavailable['selectedBlogState']);
            test_assert_same([$id], array_column($unavailable['articles'], 'id'));
            test_assert_true(!isset($unavailable['releaseCounts']) && !isset($unavailable['selectedBlogVersions']));
            $normal = $blog->workspace(1, 10, includeTopics: true);
            test_assert_true(!isset($normal['selectedBlogState']));
            test_assert_throws(fn () => BlogDraftFilter::classification(array_fill(1, BlogReleaseRenderer::MAX_ARTICLES + 1, 1)),
                RuntimeException::class);
        } finally {
            $f->close();
        }
    },
    'Draft list rejects malformed release filters and keeps covers inside the requested website' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $router = (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router();
            $dispatch = static function (array $query) use ($f, $router): array {
                $response = $router->dispatch(new Request('GET', '/services/10/articles', $query, [], '', []), $f->app);
                return [(new ReflectionProperty(Response::class, 'status'))->getValue($response),
                    (new ReflectionProperty(Response::class, 'headers'))->getValue($response),
                    (new ReflectionProperty(Response::class, 'body'))->getValue($response)];
            };
            $f->app->blog()->saveDraft(1, 10, null, ['title' => 'Photo <draft>', 'asset_id' => 1], 0, 1);
            foreach ([['release_filter' => 'changed'], ['check_release' => '1', 'release_filter' => ['missing']],
                ['check_release' => '1', 'release_filter' => '<unknown>']] as $bad) {
                [$status, $headers, $body] = $dispatch($bad);
                test_assert_same(422, $status);
                test_assert_same('private, no-store', $headers['Cache-Control']);
                test_assert_true(str_contains($body, 'Showing drafts without a release comparison.'));
                test_assert_true(!str_contains($body, '<unknown>'));
            }
            [, , $body] = $dispatch([]);
            test_assert_true(str_contains($body, 'src="/uploads/service-10/photo.png"'));
            test_assert_true(str_contains($body, 'Change photo for Photo &lt;draft&gt;'));
            $f->pdo->exec("UPDATE website_assets SET public_path='/uploads/service-11/other.png'");
            [, , $body] = $dispatch([]);
            test_assert_true(!str_contains($body, '/uploads/service-11/other.png'));
            test_assert_true(str_contains($body, 'Add photo for Photo &lt;draft&gt;'));
            $f->actor = 2;
            test_assert_same(404, $dispatch(['check_release' => '1', 'release_filter' => 'changed'])[0]);
        } finally {
            $f->close();
        }
    },
];
