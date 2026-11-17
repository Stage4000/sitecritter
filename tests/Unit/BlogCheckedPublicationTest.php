<?php

declare(strict_types=1);

use App\Services\BlogConflict;
use Tests\Support\BlogCheckedPublicationFixture;

require_once dirname(__DIR__) . '/Support/BlogCheckedPublicationFixture.php';

return [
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
];
