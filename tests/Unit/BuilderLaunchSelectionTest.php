<?php

declare(strict_types=1);

use App\Application;
use App\Services\BuilderLaunchSelection;
use App\Services\BuilderLinkReview;
use App\Services\OnboardingService;
use App\Services\SiteHealthChecklist;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$withSelection = static function (callable $test): void {
    $fixture = new BuilderPublicationFixture();
    try {
        $test($fixture);
    } finally {
        $fixture->cleanup();
    }
};

return [
    'Onboarding resumes saved pages and points to the recorded result of pending publications' => static function (): void {
        $policy = new OnboardingService();
        $service = ['id' => 10, 'name' => 'Example', 'status' => 'active', 'service_type' => 'website_hosting',
            'builder_enabled' => 1, 'website' => ['builder_enrolled' => 1, 'pages' => [['id' => 11]]],
            'domains' => [['id' => 1, 'domain_name' => 'site.example.invalid', 'status' => 'dns_ready', 'is_primary' => 1]],
            'certificates' => [['domain_id' => 1, 'common_name' => 'site.example.invalid', 'status' => 'active',
                'provider' => 'acme-dns01-certbot', 'issued_at' => gmdate('Y-m-d H:i:s', time() - 3600),
                'expires_at' => gmdate('Y-m-d H:i:s', time() + 86400 * 30)]]];
        foreach (['draft' => 'saved pages', 'failed' => 'publication failed', 'unpublished' => 'withdrawn',
            'queued' => 'pending', 'publishing' => 'pending'] as $state => $expected) {
            $service['website']['publish_status'] = $state;
            $checklist = $policy->serviceChecklist($service);
            $step = $checklist['next_step'];
            test_assert_true(str_contains($step['description'], $expected));
            test_assert_same($expected === 'pending' ? 'waiting' : 'action', $step['status']);
            $url = $expected === 'pending' ? '/services/10#site-health-check-2' : '/services/10/builder';
            test_assert_same($url, $step['action_url']);
            test_assert_same($url, $policy->dashboardSummary([['onboarding' => $checklist] + $service])['action_url']);
        }
    },
    'Launch selection follows page revisions across edits, omission, rollback and withdrawal' => static function () use ($withSelection): void {
        $withSelection(static function (BuilderPublicationFixture $fixture): void {
            $app = $fixture->app;
            $read = static fn () => BuilderLaunchSelection::read($app, 1, $app->services()->forCustomer(1, 10));
            test_assert_same(null, $read());
            $original = $fixture->publish();
            $selection = $read();
            test_assert_same(2, $selection->selected);
            test_assert_same(0, $selection->changed);
            test_assert_same(['same', 'same'], array_column($selection->pages, 'state'));
            test_assert_same('', $selection->differences());

            $fixture->rename('/contact');
            $selection = $read();
            test_assert_same(1, $selection->changed);
            test_assert_same('1 draft differs', $selection->differences());
            test_assert_same(['same', 'changed'], array_column($selection->pages, 'state'));
            $fixture->publish();
            test_assert_same(0, $read()->changed);

            $fixture->publication->save(1, 10, 1, $fixture->revision(), '/contact -> /', [$fixture->source->contactPageId]);
            test_assert_same(2, $read()->selected, 'Saving an omission does not change the selected release.');
            $fixture->publish();
            $selection = $read();
            test_assert_same(1, $selection->selected);
            test_assert_same(0, $selection->changed);
            test_assert_same(['same', 'outside'], array_column($selection->pages, 'state'));
            test_assert_same('1 outside selection', $selection->differences());

            $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $original);
            test_assert_same(['same', 'changed'], array_column($read()->pages, 'state'));
            $fixture->publication->withdraw(1, 10, 1, $fixture->revision());
            test_assert_same(null, $read());
            $service = $app->services()->forCustomer(1, 10);
            $check = (new SiteHealthChecklist())->checks($service, builderSelection: $selection)[2];
            test_assert_same('withdrawn', $check['state']);
        });
    },
    'A dated Builder selection documents the saved choice without claiming public access' => static function () use ($withSelection): void {
        $withSelection(static function (BuilderPublicationFixture $fixture): void {
            $fixture->publish();
            $app = $fixture->app;
            $service = $app->services()->forCustomer(1, 10);
            $pdo = $app->db()->pdo();
            $changes = $pdo->query('SELECT total_changes()')->fetchColumn();
            $selection = BuilderLaunchSelection::read($app, 1, $service);
            $policy = new SiteHealthChecklist();
            $at = new DateTimeImmutable('2026-11-17T00:00:00Z');
            $check = $policy->checks($service, $at, builderSelection: $selection)[2];
            test_assert_same('recorded', $check['state']);
            test_assert_same('2 pages selected', $check['summary']);
            test_assert_same('2026-11-17 00:00:00 UTC', $check['recorded_at']);
            test_assert_same('', $check['verified_at']);
            test_assert_same('/services/10/builder/releases#release-saved-pages', $check['action_url']);
            test_assert_same('unknown', $policy->checks($service, $at)[2]['state']);
            test_assert_same('unknown', $policy->checks($service, $at->modify('-1 second'), builderSelection: $selection)[2]['state']);
            test_assert_same('stale', $policy->checks($service, $at->modify('+25 hours'), builderSelection: $selection)[2]['state']);
            $steps = (new OnboardingService())->serviceChecklist($service)['steps'];
            $step = array_column($steps, null, 'title')['Build and publish your website'];
            test_assert_same('complete', $step['status']);
            test_assert_true(str_contains($step['description'], 'Check public access'));
            test_assert_same($changes, $pdo->query('SELECT total_changes()')->fetchColumn());
        });
    },
    'Selection cannot cross owner, website, plan or delivery boundaries' => static function () use ($withSelection): void {
        $withSelection(static function (BuilderPublicationFixture $fixture): void {
            $fixture->publish();
            $service = $fixture->app->services()->forCustomer(1, 10);
            $selection = BuilderLaunchSelection::read($fixture->app, 1, $service);
            test_assert_same(null, BuilderLaunchSelection::read($fixture->app, 2, $service));
            foreach ([
                ['customer_id' => 2], ['id' => 11], ['service_type' => 'email_service'], ['status' => 'suspended'],
                ['parent_hold_service_id' => 10], ['suspension_reason' => 'Held'], ['builder_enabled' => 0],
                ['website' => ['id' => 21]], ['website' => ['builder_enrolled' => 0]],
                ['website' => ['publish_status' => 'failed']], ['website' => ['published_at' => '2026-11-17 00:01:00']],
            ] as $change) {
                $other = array_replace_recursive($service, $change);
                test_assert_same(null, BuilderLaunchSelection::read($fixture->app, 1, $other));
                test_assert_same(false, $selection->matches($other));
            }
            $config = $fixture->app->config();
            $config['builder']['release_bindings'][10]['customer_id'] = 2;
            test_assert_same(null, BuilderLaunchSelection::read(new Application($config), 1, $service));
            unset($config['builder']['release_bindings']);
            test_assert_same(null, BuilderLaunchSelection::read(new Application($config), 1, $service));
        });
    },
    'A large launch comparison counts each page once and never shows a truncated list' => static function () use ($withSelection): void {
        $withSelection(static function (BuilderPublicationFixture $fixture): void {
            $app = $fixture->app;
            $release = $fixture->publish();
            $fixture->rename('/contact');
            $add = static fn (int $i) => $app->builder()->createPage(1, 10, [
                'title' => 'Studio session ' . $i, 'slug' => '/session-' . $i,
                'hero_heading' => 'Session ' . $i, 'hero_body' => 'A session outside the selected release.',
            ], 1);
            for ($i = 3; $i <= BuilderLinkReview::MAX_PAGES; ++$i) {
                $add($i);
            }
            $selection = BuilderLaunchSelection::read($app, 1, $app->services()->forCustomer(1, 10));
            test_assert_same(BuilderLinkReview::MAX_PAGES, count(array_unique(array_column($selection->pages, 'id'))));
            test_assert_same(2, $selection->selected);
            test_assert_same('1 draft differs · ' . (BuilderLinkReview::MAX_PAGES - 2) . ' outside selection', $selection->differences());
            $add(BuilderLinkReview::MAX_PAGES + 1);
            test_assert_same(null, BuilderLaunchSelection::read($app, 1, $app->services()->forCustomer(1, 10)));
            test_assert_same($release, $fixture->publication->context(1, 10)['redirect_state']['selected_release_id']);
        });
    },
    'An incomplete or mismatched saved selection never yields a partial comparison' => static function () use ($withSelection): void {
        $withSelection(static function (BuilderPublicationFixture $fixture): void {
            $fixture->publish();
            $app = $fixture->app;
            $pdo = $app->db()->pdo();
            $service = $app->services()->forCustomer(1, 10);
            foreach ([
                "UPDATE customers SET status = 'inactive' WHERE id = 1",
                'UPDATE services SET customer_id = 2',
                "UPDATE services SET suspension_reason = 'Held'",
                'UPDATE plans SET builder_enabled = 0',
                'UPDATE websites SET builder_enrolled = 0',
                "UPDATE websites SET publish_status = 'unpublished'",
                'UPDATE website_builder_releases SET website_id = 21',
                'UPDATE website_redirect_drafts SET selected_release_id = NULL',
                "UPDATE website_builder_releases SET id = 'invalid'; UPDATE website_redirect_drafts SET selected_release_id = 'invalid'",
                'UPDATE website_pages SET is_published = 0',
                'UPDATE website_pages SET current_revision_id = NULL WHERE id = 2',
                'UPDATE website_pages SET published_revision_id = (SELECT published_revision_id FROM website_pages WHERE id = 1) WHERE id = 2',
                'DROP TABLE website_builder_releases',
            ] as $change) {
                $pdo->beginTransaction();
                $pdo->exec($change);
                test_assert_same(null, BuilderLaunchSelection::read($app, 1, $service), $change);
                $pdo->rollBack();
            }
        });
    },
];
