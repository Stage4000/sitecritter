<?php

declare(strict_types=1);

use App\Services\BuilderPageHistory;
use App\Services\BuilderPageValidationException;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Page history pins the page, returns bounded metadata and marks the published version without changing the release' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->publish();
            $selection = $fixture->publication->selectedDelivery(1, 10);
            $pdo = $fixture->app->db()->pdo();
            $add = $pdo->prepare("INSERT INTO website_page_revisions(page_id,revision_number,created_at,content_json)
                SELECT 1,?,NOW(),content_json FROM website_page_revisions WHERE id=3");
            for ($i = 3; $i <= 45; $i++) $add->execute([$i]);
            $revision = (int) $pdo->lastInsertId();
            $pdo->exec("UPDATE website_pages SET current_revision_id=$revision WHERE id=1");
            $state = $pdo->query('SELECT * FROM website_pages ORDER BY id')->fetchAll();
            $history = new BuilderPageHistory($fixture->app);
            $read = static fn (?int $cursor) => $history->read(1, 1, 10, 1, '1:1:10:20', $revision, null, $cursor);
            $seen = [];
            $cursor = null;
            foreach ([20, 20, 5] as $size) {
                $list = $read($cursor);
                test_assert_same($size, count($list['versions']));
                test_assert_same($size === 20, $list['more']);
                foreach ($list['versions'] as $item) {
                    test_assert_same(['id', 'number', 'date', 'published'], array_keys($item));
                    test_assert_same($item['id'] === '3', $item['published']);
                    $seen[] = $item['number'];
                    $cursor = (int) $item['id'];
                }
            }
            test_assert_same(range(45, 1), $seen);
            test_assert_same(null, $history->read(1, 1, 10, 1, '1:1:10:20', 3, 1, null));
            test_assert_same($state, $pdo->query('SELECT * FROM website_pages ORDER BY id')->fetchAll());
            test_assert_same($selection, $fixture->publication->selectedDelivery(1, 10));
        } finally {
            $fixture->cleanup();
        }
    },
    'Page history projects typed content only and denies foreign, private and damaged revisions' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $pdo = $fixture->app->db()->pdo();
            $history = new BuilderPageHistory($fixture->app);
            $read = static fn (int $id = 1) => $history->read(1, 1, 10, 1, '1:1:10:20', 3, $id, null);
            test_assert_throws(static fn () => $read(2), BuilderPageValidationException::class);
            test_assert_throws(static fn () => $read(999), BuilderPageValidationException::class);
            test_assert_throws(static fn () => $history->read(1, 1, 10, 1, '1:1:10:21', 3, 1, null), DomainException::class);
            test_assert_throws(static fn () => $history->read(2, 2, 10, 1, '2:2:10:20', 3, 1, null), DomainException::class);
            $schema = ['version' => 2, 'theme' => ['unknown' => 'internal'], 'extra' => 'hidden',
                'sections' => [['type' => 'hero', 'heading' => 'Weekend in the hills', 'other' => 'private']]];
            $write = $pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');
            $write->execute([json_encode($schema), 1]);
            $detail = $read();
            test_assert_same(['identity', 'page', 'revision', 'source', 'blocks'], array_keys($detail));
            test_assert_same('Weekend in the hills', $detail['blocks'][0]['heading']);
            test_assert_true(!array_key_exists('other', $detail['blocks'][0]));
            $classic = ['version' => 1] + $schema;
            $write->execute([json_encode($classic), 1]);
            test_assert_same($detail, $read());
            foreach ([
                ['page_access' => null], ['page_access' => ['visibility' => 'members']],
                ['sections' => [['type' => 'hero', 'image_url' => '/uploads/service-21/sample.png']]],
                ['sections' => [['type' => 'hero', 'image_url' => '/services/10/builder/project-media/' . str_repeat('a', 32)]]],
                ['sections' => [['type' => 'unsupported']]], ['version' => 5],
            ] as $invalid) {
                $write->execute([json_encode($invalid + $schema), 1]);
                test_assert_throws(static fn () => $read(), BuilderPageValidationException::class);
            }
            $write->execute([json_encode($schema), 1]);
            foreach (['{', 'null', json_encode(['page_access' => null] + $schema)] as $invalid) {
                $write->execute([$invalid, 3]);
                test_assert_throws(static fn () => $read(), BuilderPageValidationException::class);
                test_assert_throws(static fn () => $history->read(1, 1, 10, 1, '1:1:10:20', 3, null, null), BuilderPageValidationException::class);
            }
        } finally {
            $fixture->cleanup();
        }
    },
];
