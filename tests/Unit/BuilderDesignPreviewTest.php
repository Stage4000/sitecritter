<?php

declare(strict_types=1);

use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderSiteStyles;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'A shared preview excludes other sites, crossed revisions, restricted pages and unreadable entries' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $db = $app->db()->pdo();
            $editor = new BuilderSiteDesignEditor($app);
            $read = static fn (string $part) => $editor->read(1, 1, 10, '1:1:10:20', $part, true);
            $snapshot = $read('styles');
            [$home, $contact] = $snapshot['previews'];
            $style = BuilderSiteStyles::fromRequest(json_encode($snapshot['design'], JSON_THROW_ON_ERROR));
            $preview = static fn (int $id, int $revision) => $app->builder()->previewSiteDesign(
                1, 1, 10, '1:1:10:20', $snapshot['version'], $style, $id, $revision
            );

            // Give every unrelated target a distinct title so a leaked menu link
            // is visible even if the requested page body is correct.
            $schema = json_decode($db->query('SELECT content_json FROM website_page_revisions WHERE id='
                . (int) $contact['revision'])->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
            $page = $db->prepare('INSERT INTO website_pages (id,website_id,title,slug,current_revision_id) VALUES (?,?,?,?,?)');
            $revision = $db->prepare('INSERT INTO website_page_revisions (id,page_id,content_json) VALUES (?,?,?)');
            foreach ([
                [31, 21, 'Outside', $schema],
                [32, 20, 'Protected', ['page_access' => ['type' => 'members']] + $schema],
                [33, 20, 'Malformed', null],
                [34, 20, 'Unknown', ['version' => 900] + $schema],
                [35, 20, 'Crossed', $schema],
            ] as [$id, $site, $title, $saved]) {
                $page->execute([$id, $site, $title, '/' . strtolower($title), $id + 100]);
                $revision->execute([$id + 100, $id === 35 ? 31 : $id,
                    $saved === null ? '{' : json_encode($saved, JSON_THROW_ON_ERROR)]);
            }

            $db->exec('PRAGMA query_only = ON');
            foreach (['styles', 'header', 'footer'] as $part) {
                test_assert_same([$home, $contact], $read($part)['previews']);
            }
            foreach ([31, 32, 33, 34, 35] as $id) {
                test_assert_same(null, $preview($id, $id + 100));
            }
            $html = $preview((int) $home['id'], (int) $home['revision']);
            test_assert_true(is_string($html) && str_contains($html, 'Contact'));
            foreach (['Outside', 'Protected', 'Malformed', 'Unknown', 'Crossed'] as $title) {
                test_assert_true(!str_contains($html, $title), 'Unexpected menu entry ' . $title);
            }
        } finally {
            $fixture->cleanup();
        }
    },
    'A preview never updates the selected release and an acknowledged save can be retried after a page edit' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->publish();
            $selected = $fixture->publication->selectedDelivery(1, 10);
            $app = $fixture->app;
            $db = $app->db()->pdo();
            $editor = new BuilderSiteDesignEditor($app);
            $snapshot = $editor->read(1, 1, 10, '1:1:10:20', 'styles', true);
            $contact = $snapshot['previews'][1];
            $pin = ['id' => (int) $contact['id'], 'revision' => (int) $contact['revision']];
            $proposal = BuilderSiteStyles::fromRequest(json_encode(
                ['font' => 'editorial', 'palette' => 'grove'] + $snapshot['design'], JSON_THROW_ON_ERROR
            ));
            $preview = static fn () => $app->builder()->previewSiteDesign(
                1, 1, 10, '1:1:10:20', $snapshot['version'], $proposal, $pin['id'], $pin['revision']
            );
            $save = static fn () => $editor->save(
                1, 1, 10, '1:1:10:20', $snapshot['version'], $proposal, static function (): void {}, $pin
            );
            $db->exec('PRAGMA query_only = ON');
            $html = $preview();
            test_assert_true(is_string($html) && str_contains($html, 'background-color: #e4efdf'));
            test_assert_same($selected, $fixture->publication->selectedDelivery(1, 10));
            $db->exec('PRAGMA query_only = OFF');
            $saved = $save();
            test_assert_same(false, $saved['conflict']);
            $fixture->rename();
            $events = $db->query('SELECT COUNT(*) FROM service_events')->fetchColumn();
            test_assert_same(null, $preview());
            test_assert_same($saved, $save());
            test_assert_same($events, $db->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            test_assert_same($selected, $fixture->publication->selectedDelivery(1, 10));
        } finally {
            $fixture->cleanup();
        }
    },
];
