<?php

declare(strict_types=1);

use App\Services\BuilderReleasePreview;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$withPreview = static function (callable $test): void {
    $fixture = new BuilderPublicationFixture();
    try {
        $test($fixture, new BuilderReleasePreview($fixture->app));
    } finally {
        $fixture->cleanup();
    }
};

return [
    'website preview matches the checked files and writes no release, redirect or audit record' => static function () use ($withPreview): void {
        $withPreview(static function (BuilderPublicationFixture $f, BuilderReleasePreview $preview): void {
            $f->publication->save(1, 10, 1, 0, '/previous -> /contact', []);
            $candidate = $f->publication->review(1, 10)['candidate'];
            $manifest = json_decode($candidate['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
            $db = $f->app->db();
            $state = static fn (): array => [
                $f->revision(),
                $db->query('SELECT * FROM website_builder_releases')->fetchAll(),
                $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),
            ];
            $before = $state();
            $result = $preview->read(1, 10, $candidate['id'], null, null);
            test_assert_same($candidate['id'], $result['id']);
            test_assert_same($manifest['site']['origin'], $result['origin']);
            test_assert_same($manifest['redirects'], $result['redirects']);
            test_assert_same(['/', '/contact'], array_column($result['pages'], 'path'));
            test_assert_same([$candidate['files']['index.html'], $candidate['files']['contact/index.html']],
                array_column($result['pages'], 'html'));
            test_assert_same(['', ''], array_column($result['pages'], 'change'));
            foreach ($manifest['pages'] as $binding) {
                test_assert_same($result, $preview->read(1, 10, null, $binding['page_id'], $binding['revision_id']));
            }
            test_assert_same($before, $state());
        });
    },
    'website preview rejects outdated reviews, revisions and omissions without reviving a previously public page' => static function () use ($withPreview): void {
        $withPreview(static function (BuilderPublicationFixture $f, BuilderReleasePreview $preview): void {
            $first = $f->publish();
            $f->rename();
            $f->publication->save(1, 10, 1, $f->revision(), '/contact -> /reach', []);
            $updated = $f->publication->review(1, 10)['candidate'];
            $manifest = json_decode($updated['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
            $contact = $manifest['pages'][1];
            $id = $contact['page_id'];
            $revision = $contact['revision_id'];
            test_assert_same(null, $preview->read(1, 10, $first, null, null));
            test_assert_same(null, $preview->read(1, 10, null, $id, $revision - 1));
            test_assert_same(null, $preview->read(1, 10, null, null, null));
            $current = $preview->read(1, 10, null, $id, $revision);
            test_assert_same('Moved', $current['pages'][1]['change']);
            test_assert_same('/reach', $current['pages'][1]['path']);
            $f->publication->save(1, 10, 1, $f->revision(), '/contact -> /', [$id]);
            test_assert_same(null, $preview->read(1, 10, null, $id, $revision));
            test_assert_same(null, $preview->read(1, 10, $updated['id'], null, null));
            $reduced = $f->publication->review(1, 10)['candidate']['id'];
            $onlyHome = $preview->read(1, 10, $reduced, null, null);
            test_assert_same(['/'], array_column($onlyHome['pages'], 'path'));
            test_assert_true(!str_contains($onlyHome['pages'][0]['html'], 'Updated sample contact.'));
            test_assert_same($first, $f->publication->selected(1, 10)['id']);
        });
    },
    'website preview maps visible sections to saved blocks without copying private content into the release' => static function () use ($withPreview): void {
        $withPreview(static function (BuilderPublicationFixture $f, BuilderReleasePreview $preview): void {
            $f->app->builder()->saveDraft(1, 10, $f->source->homePageId, [
                'title' => 'Studios', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'block_stack_json' => json_encode([
                    ['type' => 'hero', 'heading' => 'Opening hours', 'body' => 'Main studio'],
                    ['type' => 'content', 'heading' => 'Private opening', 'draft_only' => true],
                    ['type' => 'content', 'heading' => '', 'body' => ''],
                    ['type' => 'content', 'heading' => 'Opening hours', 'body' => 'Annex studio'],
                ], JSON_THROW_ON_ERROR),
            ], null);
            $candidate = $f->publication->review(1, 10)['candidate'];
            $manifest = json_decode($candidate['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
            $result = $preview->read(1, 10, $candidate['id'], null, null);
            $home = $result['pages'][0];
            test_assert_same((string) $manifest['pages'][0]['revision_id'], $home['revision']);
            test_assert_same([1, 4], $home['positions']);
            test_assert_same([], $result['pages'][1]['positions']);
            test_assert_same($candidate['files']['index.html'], $home['html']);
            test_assert_true(!str_contains($home['html'], 'data-link-block'));
            test_assert_true(!str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'Private opening'));
        });
    },
    'website preview stops at a broken saved link even when a previous release is valid' => static function () use ($withPreview): void {
        $withPreview(static function (BuilderPublicationFixture $f, BuilderReleasePreview $preview): void {
            $first = $f->publish();
            $f->app->builder()->saveDraft(1, 10, $f->source->homePageId, [
                'title' => 'Home', 'slug' => '/', 'is_homepage' => 1,
                'hero_heading' => 'Home', 'hero_body' => 'Our new website.',
                'button_label' => 'Missing page', 'button_url' => '/missing',
            ], null);
            $review = $f->publication->review(1, 10);
            test_assert_same(null, $review['candidate']);
            test_assert_same(null, $preview->read(1, 10, $first, null, null));
            $page = $review['website']['pages'][0];
            test_assert_same(null, $preview->read(1, 10, null, (int) $page['id'], (int) $page['current_revision_id']));
            test_assert_same($first, $f->publication->selected(1, 10)['id']);
        });
    },
];
