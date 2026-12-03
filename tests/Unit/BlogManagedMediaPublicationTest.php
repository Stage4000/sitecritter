<?php

declare(strict_types=1);

use Tests\Support\BlogCheckedPublicationFixture;

require_once dirname(__DIR__) . '/Support/BlogCheckedPublicationFixture.php';

// Compare persisted state without exposing authored content or image envelopes in failure logs.
$publicationState = static function (BlogCheckedPublicationFixture $fixture): array {
    $state = [];
    foreach (['website_blog_checked_releases', 'website_blog_release_heads', 'audit_logs', 'jobs', 'job_attempts'] as $table) {
        $rows = $fixture->pdo->query('SELECT * FROM ' . $table . ' ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
        $state[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }
    return $state;
};

$draft = static fn (BlogCheckedPublicationFixture $fixture, string $title = 'Managed photo story'): int =>
    $fixture->app->blog()->saveDraft(1, 10, null, ['title' => $title, 'body' => 'Synthetic approved story.', 'asset_id' => 1], 0, 1);

$select = static function (BlogCheckedPublicationFixture $fixture, int $article, int $revision = 1): array {
    $release = $fixture->blog->prepare(1, 10, 1, $article, $revision);
    test_assert_same($release['id'], $fixture->blog->select(1, 10, 1, $article, $revision, $release['generation'], $release['id']));
    return $release;
};

$schedule = static function (BlogCheckedPublicationFixture $fixture, int $article): array {
    $now = new DateTimeImmutable('2030-04-10T10:00:00Z');
    $due = new DateTimeImmutable('2030-04-10T10:05:00Z');
    $fixture->app->blog()->savePublicationPlan(1, 10, $article, 1, 0,
        ['localTime' => '2030-04-10T06:05', 'timezone' => 'America/New_York', 'checkedUtc' => '2030-04-10T10:05:00Z'], 1, $now);
    $release = $fixture->blog->prepare(1, 10, 1, $article, 1);
    $fixture->blog->schedule(1, 10, 1, $article, 1, $release['generation'], $release['id'],
        ['version' => 1, 'utc' => '2030-04-10T10:05:00Z'], $now);
    return [$release, $due];
};

return [
    'Managed release uploads support real owner review and immutable checked Blog photo delivery' => static function () use ($publicationState, $draft, $select): void {
        $fixture = new BlogCheckedPublicationFixture(true, true);
        try {
            $uploads = (string) $fixture->app->config('paths.uploads');
            test_assert_true(is_link($uploads));
            test_assert_same($fixture->source->root . '/shared/uploads', realpath($uploads));
            $article = $draft($fixture);
            $before = $publicationState($fixture);
            $review = $fixture->blog->ownerReview(1, 10, 1, $article, 1, null);
            test_assert_same(null, $review['blocked']);
            test_assert_same(1, $review['candidate']['article']['revision']);
            $bytes = base64_decode(BlogCheckedPublicationFixture::PNG, true);
            $path = 'blog/media/' . hash('sha256', $bytes) . '.png';
            test_assert_same('/' . $path, $review['candidate']['articles'][0]['photo']);
            test_assert_same($before, $publicationState($fixture));
            $release = $select($fixture, $article);
            test_assert_same($review['candidate']['id'], $release['id']);
            $delivery = $fixture->blog->selectedDelivery(1, 10);
            test_assert_same($bytes, $delivery['files'][$path]);
            test_assert_true(str_contains($delivery['files']['blog/managed-photo-story/index.html'], 'src="/' . $path . '"'));
            foreach ([$uploads, '/uploads/service-10/', $fixture->source->root] as $privatePath) {
                test_assert_true(!str_contains($delivery['manifestJson'], $privatePath));
                test_assert_true(!str_contains($delivery['files']['blog/managed-photo-story/index.html'], $privatePath));
            }
            $selectedState = $publicationState($fixture);
            unlink($fixture->image);
            test_assert_same($delivery, $fixture->blog->selectedDelivery(1, 10));
            test_assert_same($selectedState, $publicationState($fixture));
        } finally {
            $fixture->close();
        }
    },
    'Managed Blog photo replacement and rollback use approved bytes after private deletion' => static function () use ($draft, $select): void {
        $fixture = new BlogCheckedPublicationFixture(true, true);
        try {
            $article = $draft($fixture);
            $first = $select($fixture, $article);
            $original = $fixture->blog->selectedDelivery(1, 10);
            $bytes = base64_decode(BlogCheckedPublicationFixture::PNG, true) . 'synthetic replacement';
            $fixture->setImage($bytes);
            $fixture->app->blog()->saveDraft(1, 10, $article,
                ['title' => 'Managed photo story', 'body' => 'Replacement approved story.', 'asset_id' => 1], 1, 1);
            $second = $select($fixture, $article, 2);
            test_assert_true($first['id'] !== $second['id']);
            $replacement = $fixture->blog->selectedDelivery(1, 10);
            test_assert_same($bytes, $replacement['files']['blog/media/' . hash('sha256', $bytes) . '.png']);
            test_assert_true(!array_key_exists('blog/media/' . hash('sha256', base64_decode(BlogCheckedPublicationFixture::PNG, true)) . '.png', $replacement['files']));
            unlink($fixture->image);
            $review = $fixture->blog->ownerReview(1, 10, 1, $article, 2, $first['id']);
            test_assert_same($first['id'], $review['candidate']['id']);
            test_assert_same(null, $review['blocked']);
            $fixture->blog->rollback(1, 10, 1, 2, $first['id']);
            test_assert_same($original, $fixture->blog->selectedDelivery(1, 10));
            test_assert_same(3, (int) $fixture->pdo->query('SELECT generation FROM website_blog_release_heads')->fetchColumn());
            test_assert_same(1, (int) $fixture->pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.checked_release_rolled_back'")->fetchColumn());
        } finally {
            $fixture->close();
        }
    },
    'Scheduled managed Blog photos publish exactly once and retain frozen bytes after private removal' => static function () use ($draft, $schedule): void {
        $fixture = new BlogCheckedPublicationFixture(true, true);
        try {
            $article = $draft($fixture);
            [$release, $due] = $schedule($fixture, $article);
            test_assert_same(['selected' => 0, 'review' => 0], $fixture->blog->publishDueSchedules($due->modify('-1 second')));
            test_assert_same(['selected' => 1, 'review' => 0], $fixture->blog->publishDueSchedules($due));
            $delivery = $fixture->blog->selectedDelivery(1, 10);
            test_assert_same($release['id'], $delivery['id']);
            $bytes = base64_decode(BlogCheckedPublicationFixture::PNG, true);
            test_assert_same($bytes, $delivery['files']['blog/media/' . hash('sha256', $bytes) . '.png']);
            unlink($fixture->image);
            test_assert_same($delivery, $fixture->blog->selectedDelivery(1, 10));
            test_assert_same(['selected' => 0, 'review' => 0], $fixture->blog->publishDueSchedules($due->modify('+1 hour')));
            test_assert_same('selected', $fixture->pdo->query('SELECT status FROM website_blog_scheduled_releases')->fetchColumn());
            test_assert_same(1, (int) $fixture->pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.checked_release_selected'")->fetchColumn());
        } finally {
            $fixture->close();
        }
    },
    'Changed or missing managed photos pause due approval without altering the previous release audit or jobs' => static function () use ($publicationState, $draft, $select, $schedule): void {
        foreach (['replace', 'delete'] as $change) {
            $fixture = new BlogCheckedPublicationFixture(true, true);
            try {
                $previous = $draft($fixture, 'Already selected story');
                $select($fixture, $previous);
                $delivery = $fixture->blog->selectedDelivery(1, 10);
                $article = $draft($fixture, 'Later scheduled story');
                [, $due] = $schedule($fixture, $article);
                $before = $publicationState($fixture);
                if ($change === 'replace') {
                    $fixture->setImage(base64_decode(BlogCheckedPublicationFixture::PNG, true) . 'unapproved replacement');
                } else {
                    unlink($fixture->image);
                }
                test_assert_same(['selected' => 0, 'review' => 1], $fixture->blog->publishDueSchedules($due));
                test_assert_same('needs_review', $fixture->pdo->query('SELECT status FROM website_blog_scheduled_releases')->fetchColumn());
                test_assert_same($delivery, $fixture->blog->selectedDelivery(1, 10));
                test_assert_same($before, $publicationState($fixture));
            } finally {
                $fixture->close();
            }
        }
    },
    'Managed photo safe read refusal cannot change the selected release audit or queued work' => static function () use ($publicationState, $draft, $select): void {
        foreach (['leaf-link', 'directory-link', 'missing', 'foreign-asset'] as $change) {
            $fixture = new BlogCheckedPublicationFixture(true, true);
            try {
                $article = $draft($fixture);
                $select($fixture, $article);
                $selected = $fixture->blog->selectedDelivery(1, 10);
                $fixture->app->blog()->saveDraft(1, 10, $article,
                    ['title' => 'Managed photo story', 'body' => 'New private revision.', 'asset_id' => 1], 1, 1);
                $candidate = $fixture->blog->prepare(1, 10, 1, $article, 2);
                if ($change === 'leaf-link') {
                    rename($fixture->image, $fixture->image . '.original');
                    symlink($fixture->image . '.original', $fixture->image);
                } elseif ($change === 'directory-link') {
                    $directory = dirname($fixture->image);
                    rename($directory, $directory . '-original');
                    symlink($directory . '-original', $directory);
                } elseif ($change === 'missing') {
                    unlink($fixture->image);
                } else {
                    $fixture->pdo->exec('UPDATE website_assets SET website_id=999 WHERE id=1');
                }
                $before = $publicationState($fixture);
                $review = $fixture->blog->ownerReview(1, 10, 1, $article, 2, null);
                test_assert_same(null, $review['candidate']);
                test_assert_true(is_string($review['blocked']) && $review['blocked'] !== '');
                test_assert_throws(fn () => $fixture->blog->prepare(1, 10, 1, $article, 2), RuntimeException::class);
                test_assert_throws(fn () => $fixture->blog->select(1, 10, 1, $article, 2, $candidate['generation'], $candidate['id']), RuntimeException::class);
                test_assert_same($selected, $fixture->blog->selectedDelivery(1, 10));
                test_assert_same($before, $publicationState($fixture));
            } finally {
                $fixture->close();
            }
        }
    },
    'Managed photo publication still refreshes current actor authority and paid website eligibility' => static function () use ($publicationState, $draft): void {
        foreach ([
            ['UPDATE users SET is_active=0 WHERE id=1', DomainException::class],
            ['DELETE FROM user_roles WHERE user_id=1', DomainException::class],
            ['UPDATE users SET customer_id=2 WHERE id=1', DomainException::class],
            ['UPDATE services SET customer_id=2 WHERE id=10', DomainException::class],
            ['UPDATE services SET parent_hold_service_id=10 WHERE id=10', RuntimeException::class],
            ['UPDATE websites SET builder_enrolled=0 WHERE id=20', DomainException::class],
        ] as [$sql, $exception]) {
            $fixture = new BlogCheckedPublicationFixture(true, true);
            try {
                $article = $draft($fixture);
                $candidate = $fixture->blog->prepare(1, 10, 1, $article, 1);
                $fixture->pdo->exec($sql);
                $before = $publicationState($fixture);
                test_assert_throws(fn () => $fixture->blog->prepare(1, 10, 1, $article, 1), $exception);
                test_assert_throws(fn () => $fixture->blog->select(1, 10, 1, $article, 1, $candidate['generation'], $candidate['id']), $exception);
                test_assert_same($before, $publicationState($fixture));
            } finally {
                $fixture->close();
            }
        }
    },
    'Managed photo checked release and audit remain atomic when selection audit fails' => static function () use ($publicationState, $draft, $select): void {
        $fixture = new BlogCheckedPublicationFixture(true, true);
        try {
            $article = $draft($fixture);
            $select($fixture, $article);
            $selected = $fixture->blog->selectedDelivery(1, 10);
            $fixture->setImage(base64_decode(BlogCheckedPublicationFixture::PNG, true) . 'replacement awaiting approval');
            $fixture->app->blog()->saveDraft(1, 10, $article,
                ['title' => 'Managed photo story', 'body' => 'New private revision.', 'asset_id' => 1], 1, 1);
            $candidate = $fixture->blog->prepare(1, 10, 1, $article, 2);
            $before = $publicationState($fixture);
            $fixture->pdo->exec("CREATE TRIGGER reject_managed_photo_audit BEFORE INSERT ON audit_logs
                WHEN NEW.action='blog.checked_release_selected' BEGIN SELECT RAISE(ABORT, 'injected audit failure'); END");
            test_assert_throws(fn () => $fixture->blog->select(1, 10, 1, $article, 2, $candidate['generation'], $candidate['id']), RuntimeException::class);
            test_assert_same($selected, $fixture->blog->selectedDelivery(1, 10));
            test_assert_same($before, $publicationState($fixture));
        } finally {
            $fixture->close();
        }
    },
];
