<?php

declare(strict_types=1);

use App\Application;
use App\Services\BuilderRedirectPublication;
use App\Services\CustomerSupportGrants;
use App\View\BuilderReleaseChoices;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Release directory distinguishes an empty plan from unknown or ambiguous page membership' => static function (): void {
        $pages = [['id' => 4], ['id' => '8']];
        test_assert_same([], BuilderReleaseChoices::directory($pages, [])->excluded);
        test_assert_same([8 => true], BuilderReleaseChoices::directory($pages, [8])->excluded);
        foreach ([null, [44], [4, 4], [8, 44]] as $ambiguous) {
            test_assert_same(null, BuilderReleaseChoices::directory($pages, $ambiguous)->excluded);
        }
        foreach ([null, [false], [['id' => '04']], [['id' => 4], ['id' => '4']]] as $invalid) {
            test_assert_same(null, BuilderReleaseChoices::directory($invalid, [4])->excluded);
        }
    },
    'Links back to release choices require an exact unambiguous saved local address' => static function (): void {
        $pages = [
            ['id' => 9, 'slug' => '/'],
            ['id' => 10, 'slug' => '/about'],
            ['id' => 11, 'slug' => '/about/'],
            ['id' => 12, 'slug' => '/events/spring/'],
            ['id' => 13, 'slug' => '//other.invalid'],
            ['id' => 14, 'slug' => '/contact#message'],
            ['id' => 15, 'slug' => '/contact'],
        ];
        test_assert_same(['/events/spring' => 12], BuilderReleaseChoices::omittedPaths($pages, [10, 12, 13, 14]));
        test_assert_same([], BuilderReleaseChoices::omittedPaths($pages, [11, 10]));
    },
    'Page planning is restricted to active, direct and matching customers' => static function (): void {
        $previous = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $actor = ['id' => '8', 'customer_id' => '42', 'roles' => ['customer']];
            $site = ['customer_id' => 42, 'status' => 'active'];
            test_assert_same(true, BuilderRedirectPublication::mayPlanPages($actor, $site, false));
            test_assert_same(false, BuilderRedirectPublication::mayPlanPages($actor, $site, true));
            foreach ([
                ['id' => ''], ['roles' => []], ['customer_id' => 6],
                ['roles' => ['customer', 'admin']], ['roles' => ['customer', 'support']],
                ['roles' => ['customer', 'support_agent']], ['support_mode' => 'admin_switch'],
            ] as $change) {
                test_assert_same(false, BuilderRedirectPublication::mayPlanPages($change + $actor, $site, false));
            }
            foreach ([['parent_hold_service_id' => 10], ['status' => 'suspended'], ['customer_id' => '42x']] as $change) {
                test_assert_same(false, BuilderRedirectPublication::mayPlanPages($actor, $change + $site, false));
            }
            foreach ([CustomerSupportGrants::SESSION_KEY, 'admin_customer_preview'] as $key) {
                $_SESSION = [$key => ['customer_id' => 42]];
                test_assert_same(false, BuilderRedirectPublication::mayPlanPages($actor, $site, false));
            }
        } finally {
            $_SESSION = $previous;
        }
    },
    'A proposal checks saved links without a publishing binding or any persisted selection' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        $previous = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $config = $fixture->app->config();
            unset($config['builder']['release_bindings']);
            $app = new Application($config);
            $reader = new BuilderRedirectPublication($app);
            $context = $reader->context(1, 10);
            $actor = ['id' => 1, 'customer_id' => 1, 'roles' => ['customer']];
            $check = ['rules' => '', 'omitted' => [$fixture->source->contactPageId], 'revision' => $fixture->revision()];
            $report = $reader->checkPageChoices($actor, $context, $check);
            test_assert_same(1, $report['scanned_pages']);
            test_assert_same([], $report['errors']);
            $saved = $reader->review(1, 10);
            test_assert_same(null, $saved['candidate']);
            test_assert_same(true, $saved['destination_unavailable'] ?? false);
            test_assert_same($context['redirect_state'], $saved['redirect_state']);
            test_assert_same(null, $reader->selectedDelivery(1, 10));
            test_assert_same([], $reader->linkExclusions(1, 10, 20));
            test_assert_same(null, $reader->linkExclusions(2, 10, 20));
            try {
                $reader->checkPageChoices(['customer_id' => 2] + $actor, $context, $check);
                throw new RuntimeException('The wrong customer received a link report.');
            } catch (DomainException $error) {
                test_assert_same('Open page choices as the website owner.', $error->getMessage());
            }
        } finally {
            $_SESSION = $previous;
            $fixture->cleanup();
        }
    },
];
