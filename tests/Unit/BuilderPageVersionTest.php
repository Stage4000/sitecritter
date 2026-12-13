<?php

declare(strict_types=1);

use App\View\BuilderPageVersion;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Builder compares the saved page revisions after publishing, editing and withdrawal' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $read = static function () use ($fixture): array {
                $context = $fixture->app->builder()->websiteForCustomerService(1, 10);
                return array_map(BuilderPageVersion::fromPage(...), $context['website']['pages']);
            };
            test_assert_same([BuilderPageVersion::Draft, BuilderPageVersion::Draft], $read());
            $fixture->publish();
            test_assert_same([BuilderPageVersion::Published, BuilderPageVersion::Published], $read());
            $fixture->rename();
            test_assert_same([BuilderPageVersion::Published, BuilderPageVersion::Changed], $read());
            $fixture->publication->withdraw(1, 10, 1, $fixture->revision());
            test_assert_same([BuilderPageVersion::Draft, BuilderPageVersion::Draft], $read());
            test_assert_same(true, BuilderPageVersion::Changed->hasUnpublishedChanges());
            test_assert_same(false, BuilderPageVersion::Published->hasUnpublishedChanges());
            test_assert_same(BuilderPageVersion::Draft, BuilderPageVersion::fromPage([
                'is_published' => '0', 'current_revision_id' => 12, 'published_revision_id' => '12',
            ]));
        } finally {
            $fixture->cleanup();
        }
    },
    'Unknown or incomplete publication records never claim to match a saved version' => static function (): void {
        $published = ['is_published' => '1', 'published_revision_id' => '401', 'current_revision_id' => 401];
        test_assert_same(BuilderPageVersion::Published, BuilderPageVersion::fromPage($published));
        foreach ([null, [], 0, -1, true, 'bad', '3.1', ' 401', '+401', '999999999999999999999999'] as $bad) {
            foreach (['current_revision_id', 'published_revision_id'] as $field) {
                $version = BuilderPageVersion::fromPage([$field => $bad] + $published);
                test_assert_same(BuilderPageVersion::Unknown, $version);
                test_assert_same(false, $version->hasUnpublishedChanges());
            }
        }
        test_assert_same(BuilderPageVersion::Unknown, BuilderPageVersion::fromPage([]));
    },
];
