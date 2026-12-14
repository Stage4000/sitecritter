<?php

declare(strict_types=1);

use App\Services\BuilderPageValidationException;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Visual editor renders typed blocks in source order without touching a draft or selected release' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->publish();
            $builder = $fixture->app->builder();
            $page = $fixture->source->homePageId;
            $before = $builder->previewHtml(1, 10, $page);
            $db = $fixture->app->db()->pdo();
            $db->exec('PRAGMA query_only = ON');
            $stack = json_encode([
                ['type' => 'hero', 'heading' => 'Light & shade', 'body' => '<script>keep this as text</script>'],
                ['type' => 'content', 'heading' => 'Not ready', 'draft_only' => true],
                ['type' => 'form', 'heading' => 'Paused form', 'enabled' => false],
                ['type' => 'content', 'heading' => 'Choose a fabric', 'body' => 'Cotton or linen?'],
            ], JSON_THROW_ON_ERROR);
            $html = $builder->canvasPreview(1, 10, $page, $stack, 'Autumn </title>', '#315842');
            preg_match_all('/data-canvas-block="(\d+)"/', $html, $matches);
            test_assert_same(['0', '3'], $matches[1]);
            foreach (['Light &amp; shade', '&lt;script&gt;', 'Choose a fabric', 'Cotton or linen?', '#315842',
                "form-action 'none'", "default-src 'none'", 'no-referrer'] as $fragment) {
                test_assert_true(str_contains($html, $fragment), 'Missing ' . $fragment);
            }
            foreach (['<script>', 'Autumn </title>', 'Not ready', 'Paused form', 'Public sample home.'] as $fragment) {
                test_assert_true(!str_contains($html, $fragment), 'Unexpected ' . $fragment);
            }
            test_assert_same($before, $builder->previewHtml(1, 10, $page));
            test_assert_true(!str_contains($before, 'data-canvas-block'));
        } finally {
            $fixture->cleanup();
        }
    },
    'Visual editor rechecks the website, current owner, plan, page and account standing on each refresh' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $render = static fn (int $customer, int $service, int $page): string =>
                $fixture->app->builder()->canvasPreview($customer, $service, $page,
                    '[{"type":"hero","heading":"Customer draft"}]', 'First page', '#225588');
            test_assert_true(str_contains($render(1, 10, 0), 'Customer draft'));
            foreach ([[2, 10, 0], [1, 55, 0], [1, 10, 999], [1, 10, -1]] as $invalid) {
                test_assert_throws(fn () => $render(...$invalid), DomainException::class);
            }
            $db = $fixture->app->db()->pdo();
            foreach ([
                'UPDATE plans SET builder_enabled = 0',
                'UPDATE websites SET builder_enrolled = 0',
                "UPDATE services SET status = 'suspended'",
                'UPDATE services SET parent_hold_service_id = 99',
                'UPDATE website_pages SET website_id = 77',
            ] as $statement) {
                $db->beginTransaction();
                $db->exec($statement);
                test_assert_throws(fn () => $render(1, 10, $fixture->source->homePageId), DomainException::class);
                $db->rollBack();
            }
        } finally {
            $fixture->cleanup();
        }
    },
    'Visual editor fails closed for unsupported blocks and unowned pictures' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->app->db()->pdo()->exec('PRAGMA query_only = ON');
            foreach (['{}', '[{"type":"unknown"}]', '[{"type":"hero","image_url":"/uploads/service-11/photo.png"}]',
                '[{"type":"hero","image_url":"/services/10/builder/project-media/2"}]'] as $stack) {
                test_assert_throws(fn () => $fixture->app->builder()->canvasPreview(1, 10, 0, $stack, 'New', '#225588'),
                    BuilderPageValidationException::class);
            }
        } finally {
            $fixture->cleanup();
        }
    },
];
