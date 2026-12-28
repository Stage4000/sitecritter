<?php

declare(strict_types=1);

use App\Application;
use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Response;
use App\Services\BuilderRedirectPublication;
use App\Services\BuilderReleaseDestination;
use App\Services\BuilderReleaseDestinationUnavailable;
use App\Services\BuilderReleaseDomainUnavailable;
use App\Services\CheckedBuilderReleaseBackup;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'A publishing destination requires exact positive owner and site IDs and a canonical HTTPS origin' => static function (): void {
        $valid = ['customer_id' => 1, 'website_id' => 20, 'origin' => 'https://site.customer-1.invalid'];
        $host = static fn (array $changes): ?string => BuilderReleaseDestination::host($changes + $valid, 1, 20);
        test_assert_same('site.customer-1.invalid', $host([]));
        test_assert_same('site.customer-1.invalid', $host(['customer_id' => '1', 'website_id' => '20']));
        foreach ([true, [1], 1.0, 1.5, '1e0', '1?', ' 1', '+1', '01', 2, 0, null] as $customer) {
            test_assert_same(null, $host(['customer_id' => $customer]));
        }
        foreach (['20-old', '20.0', '20 ', '020', 20.75, 21, (string) PHP_INT_MAX . '0'] as $website) {
            test_assert_same(null, $host(['website_id' => $website]));
        }
        foreach (['http://site.invalid', 'https://Site.invalid', 'https://site.invalid/', 'https://site.invalid:443',
            'https://site.invalid?ref=1', 'https://localhost', 'https://127.0.0.1', 'https://bad_host.invalid', null] as $origin) {
            test_assert_same(null, $host(['origin' => $origin]));
        }
        foreach ([null, false, 1, [], (object) $valid] as $missing) {
            test_assert_same(null, BuilderReleaseDestination::host($missing, 1, 20));
        }
    },

    'A ready primary must stay unique and owned through review, delivery and rollback' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $db = $fixture->app->db()->pdo();
            $publication = $fixture->publication;
            $original = $fixture->publish();
            $fixture->rename();
            $ready = $publication->review(1, 10);
            $candidate = $ready['candidate']['id'];
            $revision = $fixture->revision();
            test_assert_same(false, $ready['website']['checked_preview_unavailable']);
            $db->exec("INSERT INTO domains VALUES (2,10,'alias.invalid',1,'ssl_active',0)");
            test_assert_same(false, $publication->review(1, 10)['website']['checked_preview_unavailable']);
            $get = static fn (): Response => (new CheckedBuilderReleaseHttp($publication))
                ->respond(1, 10, 'site.customer-1.invalid', 'GET', '/');
            $status = new ReflectionProperty(Response::class, 'status');
            $body = new ReflectionProperty(Response::class, 'body');
            $originalResponse = $get();
            test_assert_same(200, $status->getValue($originalResponse));
            foreach ([
                "UPDATE domains SET status='pending' WHERE id=1",
                "UPDATE domains SET domain_name='another.invalid' WHERE id=1",
                'UPDATE domains SET customer_id=2 WHERE id=1',
                'UPDATE domains SET is_primary=0 WHERE id=1',
                'UPDATE domains SET is_primary=1 WHERE id=2',
            ] as $change) {
                $db->exec($change);
                $review = $publication->review(1, 10);
                test_assert_same(null, $review['candidate']);
                test_assert_same(true, $review['website']['checked_preview_unavailable']);
                test_assert_same($original, $review['redirect_state']['selected_release_id']);
                test_assert_throws(fn () => $publication->assertDraftDestinationReady(1, 10), BuilderReleaseDomainUnavailable::class);
                $response = $get();
                test_assert_same(404, $status->getValue($response));
                test_assert_same('', $body->getValue($response));
                $db->exec("UPDATE domains SET customer_id=1, status='dns_ready', domain_name='site.customer-1.invalid', is_primary=1 WHERE id=1");
                $db->exec("UPDATE domains SET is_primary=0 WHERE id=2");
                $restored = $get();
                test_assert_same(200, $status->getValue($restored));
                test_assert_same($body->getValue($originalResponse), $body->getValue($restored));
            }
            $db->exec("UPDATE domains SET domain_name='changed.invalid' WHERE id=1");
            test_assert_throws(fn () => $publication->publish(1, 10, 1, $revision, $candidate), BuilderReleaseDomainUnavailable::class);
            test_assert_throws(fn () => $publication->rollback(1, 10, 1, $revision, $original), BuilderReleaseDomainUnavailable::class);
            test_assert_same($revision, $fixture->revision());
            $db->exec("UPDATE domains SET domain_name='site.customer-1.invalid', status='ssl_active' WHERE id=1");
            test_assert_same($original, $publication->selected(1, 10)['id']);
            test_assert_same($candidate, $publication->review(1, 10)['candidate']['id']);
        } finally {
            $fixture->cleanup();
        }
    },

    'Missing mapping explains the next step while keeping publication closed and drafts editable' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $config = $fixture->app->config();
            unset($config['builder']);
            $app = new Application($config);
            $publication = new BuilderRedirectPublication($app);
            $review = $publication->review(1, 10);
            test_assert_same(null, $review['candidate']);
            test_assert_true(str_contains($review['release_error'], 'SiteCritter support'));
            test_assert_true(str_contains($review['release_error'], 'service #10'));
            test_assert_true(str_contains($review['release_error'], 'Recheck saved pages'));
            test_assert_true(!str_contains($review['release_error'], 'operator'));
            test_assert_same(false, $review['website']['checked_release_binding']);
            test_assert_same(null, (new CheckedBuilderReleaseBackup($app))->capture(10));
            test_assert_same(0, $fixture->revision());
        } finally {
            $fixture->cleanup();
        }
    },

    'Changed operator identity holds selection, rollback, delivery and repair until the exact record returns' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $original = $fixture->publish();
            $fixture->rename();
            $active = $fixture->publish();
            $snapshot = (new CheckedBuilderReleaseBackup($fixture->app))->capture(10);
            $fixture->rename('/new-contact');
            $candidate = $fixture->publication->review(1, 10)['candidate']['id'];
            $revision = $fixture->revision();
            $selected = $fixture->publication->selected(1, 10);
            test_assert_same($active, $selected['id']);
            foreach ([['website_id' => '20-old'], ['website_id' => 20.5], ['customer_id' => true],
                ['customer_id' => 2], ['origin' => 'https://site.customer-1.invalid/']] as $bad) {
                $config = $fixture->app->config();
                $config['builder']['release_bindings'][10] = $bad + $config['builder']['release_bindings'][10];
                $app = new Application($config);
                $publication = new BuilderRedirectPublication($app);
                $backup = new CheckedBuilderReleaseBackup($app);
                $review = $publication->review(1, 10);
                test_assert_same(null, $review['candidate']);
                test_assert_same(true, $review['website']['checked_release_binding']);
                test_assert_same($active, $review['redirect_state']['selected_release_id']);
                test_assert_throws(fn () => $app->builder()->publishWebsite(1, 10, 1), RuntimeException::class, 'checked releases');
                test_assert_throws(fn () => $publication->assertDraftDestinationReady(1, 10), BuilderReleaseDestinationUnavailable::class);
                test_assert_throws(fn () => $publication->publish(1, 10, 1, $revision, $candidate), BuilderReleaseDestinationUnavailable::class);
                test_assert_throws(fn () => $publication->rollback(1, 10, 1, $revision, $original), BuilderReleaseDestinationUnavailable::class);
                test_assert_throws(fn () => $backup->capture(10), BuilderReleaseDestinationUnavailable::class);
                test_assert_throws(fn () => $backup->validate(10, $snapshot), BuilderReleaseDestinationUnavailable::class);
                $response = (new CheckedBuilderReleaseHttp($publication))->respond(1, 10, 'site.customer-1.invalid', 'GET', '/');
                test_assert_same(404, (new ReflectionProperty(Response::class, 'status'))->getValue($response));
                test_assert_same('', (new ReflectionProperty(Response::class, 'body'))->getValue($response));
                test_assert_same($revision, $fixture->revision());
                test_assert_same($selected, $fixture->publication->selected(1, 10));
            }
            test_assert_same($candidate, $fixture->publication->review(1, 10)['candidate']['id']);
            $fixture->publication->rollback(1, 10, 1, $revision, $original);
            test_assert_same($original, $fixture->publication->selected(1, 10)['id']);
            test_assert_same($candidate, $fixture->publication->review(1, 10)['candidate']['id']);
        } finally {
            $fixture->cleanup();
        }
    },
];
