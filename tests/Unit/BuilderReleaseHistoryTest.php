<?php

declare(strict_types=1);

use App\Http\Request;
use App\Services\BuilderService;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'An absent destination cannot re-enable legacy writes for a selected or withdrawn checked site' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $selected = $fixture->publish();
            $fixture->rename('/studio');
            $unbound = $fixture->source->application();
            $builder = $unbound->builder();
            $pdo = $unbound->db()->pdo();
            $current = $fixture->publication->review(1, 10)['candidate']['id'];
            foreach ([$selected, null] as $expected) {
                if ($expected === null) {
                    $fixture->publication->withdraw(1, 10, 1, $fixture->revision());
                }
                $changes = $pdo->query('SELECT total_changes()')->fetchColumn();
                test_assert_same(false, BuilderService::usesCheckedReleases($unbound, 10));
                test_assert_true(BuilderService::needsReleaseReview($unbound, 10));
                foreach ([
                    fn () => $builder->publishWebsite(1, 10, 1),
                    fn () => $builder->unpublishWebsite(1, 10, 1),
                    fn () => $builder->syncPublishedOutputForService(10),
                    fn () => $builder->restorePublishedSiteForService(10),
                    fn () => $builder->suspendPublishedSiteForService(10, 'Temporary hold'),
                ] as $action) {
                    test_assert_throws($action, RuntimeException::class, 'verify publishing');
                }
                test_assert_same($changes, $pdo->query('SELECT total_changes()')->fetchColumn());
                test_assert_same([], glob($fixture->source->root . '/published/*'));
                test_assert_same($expected, $unbound->backups()->selectedCheckedRelease(10));
                test_assert_same($current, $fixture->publication->review(1, 10)['candidate']['id']);
            }
            $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $selected);
            test_assert_same($selected, $fixture->publication->selected(1, 10)['id']);
        } finally {
            $fixture->cleanup();
        }
    },

    'Checked inquiries pause with a missing destination and keep the existing receipt through recovery' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $pdo = $fixture->app->db()->pdo();
            foreach (['submitted_name', 'submitted_email', 'submitted_phone', 'submitted_message', 'created_at'] as $column) {
                $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN ' . $column . ' TEXT');
            }
            $page = $fixture->source->contactPageId;
            $fixture->app->builder()->saveDraft(1, 10, $page, [
                'title' => 'Contact', 'slug' => '/contact', 'hero_heading' => 'Contact our studio',
                'hero_body' => 'Ask about a class.', 'form_enabled' => '1', 'form_heading' => 'Ask a question',
                'form_intro' => 'Tell us what you want to practice.', 'form_submit_label' => 'Send question',
                'form_success_message' => 'Question received.',
            ], null);
            $fixture->publish();
            $send = static fn (string $question): Request => new Request('POST', '/forms/submit/20/' . $page, [], [
                'name' => 'Visitor', 'email' => 'visitor@example.invalid', 'message' => $question,
            ], '', []);
            $rows = static fn () => $pdo->query('SELECT * FROM website_form_submissions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $forms = $fixture->app->forms();
            test_assert_same('Question received.', $forms->submit(20, $page, $send('Are mats available?')));
            $before = $rows();
            test_assert_count(1, $before);
            $unbound = $fixture->source->application();
            test_assert_throws(fn () => $unbound->forms()->submit(20, $page, $send('Is equipment provided?')), RuntimeException::class, 'not found');
            test_assert_same($before, $rows());
            test_assert_same('Question received.', $forms->submit(20, $page, $send('Are there evening classes?')));
            test_assert_count(2, $rows());
            test_assert_same($before[0], $rows()[0]);
        } finally {
            $fixture->cleanup();
        }
    },

    'Redirect drafts alone do not convert a legacy site and unavailable history cannot authorize new output' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $legacy = $fixture->source->application();
            $fixture->publication->save(1, 10, 1, 0, '/previous -> /contact', []);
            test_assert_same(false, BuilderService::needsReleaseReview($legacy, 10));
            $legacy->builder()->publishWebsite(1, 10, 1);
            test_assert_true(str_contains($fixture->source->publishedHtml(), 'Public sample home.'));
            $legacy->builder()->unpublishWebsite(1, 10, 1);
            $placeholder = $fixture->source->publishedHtml();
            test_assert_true(str_contains($placeholder, 'currently unpublished'));
            $legacy->db()->pdo()->exec('DROP TABLE website_builder_releases');
            test_assert_true(BuilderService::needsReleaseReview($legacy, 10));
            test_assert_throws(fn () => $legacy->builder()->publishWebsite(1, 10, 1), RuntimeException::class, 'verify publishing');
            test_assert_same($placeholder, $fixture->source->publishedHtml());
        } finally {
            $fixture->cleanup();
        }
    },
];
