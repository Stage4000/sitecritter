<?php

declare(strict_types=1);

use App\Services\BlogConflict;
use Tests\Support\BlogCheckedPublicationFixture;

require_once dirname(__DIR__) . '/Support/BlogCheckedPublicationFixture.php';

$scheduleApproval = static function (BlogCheckedPublicationFixture $fixture, string $title = 'Scheduled story'): array {
    $now = new DateTimeImmutable('2030-04-10T10:00:00Z');
    $due = new DateTimeImmutable('2030-04-10T10:05:00Z');
    $article = $fixture->app->blog()->saveDraft(1, 10, null,
        ['title' => $title, 'body' => 'The approved story body.'], 0, 1);
    $fixture->app->blog()->savePublicationPlan(1, 10, $article, 1, 0,
        ['localTime' => '2030-04-10T06:05', 'timezone' => 'America/New_York', 'checkedUtc' => '2030-04-10T10:05:00Z'], 1, $now);
    $release = $fixture->blog->prepare(1, 10, 1, $article, 1);
    $fixture->blog->schedule(1, 10, 1, $article, 1, $release['generation'], $release['id'],
        ['version' => 1, 'utc' => '2030-04-10T10:05:00Z'], $now);
    return [$article, $release, $due];
};

return [
    'An approved Blog schedule publishes at its exact UTC instant and safely ignores a later replay' => static function () use ($scheduleApproval): void {
        $fixture = new BlogCheckedPublicationFixture();
        try {
            [$article, $release, $due] = $scheduleApproval($fixture);
            test_assert_same(['selected' => 0, 'review' => 0], $fixture->blog->publishDueSchedules($due->modify('-1 second')));
            test_assert_same(null, $fixture->blog->selectedDelivery(1, 10));
            $review = $fixture->blog->ownerReview(1, 10, 1, $article, 1, null, $due->modify('-1 minute'));
            test_assert_same('scheduled', $review['schedule']['status']);
            test_assert_same('2030-04-10T06:05', $review['schedule']['localTime']);
            test_assert_same('America/New_York', $review['schedule']['timezone']);
            test_assert_same(false, $review['schedule']['dueWaiting']);
            $waiting = $fixture->blog->ownerReview(1, 10, 1, $article, 1, null, $due);
            test_assert_same('scheduled', $waiting['schedule']['status']);
            test_assert_same(true, $waiting['schedule']['dueWaiting']);
            test_assert_same(null, $fixture->blog->selectedDelivery(1, 10));
            test_assert_same(['selected' => 1, 'review' => 0], $fixture->blog->publishDueSchedules($due));
            test_assert_same($release['id'], $fixture->blog->selectedDelivery(1, 10)['id']);
            test_assert_same('selected', $fixture->pdo->query('SELECT status FROM website_blog_scheduled_releases')->fetchColumn());
            $selected = $fixture->blog->ownerReview(1, 10, 1, $article, 1, null, $due);
            test_assert_same(false, $selected['schedule']['dueWaiting']);
            test_assert_same(['selected' => 0, 'review' => 0], $fixture->blog->publishDueSchedules($due->modify('+1 hour')));
            test_assert_same(1, (int) $fixture->pdo->query('SELECT generation FROM website_blog_release_heads')->fetchColumn());
            test_assert_same(1, (int) $fixture->pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.checked_release_selected'")->fetchColumn());
        } finally {
            $fixture->close();
        }
    },
    'Cancelled or stale scheduled Blog releases preserve the previous selection and require a fresh approval' => static function () use ($scheduleApproval): void {
        $changes = [
            static function (BlogCheckedPublicationFixture $fixture, int $article): void {
                $fixture->app->blog()->cancelPublicationPlan(1, 10, $article, 1, 1);
            },
            static function (BlogCheckedPublicationFixture $fixture, int $article): void {
                $fixture->app->blog()->saveDraft(1, 10, $article, ['title' => 'Changed story', 'body' => 'Private replacement.'], 1, 1);
            },
            static function (BlogCheckedPublicationFixture $fixture): void {
                $fixture->app->blog()->saveLayout(1, 10, 0, 'feature', true, 1);
            },
            static function (BlogCheckedPublicationFixture $fixture): void {
                $fixture->app->builder()->updateWebsiteSettings(1, 10, ['website_name' => 'New selected website'], 1);
                $fixture->publishBuilder();
            },
            static function (BlogCheckedPublicationFixture $fixture): void {
                $fixture->pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
            },
            static function (BlogCheckedPublicationFixture $fixture): void {
                $fixture->pdo->exec('UPDATE services SET parent_hold_service_id=10 WHERE id=10');
            },
        ];
        foreach ($changes as $change) {
            $fixture = new BlogCheckedPublicationFixture();
            try {
                $earlier = $fixture->app->blog()->saveDraft(1, 10, null, ['title' => 'Earlier story', 'body' => 'Already selected.'], 0, 1);
                $selected = $fixture->blog->prepare(1, 10, 1, $earlier, 1);
                $fixture->blog->select(1, 10, 1, $earlier, 1, $selected['generation'], $selected['id']);
                [$article, , $due] = $scheduleApproval($fixture);
                $change($fixture, $article);
                test_assert_same(['selected' => 0, 'review' => 1], $fixture->blog->publishDueSchedules($due));
                test_assert_same('needs_review', $fixture->pdo->query('SELECT status FROM website_blog_scheduled_releases')->fetchColumn());
                test_assert_same($selected['id'], $fixture->pdo->query('SELECT release_id FROM website_blog_release_heads')->fetchColumn());
                test_assert_same(1, (int) $fixture->pdo->query('SELECT COUNT(*) FROM website_blog_checked_releases')->fetchColumn());
            } finally {
                $fixture->close();
            }
        }
    },
    'A newer Blog draft explains the stale schedule without mutating its saved approval' => static function () use ($scheduleApproval): void {
        $fixture = new BlogCheckedPublicationFixture();
        try {
            [$article, , $due] = $scheduleApproval($fixture);
            $fixture->app->blog()->saveDraft(1, 10, $article, ['title' => 'Changed story', 'body' => 'Private replacement.'], 1, 1);
            $before = $fixture->pdo->query('SELECT * FROM website_blog_scheduled_releases')->fetch(PDO::FETCH_ASSOC);
            $review = $fixture->blog->ownerReview(1, 10, 1, $article, 2, null, $due);
            test_assert_same('needs_review', $review['schedule']['status']);
            test_assert_same('draft_changed', $review['schedule']['reviewReason']);
            test_assert_same(null, $review['schedulePlan']);
            test_assert_same(null, $fixture->blog->selectedDelivery(1, 10));
            test_assert_same($before, $fixture->pdo->query('SELECT * FROM website_blog_scheduled_releases')->fetch(PDO::FETCH_ASSOC));
            test_assert_same(['selected' => 0, 'review' => 1], $fixture->blog->publishDueSchedules($due));
            $after = $fixture->blog->ownerReview(1, 10, 1, $article, 2, null, $due);
            test_assert_same('needs_review', $after['schedule']['status']);
            test_assert_same(null, $after['schedule']['reviewReason']); // No persisted failure cause.
        } finally {
            $fixture->close();
        }
    },
    'Due schedules for the same Blog generation preserve the first selected release' => static function () use ($scheduleApproval): void {
        $fixture = new BlogCheckedPublicationFixture();
        try {
            [$first, $release, $due] = $scheduleApproval($fixture);
            [$second] = $scheduleApproval($fixture, 'Another scheduled story');
            test_assert_same(['selected' => 1, 'review' => 1], $fixture->blog->publishDueSchedules($due));
            test_assert_same($release['id'], $fixture->blog->selectedDelivery(1, 10)['id']);
            $states = $fixture->pdo->query('SELECT article_id,status FROM website_blog_scheduled_releases')->fetchAll(PDO::FETCH_KEY_PAIR);
            test_assert_same('selected', $states[$first]);
            test_assert_same('needs_review', $states[$second]);
        } finally {
            $fixture->close();
        }
    },
    'An unconfirmed scheduled Blog selection rolls back the release, pointer and audit together' => static function () use ($scheduleApproval): void {
        $fixture = new BlogCheckedPublicationFixture();
        try {
            [$article, $release, $due] = $scheduleApproval($fixture);
            test_assert_throws(fn () => $fixture->blog->schedule(1, 10, 1, $article, 1, $release['generation'],
                $release['id'], ['version' => 1, 'utc' => '2030-04-10T10:05:00Z'], $due), BlogConflict::class);
            $fixture->pdo->exec("CREATE TRIGGER reject_scheduled_selection BEFORE INSERT ON audit_logs
                WHEN NEW.action='blog.checked_release_selected' BEGIN SELECT RAISE(ABORT, 'injected audit failure'); END");
            test_assert_same(['selected' => 0, 'review' => 1], $fixture->blog->publishDueSchedules($due));
            test_assert_same('needs_review', $fixture->pdo->query('SELECT status FROM website_blog_scheduled_releases')->fetchColumn());
            test_assert_same(null, $fixture->blog->selectedDelivery(1, 10));
            test_assert_same(0, (int) $fixture->pdo->query('SELECT COUNT(*) FROM website_blog_checked_releases')->fetchColumn());
            test_assert_same(0, (int) $fixture->pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.checked_release_selected'")->fetchColumn());
        } finally {
            $fixture->close();
        }
    },
];
