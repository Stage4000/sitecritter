<?php

declare(strict_types=1);

use App\Services\BlogConflict;
use App\Services\BlogReleaseRenderer;
use Tests\Support\BlogCheckedPublicationFixture;

require_once dirname(__DIR__) . '/Support/BlogCheckedPublicationFixture.php';

return [
    'An author can correct a reserved article address before review and publish only the selected metadata' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $drafts = $f->app->blog();
            $story = ['title' => '季節の庭', 'body' => '春の花', 'summary' => 'A guide to spring.'];
            test_assert_throws(fn () => $drafts->saveDraft(1, 10, null, $story, 0, 1), App\Services\BlogDraftValidation::class);
            $id = $drafts->saveDraft(1, 10, null, $story + ['slug' => 'media'], 0, 1);
            $review = $drafts->workspace(1, 10, $id, includeLayout: true);
            test_assert_same(true, $review['releaseCheck']['reservedSlug']);
            test_assert_throws(fn () => $f->blog->prepare(1, 10, 1, $id, 1), DomainException::class);
            test_assert_same(null, $f->blog->selectedDelivery(1, 10));

            $drafts->saveDraft(1, 10, $id, $story + [
                'slug' => 'seasonal-garden', 'seo_title' => '  Tea & flowers  ', 'seo_description' => '0',
            ], 1, 1);
            $corrected = $drafts->workspace(1, 10, $id, includeLayout: true);
            test_assert_same(false, $corrected['releaseCheck']['reservedSlug']);
            $checked = $f->blog->prepare(1, 10, 1, $id, 2);
            test_assert_same(null, $f->blog->selectedDelivery(1, 10));
            $f->blog->select(1, 10, 1, $id, 2, 0, $checked['id']);
            $delivery = $f->blog->selectedDelivery(1, 10);
            $html = $delivery['files']['blog/seasonal-garden/index.html'];
            test_assert_true(str_contains($html, '<title>Tea &amp; flowers</title>'));
            test_assert_true(str_contains($html, '<meta name="description" content="A guide to spring.">'));
            test_assert_true(str_contains($html, 'https://site.customer-1.invalid/blog/seasonal-garden/'));
            test_assert_true(str_contains($html, '季節の庭'));
            test_assert_true(!isset($delivery['files']['blog/media/index.html']));
            $drafts->saveDraft(1, 10, $id, $story + ['slug' => 'a-different-address'], 2, 1);
            test_assert_same($delivery, $f->blog->selectedDelivery(1, 10));
        } finally {
            $f->close();
        }
    },
    'Blog checked generations include only confirmed article snapshots and immutable images with reversible selection' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $first = $f->app->blog()->saveDraft(1, 10, null, ['title' => 'First selected story', 'body' => 'Original first body.', 'asset_id' => 1], 0, 1);
            $second = $f->app->blog()->saveDraft(1, 10, null, ['title' => 'Second private story', 'body' => 'Second body.'], 0, 1);
            $base = $f->builder->selectedDelivery(1, 10);
            $initial = $f->blog->prepare(1, 10, 1, $first, 1);
            test_assert_same(null, $f->blog->selectedDelivery(1, 10));
            $f->blog->select(1, 10, 1, $first, 1, 0, $initial['id']);
            $one = $f->blog->selectedDelivery(1, 10);
            $img = 'blog/media/' . hash('sha256', base64_decode(BlogCheckedPublicationFixture::PNG)) . '.png';
            test_assert_same(['blog/first-selected-story/index.html', 'blog/index.html', $img], array_keys($one['files']));
            test_assert_true(str_contains($one['files']['blog/index.html'], '/blog/first-selected-story/'));
            test_assert_true(!str_contains($one['files']['blog/index.html'], 'Second private story'));
            test_assert_true(str_contains($one['files']['blog/first-selected-story/index.html'], 'rel="canonical" href="https://site.customer-1.invalid/blog/first-selected-story/"'));
            $f->app->blog()->saveDraft(1, 10, $first, ['title' => 'Updated first story', 'body' => 'Newer draft only.', 'asset_id' => 1], 1, 1);
            $f->setImage(base64_decode(BlogCheckedPublicationFixture::PNG) . 'changed-upload');
            test_assert_same($one, $f->blog->selectedDelivery(1, 10));
            test_assert_throws(fn () => $f->blog->prepare(1, 10, 1, $first, 1), BlogConflict::class);
            $mediaSlug = $f->app->blog()->saveDraft(1, 10, null, ['title' => 'Media', 'body' => 'Reserved location.'], 0, 1);
            test_assert_throws(fn () => $f->blog->prepare(1, 10, 1, $mediaSlug, 1), DomainException::class);
            $duplicate = $f->app->blog()->saveDraft(1, 10, null, ['title' => 'Duplicate', 'slug' => 'first-selected-story', 'body' => 'Duplicate location.'], 0, 1);
            test_assert_throws(fn () => $f->blog->prepare(1, 10, 1, $duplicate, 1), DomainException::class);
            $next = $f->blog->prepare(1, 10, 1, $second, 1);
            $f->blog->select(1, 10, 1, $second, 1, $next['generation'], $next['id']);
            $two = $f->blog->selectedDelivery(1, 10);
            test_assert_true(str_contains($two['files']['blog/index.html'], 'Second private story'));
            test_assert_same($one['files']['blog/first-selected-story/index.html'], $two['files']['blog/first-selected-story/index.html']);
            test_assert_same($one['files'][$img], $two['files'][$img]);
            test_assert_throws(fn () => $f->blog->rollback(1, 10, 1, 1, $initial['id']), BlogConflict::class);
            $f->blog->rollback(1, 10, 1, 2, $initial['id']);
            test_assert_same($one, $f->blog->selectedDelivery(1, 10));
            test_assert_same($base, $f->builder->selectedDelivery(1, 10));
            test_assert_same(2, $f->app->blog()->workspace(1, 10, $first)['article']['revision']);
        } finally {
            $f->close();
        }
    },
    'Another checked Blog generation carries forward approved inline image bytes' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $first = $f->app->blog()->saveDraft(1, 10, null, [
                'title' => 'Illustrated notes',
                'body' => ['format' => 1, 'blocks' => [
                    ['type' => 'paragraph', 'text' => 'Notes from the garden.'],
                    ['type' => 'image', 'asset_id' => 1, 'alt_text' => 'Garden', 'caption' => 'Spring'],
                ]],
            ], 0, 1);
            $initial = $f->blog->prepare(1, 10, 1, $first, 1);
            $f->blog->select(1, 10, 1, $first, 1, $initial['generation'], $initial['id']);
            $before = $f->blog->selectedDelivery(1, 10);
            $media = 'blog/media/' . hash('sha256', base64_decode(BlogCheckedPublicationFixture::PNG)) . '.png';
            test_assert_true(isset($before['files'][$media]));

            $second = $f->app->blog()->saveDraft(1, 10, null,
                ['title' => 'Another note', 'body' => 'An independent article.'], 0, 1);
            $f->setImage(base64_decode(BlogCheckedPublicationFixture::PNG) . 'changed upload');
            $next = $f->blog->prepare(1, 10, 1, $second, 1);
            $f->blog->select(1, 10, 1, $second, 1, $next['generation'], $next['id']);
            $after = $f->blog->selectedDelivery(1, 10);
            test_assert_same($before['files'][$media], $after['files'][$media]);
            test_assert_same($before['files']['blog/illustrated-notes/index.html'], $after['files']['blog/illustrated-notes/index.html']);
            test_assert_true(isset($after['files']['blog/another-note/index.html']));
            $f->blog->rollback(1, 10, 1, $next['generation'] + 1, $initial['id']);
            test_assert_same($before, $f->blog->selectedDelivery(1, 10));
        } finally {
            $f->close();
        }
    },
    'Copying a saved Blog revision opens only its exact retained text without saving changes' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $id = $f->app->blog()->saveDraft(1, 10, null,
                ['title' => 'First café notes', 'body' => 'Retained spring sketch.'], 0, 1);
            $f->app->blog()->saveDraft(1, 10, $id,
                ['title' => 'Later café notes', 'body' => 'Later private sketch.'], 1, 1);
            $before = $f->pdo->query('SELECT total_changes()')->fetchColumn();
            $router = (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router();
            $response = $router->dispatch(new \App\Http\Request('GET', '/services/10/articles/new',
                ['from_article' => (string) $id, 'from_version' => '1'], [], '', []), $f->app);
            $status = (new ReflectionProperty(\App\Http\Response::class, 'status'))->getValue($response);
            $html = (new ReflectionProperty(\App\Http\Response::class, 'body'))->getValue($response);
            test_assert_same(200, $status);
            test_assert_true(str_contains($html, 'Copy of First café notes'));
            test_assert_true(str_contains($html, 'Retained spring sketch.'));
            test_assert_true(!str_contains($html, 'Later private sketch.'));
            test_assert_same($before, $f->pdo->query('SELECT total_changes()')->fetchColumn());
        } finally {
            $f->close();
        }
    },
    'Owner draft list checks selected versions only on request and treats unverifiable releases as unknown' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $router = (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router();
            $dispatch = static function (array $query = []) use ($f, $router): array {
                $response = $router->dispatch(new \App\Http\Request('GET', '/services/10/articles', $query, [], '', []), $f->app);
                return [(new ReflectionProperty(\App\Http\Response::class, 'status'))->getValue($response),
                    (new ReflectionProperty(\App\Http\Response::class, 'headers'))->getValue($response),
                    (new ReflectionProperty(\App\Http\Response::class, 'body'))->getValue($response)];
            };
            $article = $f->app->blog()->saveDraft(1, 10, null, ['title'=>'Ready notes','body'=>'Exact record'], 0, 1);
            $f->app->blog()->saveDraft(1, 10, null, ['title'=>'Private notes','body'=>'Draft only'], 0, 1);
            [, , $empty] = $dispatch(['check_release'=>'1']);
            test_assert_true(str_contains($empty, 'No checked Blog release is selected.'));
            $candidate = $f->blog->prepare(1, 10, 1, $article, 1);
            $f->blog->select(1, 10, 1, $article, 1, $candidate['generation'], $candidate['id']);
            test_assert_same([$article=>1], $f->blog->selectedArticleVersions(1, 10));
            $f->app->blog()->saveDraft(1, 10, $article, ['title'=>'Ready notes revised','body'=>'Newer draft only'], 1, 1);
            $state = $f->pdo->query('SELECT * FROM website_blog_release_heads')->fetchAll(PDO::FETCH_ASSOC);
            [$status,$headers,$body] = $dispatch(['q'=>'notes','check_release'=>'1']);
            test_assert_same(200, $status);
            test_assert_same('private, no-store', $headers['Cache-Control']);
            test_assert_true(str_contains($body, 'Version 1 is in the selected release. The saved draft is version 2.'));
            test_assert_true(str_contains($body, 'Not in the selected release.'));
            test_assert_true(str_contains($body, 'q=notes&amp;check_release=1'));
            test_assert_same($state, $f->pdo->query('SELECT * FROM website_blog_release_heads')->fetchAll(PDO::FETCH_ASSOC));
            $f->pdo->exec("UPDATE website_blog_checked_releases SET payload_json='{}'");
            [, , $normal] = $dispatch();
            test_assert_true(str_contains($normal, 'Check selected release'));
            test_assert_true(!str_contains($normal, 'couldn’t be verified'));
            [$status, , $held] = $dispatch(['check_release'=>'1']);
            test_assert_same(200, $status);
            test_assert_true(str_contains($held, 'The selected release couldn’t be verified.'));
            test_assert_true(str_contains($held, 'Ready notes revised'));
            test_assert_true(!str_contains($held, 'Version 1 is in the selected release'));
            $f->actor = 2;
            test_assert_same(404, $dispatch(['check_release'=>'1'])[0]);
        } finally {
            $f->close();
        }
    },
    'Blog preparation requires real reservation, same-site current actor, origin and checked Builder selection' => static function (): void {
        $f = new BlogCheckedPublicationFixture(false);
        try {
            $id = $f->app->blog()->saveDraft(1, 10, null, ['title' => 'Draft', 'body' => 'Original body.'], 0, 1);
            test_assert_throws(fn () => $f->blog->prepare(1, 10, 1, $id, 1), RuntimeException::class);
            test_assert_same(0, (int) $f->pdo->query('SELECT COUNT(*) FROM website_blog_checked_releases')->fetchColumn());
        } finally {
            $f->close();
        }
        $f = new BlogCheckedPublicationFixture();
        try {
            $id = $f->app->blog()->saveDraft(1, 10, null, ['title' => 'Draft', 'body' => 'Original body.', 'asset_id' => 1], 0, 1);
            test_assert_throws(fn () => $f->blog->prepare(2, 10, 2, $id, 1), DomainException::class);
            foreach ([
                ['DELETE FROM user_roles WHERE user_id=1', 'INSERT INTO user_roles VALUES(1,1)', DomainException::class],
                ['UPDATE services SET parent_hold_service_id=10 WHERE id=10', 'UPDATE services SET parent_hold_service_id=NULL WHERE id=10', RuntimeException::class],
                ["UPDATE website_pages SET slug='/blog/archive' WHERE slug='/contact'", "UPDATE website_pages SET slug='/contact' WHERE slug='/blog/archive'", DomainException::class],
                ["UPDATE domains SET domain_name='other.invalid' WHERE id=1", "UPDATE domains SET domain_name='site.customer-1.invalid' WHERE id=1", RuntimeException::class],
                ['UPDATE website_assets SET website_id=999 WHERE id=1', 'UPDATE website_assets SET website_id=20 WHERE id=1', RuntimeException::class],
            ] as [$reject, $restore, $exception]) {
                $f->pdo->exec($reject);
                test_assert_throws(fn () => $f->blog->prepare(1, 10, 1, $id, 1), $exception);
                $f->pdo->exec($restore);
            }
            $checked = $f->blog->prepare(1, 10, 1, $id, 1);
            $f->setImage('not an image');
            test_assert_throws(fn () => $f->blog->select(1, 10, 1, $id, 1, 0, $checked['id']), RuntimeException::class);
            $f->setImage(base64_decode(BlogCheckedPublicationFixture::PNG) . 'different');
            test_assert_throws(fn () => $f->blog->select(1, 10, 1, $id, 1, 0, $checked['id']), BlogConflict::class);
            test_assert_same(0, (int) $f->pdo->query('SELECT COUNT(*) FROM website_blog_release_heads')->fetchColumn());
        } finally {
            $f->close();
        }
    },
    'Reconnecting uses checked articles and layout only and rechecks both selections inside the transaction' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $blog = $f->app->blog();
            $review = static fn () => $f->blog->reviewWebsiteChange(1, 10, 1);
            $confirm = static fn (array $proof) => $f->blog->confirmWebsiteChange(1, 10, 1, $proof['generation'], $proof['candidate']['id']);
            $selectSite = static function (string $name) use ($f): void {
                $f->app->builder()->updateWebsiteSettings(1, 10,
                    ['website_name' => $name, 'accent_color' => '#036', 'footer_text' => 'New season'], 1);
                $f->publishBuilder();
            };
            test_assert_throws($review, BlogConflict::class);
            $id = $blog->saveDraft(1, 10, null, ['title' => 'First walk', 'body' => 'Original walk.', 'asset_id' => 1], 0, 1);
            $first = $f->blog->prepare(1, 10, 1, $id, 1);
            $f->blog->select(1, 10, 1, $id, 1, 0, $first['id']);
            test_assert_throws($review, BlogConflict::class);
            $blog->saveLayout(1, 10, 0, 'feature', false, 1);
            $blog->saveDraft(1, 10, $id, ['title' => 'Private title', 'body' => 'Never approved.'], 1, 1);
            $selectSite('West gate');
            $stale = $review();
            $selectSite('East gate');
            test_assert_throws(fn () => $confirm($stale), BlogConflict::class);
            $proof = $review();
            test_assert_same('East gate', $proof['candidate']['websiteAppearance']['name']);
            test_assert_same('reading', $proof['candidate']['layout']['layout']);
            test_assert_same('First walk', $proof['candidate']['articles'][0]['title']);
            test_assert_throws(fn () => $f->blog->confirmWebsiteChange(1, 10, 1, 0, $proof['candidate']['id']), BlogConflict::class);
            test_assert_throws(fn () => $f->blog->confirmWebsiteChange(1, 10, 2, 1, $proof['candidate']['id']), DomainException::class);
            $f->pdo->exec("CREATE TRIGGER reject_reconnect BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'test failure'); END");
            test_assert_throws(fn () => $confirm($proof), RuntimeException::class);
            test_assert_same(1, (int) $f->pdo->query('SELECT COUNT(*) FROM website_blog_checked_releases')->fetchColumn());
            test_assert_same($first['id'], $f->pdo->query('SELECT release_id FROM website_blog_release_heads')->fetchColumn());
            $f->pdo->exec('DROP TRIGGER reject_reconnect');
            $confirm($proof);
            $selected = $f->pdo->query('SELECT release_id FROM website_blog_release_heads')->fetchColumn();
            test_assert_same($proof['candidate']['id'], $selected);
            test_assert_same([$id => 1], $f->blog->selectedArticleVersions(1, 10));
            test_assert_same(2, $blog->workspace(1, 10, $id)['article']['revision']);
            test_assert_same('feature', $blog->savedLayoutForRelease(1, 10)['layout']);
            test_assert_throws(fn () => $confirm($proof), BlogConflict::class);
            $selectSite('Harbor');
            $final = $review();
            $f->pdo->exec("UPDATE website_blog_checked_releases SET payload_json='{}'");
            test_assert_throws(fn () => $confirm($final), RuntimeException::class);
            test_assert_same($selected, $f->pdo->query('SELECT release_id FROM website_blog_release_heads')->fetchColumn());
        } finally {
            $f->close();
        }
    },
    'Blog delivery independently denies changed Builder selection and refuses corrupted release bytes' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $id = $f->app->blog()->saveDraft(1, 10, null, ['title' => 'Selected story', 'body' => 'Original body.'], 0, 1);
            $first = $f->blog->prepare(1, 10, 1, $id, 1);
            $f->blog->select(1, 10, 1, $id, 1, 0, $first['id']);
            $f->app->builder()->saveDraft(1, 10, $f->source->homePageId,
                ['title' => 'Home', 'slug' => '/', 'is_homepage' => 1, 'hero_heading' => 'New Builder home', 'hero_body' => 'A same-origin change.'], 1);
            $f->publishBuilder();
            test_assert_throws(fn () => $f->blog->selectedDelivery(1, 10), BlogConflict::class);
            test_assert_throws(fn () => $f->blog->rollback(1, 10, 1, 1, $first['id']), BlogConflict::class);
            $second = $f->blog->prepare(1, 10, 1, $id, 1);
            test_assert_true($second['id'] !== $first['id']);
            $f->pdo->exec("CREATE TRIGGER reject_blog_checked_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'test failure'); END");
            test_assert_throws(fn () => $f->blog->select(1, 10, 1, $id, 1, 1, $second['id']), RuntimeException::class);
            test_assert_same(1, (int) $f->pdo->query('SELECT COUNT(*) FROM website_blog_checked_releases')->fetchColumn());
            $f->pdo->exec('DROP TRIGGER reject_blog_checked_audit');
            $f->blog->select(1, 10, 1, $id, 1, 1, $second['id']);
            test_assert_same($second['id'], $f->blog->selectedDelivery(1, 10)['id']);
            $f->pdo->exec("UPDATE website_blog_checked_releases SET payload_json='{}'");
            test_assert_throws(fn () => $f->blog->selectedDelivery(1, 10), RuntimeException::class);
        } finally {
            $f->close();
        }
    },
    'Blog delivery and rollback preserve approved earlier markup and verify its bound inventory without rerendering' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        try {
            $article = $f->app->blog()->saveDraft(1, 10, null, ['title' => 'Archived story', 'body' => 'Original body.', 'asset_id' => 1], 0, 1);
            $review = $f->blog->prepare(1, 10, 1, $article, 1);
            $f->blog->select(1, 10, 1, $article, 1, 0, $review['id']);
            $path = 'blog/archived-story/index.html';
            $internals = $f->pdo->prepare('SELECT payload_json FROM website_blog_checked_releases WHERE id=:id');
            $internals->execute(['id' => $review['id']]);
            $original = json_decode($internals->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
            $internals->closeCursor();
            $digest = static fn (string $bytes): array => ['sha256' => hash('sha256', $bytes), 'size' => strlen($bytes)];
            $archive = static function (array $files, array $manifest, array $snapshot, bool $select = false) use ($f): array {
                $json = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                $id = hash('sha256', $json);
                $payload = json_encode(['manifest' => $json, 'files' => $files, 'snapshot' => $snapshot], JSON_THROW_ON_ERROR);
                $insert = $f->pdo->prepare('INSERT INTO website_blog_checked_releases VALUES (20,:id,:payload,1,NOW())');
                $insert->execute(['id' => $id, 'payload' => $payload]);
                if ($select) {
                    $update = $f->pdo->prepare('UPDATE website_blog_release_heads SET release_id=:id WHERE website_id=20');
                    $update->execute(['id' => $id]);
                }
                return [$id, $json];
            };
            // Simulate a release saved before the layout snapshot, with earlier stylesheet formatting.
            $manifest = json_decode($original['manifest'], true, 512, JSON_THROW_ON_ERROR);
            $manifest['format'] = BlogReleaseRenderer::CHECKED_FORMAT;
            unset($manifest['topics']);
            $snapshot = $original['snapshot'];
            unset($snapshot['publication']['layout']);
            $snapshot['publication']['theme'] = ['accent' => '#124a83', 'footer_text' => ''];
            $earlier = (new BlogReleaseRenderer())->render($snapshot, ['customerId' => 1, 'origin' => $manifest['origin'],
                'builderReleaseId' => $manifest['builder_release_id']]);
            $legacy = str_replace('<style>', "\n<style>\n", $earlier['files'][$path]);
            $manifest['appearance'] = $snapshot['publication'];
            $manifest['snapshot_sha256'] = hash('sha256', json_encode($snapshot,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $manifest['files'] = array_replace($manifest['files'], $earlier['manifest']);
            $manifest['files'][$path] = $digest($legacy);
            $files = array_replace($original['files'], array_map('base64_encode', $earlier['files']), [$path => base64_encode($legacy)]);
            [$archived, $pinnedManifest] = $archive($files, $manifest, $snapshot, true);
            test_assert_same($pinnedManifest, $f->blog->selectedDelivery(1, 10)['manifestJson']);
            test_assert_same($legacy, $f->blog->selectedDelivery(1, 10)['files'][$path]);

            $next = $f->app->blog()->saveDraft(1, 10, null, ['title' => 'Another story', 'body' => 'Another body.'], 0, 1);
            $candidate = $f->blog->prepare(1, 10, 1, $next, 1);
            $f->blog->select(1, 10, 1, $next, 1, 1, $candidate['id']);
            test_assert_same(null, $f->blog->ownerReview(1, 10, 1, $next, 1, $archived)['candidate']['layout']);
            $f->blog->rollback(1, 10, 1, 2, $archived);
            test_assert_same($legacy, $f->blog->selectedDelivery(1, 10)['files'][$path]);

            $unauthorized = 'unrelated/index.html';
            $extra = array_replace($files, [$unauthorized => base64_encode('unrelated')]);
            $expanded = $manifest;
            $expanded['files'][$unauthorized] = $digest('unrelated');
            [$unrelated] = $archive($extra, $expanded, $snapshot);
            test_assert_throws(fn () => $f->blog->rollback(1, 10, 1, 3, $unrelated), RuntimeException::class);
            test_assert_same($archived, $f->blog->selectedDelivery(1, 10)['id']);

            $incorrectTopics = json_decode($original['manifest'], true, 512, JSON_THROW_ON_ERROR);
            $unknownTopic = '/blog/topics/community-' . hash('sha256', 'Community') . '/';
            $incorrectTopics['topics'][$unknownTopic] = ['label' => 'Community', 'article_ids' => [$article]];
            $unknownPath = ltrim($unknownTopic, '/') . 'index.html';
            $incorrectTopics['files'][$unknownPath] = $digest('Unexpected archive');
            $incorrectFiles = $original['files'] + [$unknownPath => base64_encode('Unexpected archive')];
            [$unrecognized] = $archive($incorrectFiles, $incorrectTopics, $original['snapshot']);
            test_assert_throws(fn () => $f->blog->rollback(1, 10, 1, 3, $unrecognized), RuntimeException::class);
            test_assert_same($archived, $f->blog->selectedDelivery(1, 10)['id']);

            $changed = array_replace($files, [$path => base64_encode($legacy . 'changed')]);
            $tamper = $f->pdo->prepare('UPDATE website_blog_checked_releases SET payload_json=:payload WHERE id=:id');
            $tamper->execute(['id' => $archived, 'payload' => json_encode(['manifest' => $pinnedManifest,
                'snapshot' => $snapshot, 'files' => $changed], JSON_THROW_ON_ERROR)]);
            test_assert_throws(fn () => $f->blog->selectedDelivery(1, 10), RuntimeException::class, 'pinned digest');
        } finally {
            $f->close();
        }
    },
];
