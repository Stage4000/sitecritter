<?php

declare(strict_types=1);

use App\Services\BillingService;
use App\Services\BuilderService;
use App\Services\ImportService;
use App\Services\OnboardingService;
use App\Services\ServiceOperationsService;
use Tests\Support\BillingRenewalApplication;
use Tests\Support\HostingOnlyApplication;

require_once dirname(__DIR__) . '/Support/HostingOnlyFakes.php';
require_once dirname(__DIR__) . '/Support/BillingRenewalFakes.php';

/** Existing plan entitlement must not adopt custom files or legacy website rows. */
function unenrolled_builder_fixture(?int $enrolled, callable $test): void
{
    $root = sys_get_temp_dir() . '/sitecritter-unenrolled-' . bin2hex(random_bytes(8));
    mkdir($root, 0700);
    $files = ['index.html' => 'Custom homepage', 'index.php' => '<?php echo "Customer";', '.htaccess' => 'DirectoryIndex index.php'];
    foreach ($files as $name => $contents) {
        file_put_contents($root . '/' . $name, $contents);
    }
    try {
        $app = new HostingOnlyApplication(1, $root);
        if ($enrolled !== null) {
            $app->query->servicesById[1]['website']['builder_enrolled'] = $enrolled;
        }
        $test($app, $root);
        foreach ($files as $name => $contents) {
            test_assert_same($contents, file_get_contents($root . '/' . $name));
        }
    } finally {
        foreach (array_keys($files) as $name) {
            unlink($root . '/' . $name);
        }
        rmdir($root);
    }
}

$tests = [];
foreach ([null, 0] as $enrolled) {
    $label = $enrolled === null ? 'missing' : 'zero';
    $tests['Builder entry points reject ' . $label . ' enrollment before reads, writes or uploads'] = static function () use ($enrolled): void {
        unenrolled_builder_fixture($enrolled, static function ($app, $root): void {
            $builder = new BuilderService($app);
            $calls = [
                static fn () => $builder->websiteForCustomerService(1, 1),
                static fn () => $builder->pageForCustomerService(1, 1, 1),
                static fn () => $builder->createPageDraftForCustomerService(1, 1),
                static fn () => $builder->createPage(1, 1, [], null),
                static fn () => $builder->saveDraft(1, 1, 1, [], null),
                static fn () => $builder->publishWebsite(1, 1, null),
                static fn () => $builder->updateWebsiteSettings(1, 1, [], null),
                static fn () => $builder->uploadAsset(1, 1, ['error' => UPLOAD_ERR_OK, 'tmp_name' => $root . '/index.html'], '', null),
                static fn () => $builder->applyTemplate(1, 1, 1, null),
                static fn () => $builder->unpublishWebsite(1, 1, null),
                static fn () => $builder->previewHtml(1, 1, 1),
            ];
            foreach ($calls as $call) {
                test_assert_throws($call, RuntimeException::class, 'has not explicitly enrolled');
            }
            test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            test_assert_same([], $app->jobs->dispatches);
        });
    };
    $tests['Imports reject ' . $label . ' enrollment at upload and queued execution'] = static function () use ($enrolled): void {
        unenrolled_builder_fixture($enrolled, static function ($app, $root): void {
            $imports = new ImportService($app);
            test_assert_throws(static fn () => $imports->queueSiteImport(1, 1, [
                'error' => UPLOAD_ERR_OK, 'name' => 'source.html', 'tmp_name' => $root . '/index.html',
            ], null), RuntimeException::class, 'has not explicitly enrolled');
            test_assert_same([], $app->jobs->dispatches);
            $statement = $app->db()->pdo()->prepare("INSERT INTO import_jobs (id, service_id, website_id, storage_path, original_filename, status) VALUES (1, 1, 1, :path, 'source.html', 'queued')");
            $statement->execute(['path' => $root . '/index.html']);
            test_assert_throws(static fn () => $imports->handle(['payload' => ['import_job_id' => 1]]), RuntimeException::class, 'has not explicitly enrolled');
            test_assert_same('failed', $app->db()->pdo()->query('SELECT status FROM import_jobs')->fetchColumn());
            test_assert_same(null, $app->db()->pdo()->query('SELECT started_at FROM import_jobs')->fetchColumn());
            test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
        });
    };
    $tests['Output sync and lifecycle preserve custom files for ' . $label . ' enrollment'] = static function () use ($enrolled): void {
        unenrolled_builder_fixture($enrolled, static function ($app): void {
            $builder = new BuilderService($app);
            foreach (['draft', 'published'] as $publication) {
                $app->query->servicesById[1]['website']['publish_status'] = $publication;
                foreach (['active', 'suspending', 'suspended'] as $status) {
                    $app->query->servicesById[1]['status'] = $status;
                    $builder->syncPublishedOutputForService(1);
                }
            }
            test_assert_throws(static fn () => $builder->suspendPublishedSiteForService(1, 'Hold'), RuntimeException::class, 'hosting runtime adapter');
            test_assert_throws(static fn () => $builder->restorePublishedSiteForService(1), RuntimeException::class, 'hosting runtime adapter');
            $operations = new ServiceOperationsService($app);
            $app->query->childrenByParent[1] = [['id' => 2, 'service_type' => 'email_service', 'status' => 'active']];
            foreach (['queueSuspend', 'queueReactivate', 'handleSuspend', 'handleReactivate'] as $method) {
                $app->query->servicesById[1]['status'] = str_contains($method, 'Reactivate') ? 'suspended' : 'active';
                test_assert_throws(static fn () => match ($method) {
                    'queueSuspend' => $operations->queueSuspend(1, 'Hold', null),
                    'queueReactivate' => $operations->queueReactivate(1, null),
                    default => $operations->$method(['payload' => ['service_id' => 1]]),
                }, RuntimeException::class, 'hosting runtime adapter');
            }
            test_assert_same([], $app->jobs->dispatches);
            test_assert_same([], $app->lifecycle->calls);
            test_assert_same([], $app->mail->holds);
            test_assert_same([], $app->notifications()->notifications);
        });
    };
    $tests['Onboarding does not link to the builder for ' . $label . ' enrollment'] = static function () use ($enrolled): void {
        unenrolled_builder_fixture($enrolled, static function ($app): void {
            $checklist = (new OnboardingService())->serviceChecklist($app->query->servicesById[1]);
            test_assert_true(!str_contains(json_encode($checklist, JSON_THROW_ON_ERROR), '/builder'));
            $builderStep = $checklist['steps'][3];
            test_assert_same('Review builder enrollment', $builderStep['title']);
            test_assert_same('/services/1#website', $builderStep['action_url']);
        });
    };
    $tests['Mixed collections sweep rehydrates and skips ' . $label . ' enrollment without blocking email'] = static function () use ($enrolled): void {
        $app = new Tests\Support\MixedBillingApplication(0, '/unused');
        // Candidate SQL advertises service 2 as builder-enabled; its current website is not enrolled.
        $app->query->servicesById[2] = ['id' => 2, 'service_type' => 'website_hosting', 'builder_enabled' => 1,
            'status' => 'active', 'website' => $enrolled === null ? [] : ['builder_enrolled' => $enrolled]];
        $app->query->servicesById[3] = ['id' => 3, 'customer_id' => 1, 'service_type' => 'email_service', 'builder_enabled' => 0, 'status' => 'active'];
        $candidates = [];
        $admit = static function (int $service, int $invoice, int $customer, int $grace) use (&$candidates): bool {
            $candidates[] = [$service, $invoice, $customer, $grace];
            return true;
        };
        (new ReflectionMethod(BillingService::class, 'collectBillingSuspensions'))->invoke(new BillingService($app), $admit);
        test_assert_same([[3, 3, 1, 7]], $candidates);
        test_assert_same([], $app->jobs->dispatches);
        test_assert_same([1, 2], array_column($app->audit()->logs, 'entity_id'));
        test_assert_same(['billing.suspension_blocked', 'billing.suspension_blocked'], array_column($app->audit()->logs, 'action'));
        test_assert_same([1, 2], array_column(array_column($app->audit()->logs, 'context'), 'invoice_id'));
    };
}
$tests['Mixed renewal settlement skips missing and zero enrollment, preserves enrolled and email reactivation'] = static function (): void {
    $app = new BillingRenewalApplication(true);
    $billing = new BillingService($app);
    $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
        'id' => 'cs_enrollment_fixture', 'object' => 'checkout.session', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 9000, 'currency' => 'usd', 'metadata' => ['invoice_id' => '1', 'customer_id' => '1'],
    ]]], JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, 'whsec_renewal_fixture');
    $billing->handleStripeWebhook($payload, $signature);
    $pdo = $app->db()->pdo();
    test_assert_same('paid', $pdo->query('SELECT status FROM invoices')->fetchColumn());
    test_assert_same(5, (int) $pdo->query("SELECT COUNT(*) FROM services WHERE billing_status = 'current'")->fetchColumn());
    test_assert_same(5, (int) $pdo->query("SELECT COUNT(*) FROM subscriptions WHERE status = 'active' AND current_period_ends_at = '2099-02-01 00:00:00'")->fetchColumn());
    test_assert_same([2, 3], array_column(array_column($app->jobs->dispatches, 'payload'), 'service_id'));
    test_assert_same([2, 3], array_column($app->lifecycle->calls, 'service_id'));
    $blocked = array_values(array_filter($app->auditLog->logs, static fn ($log) => $log['action'] === 'billing.reactivation_blocked'));
    test_assert_same([1, 4, 5], array_column($blocked, 'entity_id'));
    test_assert_same([1, 1, 1], array_column(array_column($blocked, 'context'), 'invoice_id'));
    $billing->handleStripeWebhook($payload, $signature);
    test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    test_assert_count(2, $app->jobs->dispatches);
    test_assert_count(2, $app->lifecycle->calls);
    test_assert_count(1, $app->messages->notifications);
};
return $tests;
