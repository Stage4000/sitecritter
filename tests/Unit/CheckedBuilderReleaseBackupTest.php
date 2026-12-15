<?php

declare(strict_types=1);

use App\Services\CheckedBuilderReleaseBackup;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$withRelease = static function (callable $test): void {
    $fixture = new BuilderPublicationFixture();
    try {
        $test($fixture, new CheckedBuilderReleaseBackup($fixture->app));
    } finally {
        $fixture->cleanup();
    }
};

return [
    'Checked release snapshot captures exact published revisions independently of newer drafts' => static function () use ($withRelease): void {
        $withRelease(static function (BuilderPublicationFixture $fixture, CheckedBuilderReleaseBackup $backup): void {
            test_assert_same(null, $backup->capture(10));
            $fixture->publication->save(1, 10, 1, $fixture->revision(), "/old -> /previous\n/previous -> /contact", []);
            $id = $fixture->publish();
            $pdo = $fixture->app->db()->pdo();
            $stored = $pdo->query('SELECT payload_json, draft_json FROM website_builder_releases')->fetch(PDO::FETCH_ASSOC);
            $query = $pdo->prepare('SELECT r.id, r.content_json FROM website_pages p
                JOIN website_page_revisions r ON r.id = p.published_revision_id WHERE p.id = :page');
            $query->execute(['page' => $fixture->source->contactPageId]);
            $published = $query->fetch(PDO::FETCH_ASSOC);
            $fixture->rename('/draft-only-address');
            $fixture->publication->save(1, 10, 1, $fixture->revision(), '/different-history -> /draft-only-address', []);

            $snapshot = $backup->capture(10);
            test_assert_same(2, $snapshot['version']);
            test_assert_same(CheckedBuilderReleaseBackup::SCOPE, $snapshot['scope']);
            test_assert_same(false, array_key_exists('website', $snapshot));
            $entry = $snapshot['checked_release'];
            test_assert_same($id, $entry['id']);
            test_assert_same($stored['payload_json'], $entry['payload_json']);
            test_assert_same($stored['draft_json'], $entry['draft_json']);
            $source = array_column($entry['source'], null, 'page_id')[$fixture->source->contactPageId];
            test_assert_same('/contact', $source['slug']);
            test_assert_same((int) $published['id'], $source['revision_id']);
            test_assert_same($published['content_json'], $source['content_json']);
            test_assert_same($entry, $backup->validate(10, json_decode(json_encode($snapshot, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR)));
        });
    },
    'Checked release snapshot rejects wrong identities, unsafe sources and changed immutable bytes' => static function () use ($withRelease): void {
        $withRelease(static function (BuilderPublicationFixture $fixture, CheckedBuilderReleaseBackup $backup): void {
            $fixture->publication->save(1, 10, 1, $fixture->revision(), '/old -> /contact', []);
            $fixture->publish();
            $snapshot = $backup->capture(10);
            $pdo = $fixture->app->db()->pdo();
            $pdo->beginTransaction();
            try {
                $changes = $pdo->query('SELECT total_changes()')->fetchColumn();
                test_assert_same($snapshot['checked_release'], $backup->validate(10, $snapshot));
                $legacy = $snapshot;
                $legacy['version'] = 1;
                test_assert_throws(fn () => $backup->validate(10, $legacy), RuntimeException::class, 'format');
                test_assert_throws(fn () => $backup->validate(11, $snapshot), RuntimeException::class, 'identity');

                $invalid = $snapshot;
                $invalid['checked_release']['website_id']++;
                test_assert_throws(fn () => $backup->validate(10, $invalid), RuntimeException::class, 'different website');
                $invalid = $snapshot;
                $invalid['checked_release']['id'] = str_repeat('0', 64);
                test_assert_throws(fn () => $backup->validate(10, $invalid), RuntimeException::class, 'identity');

                $invalid = $snapshot;
                $payload = json_decode($invalid['checked_release']['payload_json'], true, 512, JSON_THROW_ON_ERROR);
                $payload['files']['index.html'] = base64_encode('Changed fixture bytes.');
                $invalid['checked_release']['payload_json'] = json_encode($payload, JSON_THROW_ON_ERROR);
                test_assert_throws(fn () => $backup->validate(10, $invalid), RuntimeException::class, 'checksum');

                $invalid = $snapshot;
                $invalid['checked_release']['source'][0]['revision_id']++;
                test_assert_throws(fn () => $backup->validate(10, $invalid), RuntimeException::class, 'source revision');
                $invalid = $snapshot;
                $invalid['checked_release']['source'][0]['content_json'] = json_encode([
                    'sections' => [],
                    'page_access' => ['mode' => 'members', 'offer_id' => 1, 'offer_revision' => 1, 'visitor_copy' => 'Private sample'],
                ], JSON_THROW_ON_ERROR);
                test_assert_throws(fn () => $backup->validate(10, $invalid), RuntimeException::class, 'members-only');

                foreach (['null', 'false', '"Not a draft"'] as $plainJson) {
                    $invalid = $snapshot;
                    $invalid['checked_release']['draft_json'] = $plainJson;
                    test_assert_throws(fn () => $backup->validate(10, $invalid), RuntimeException::class, 'redirect draft is invalid');
                }

                $invalid = $snapshot;
                $invalid['checked_release']['draft_json'] = '{"rules":"/old -> /","omitted":[]}';
                test_assert_throws(fn () => $backup->validate(10, $invalid), RuntimeException::class, 'immutable redirects');
                test_assert_same($changes, $pdo->query('SELECT total_changes()')->fetchColumn());
            } finally {
                $pdo->rollBack();
            }
        });
    },
    'Checked release capture refuses incomplete published source and changed domain binding' => static function () use ($withRelease): void {
        $withRelease(static function (BuilderPublicationFixture $fixture, CheckedBuilderReleaseBackup $backup): void {
            $fixture->publish();
            $snapshot = $backup->capture(10);
            $pdo = $fixture->app->db()->pdo();
            $pdo->exec("UPDATE domains SET domain_name = 'different.customer-1.invalid' WHERE service_id = 10");
            test_assert_throws(fn () => $backup->capture(10), RuntimeException::class, 'origin no longer');
            test_assert_throws(fn () => $backup->validate(10, $snapshot), RuntimeException::class, 'origin no longer');
            $pdo->exec("UPDATE domains SET domain_name = 'site.customer-1.invalid' WHERE service_id = 10");
            $clear = $pdo->prepare('UPDATE website_pages SET published_revision_id = NULL WHERE id = :page');
            $clear->execute(['page' => $fixture->source->contactPageId]);
            test_assert_throws(fn () => $backup->capture(10), RuntimeException::class, 'source inventory');
        });
    },
];
