<?php

declare(strict_types=1);

use App\Application;
use App\Hosting\ClaimedJobAttempt;
use App\Hosting\HostingRuntimeAdapter;
use App\Hosting\RuntimeCapabilities;
use App\Hosting\RuntimeReceipt;
use App\Hosting\RuntimeTarget;
use App\Services\BillingService;
use App\Services\BuilderRedirectPublication;
use App\Services\RawHostingCoverageSummary;
use App\Services\StripeService;
use Tests\Support\RawHostingPaidOrderFixture;

// Called only by RawHostingBillingTest in its own freshly migrated disposable database.
return static function (array $config, callable $seed, callable $transport): void {
    $runtime = new class implements HostingRuntimeAdapter {
        public bool $available = false;
        public function capabilities(): RuntimeCapabilities
        {
            return new RuntimeCapabilities(isolated: true, provision: true, suspend: true, reactivate: true);
        }

        public function reconcile(RuntimeTarget $target, string $state, string $operationId, ?ClaimedJobAttempt $attempt = null): RuntimeReceipt
        {
            test_assert_true($attempt !== null);
            if (!$this->available) throw new RuntimeException('Synthetic runtime interrupted');
            return new RuntimeReceipt($target->fingerprint(), $operationId, $state, true);
        }
    };
    $root = sys_get_temp_dir() . '/sc-builder-ready-' . bin2hex(random_bytes(10));
    mkdir($root, 0700);
    try {
        $config['paths'] = ['sites' => $root, 'uploads' => $root . '/uploads', 'views'=>dirname(__DIR__, 3) . '/views'];
        $app = new Application($config, $runtime);
        $db = $app->db()->pdo();
        $seed($db);
        $db->exec("SET time_zone='+00:00', timestamp=UNIX_TIMESTAMP('2026-11-01 10:00:00')");
        $default = new Application($config);
        test_assert_throws(fn () => $default->billing()->createOrderFromPlan(1, 1, null), RuntimeException::class);
        test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
        $db->exec("INSERT INTO roles(name) VALUES('customer')");
        $role = (int) $db->lastInsertId();
        $db->exec("INSERT INTO users(customer_id,name,email,password_hash,created_at,updated_at)
            VALUES(1,'Workshop owner','owner@example.invalid','fixture',NOW(),NOW())");
        $owner = (int) $db->lastInsertId();
        $db->exec("INSERT INTO user_roles(user_id,role_id,created_at) VALUES($owner,$role,NOW())");
        $_SESSION = ['auth_user_id'=>$owner, 'auth_generation'=>(int) $db->query("SELECT auth_generation FROM users WHERE id=$owner")->fetchColumn()];
        $app->router()->get('/services/{id}', [\App\Controllers\CustomerController::class, 'serviceDetail']);
        $app->router()->get('/dashboard', [\App\Controllers\CustomerController::class, 'dashboard']);
        $app->router()->get('/services/{id}/builder', [\App\Controllers\BuilderController::class, 'index']);
        $app->router()->get('/billing/invoices/{id}', [\App\Controllers\CustomerInvoiceDetailsController::class, 'details']);
        $read = static function (string $path, int $expected = 200) use ($app): string {
            $result = $app->router()->dispatch(new \App\Http\Request('GET', $path, [], [], '', []), $app);
            test_assert_same($expected, (new ReflectionProperty(\App\Http\Response::class, 'status'))->getValue($result), $path);
            return (new ReflectionProperty(\App\Http\Response::class, 'body'))->getValue($result);
        };
        $checkout = new BillingService($app, new StripeService('synthetic-key', RawHostingPaidOrderFixture::WEBHOOK_SECRET, $transport));
        $db->exec("UPDATE plans SET price_monthly=0.49 WHERE id=1");
        test_assert_same([], $app->catalog()->listPlans(1));
        test_assert_throws(fn () => $app->billing()->createOrderFromPlan(1, 1, $owner), RuntimeException::class, 'card minimum');
        test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM services')->fetchColumn());
        $db->exec("UPDATE plans SET price_monthly=90, currency='usd' WHERE id=1");
        test_assert_same([1], array_map('intval', array_column($app->catalog()->listPlans(1), 'id')));
        $invoice = $app->billing()->createOrderFromPlan(1, 1, $owner);
        test_assert_throws(fn () => $checkout->startStripeCheckoutForCustomer(2, $invoice, null), RuntimeException::class);
        test_assert_same('https://fixture.invalid/cs_disposable_raw_' . $invoice,
            $checkout->startStripeCheckoutForCustomer(1, $invoice, $owner));
        $service = (int) $db->query('SELECT id FROM services')->fetchColumn();
        $path = $root . '/service-' . $service . '/public';
        $subscription = static fn (): array => $db->query("SELECT sub.*, s.status AS service_status, s.billing_status
            FROM subscriptions sub JOIN services s ON sub.service_id=s.id WHERE s.id=$service")->fetch(PDO::FETCH_ASSOC);
        $count = static fn (string $sql): int => (int) $db->query("SELECT COUNT(*) FROM $sql")->fetchColumn();
        $stopped = static function () use ($subscription, $count, $invoice): void {
            $sub = $subscription();
            test_assert_same('pending_activation', $sub['status']);
            test_assert_same('paid', $sub['billing_status']);
            test_assert_same($invoice, (int) $sub['last_invoice_id']);
            foreach (['activated_at', 'current_period_starts_at', 'current_period_ends_at', 'next_invoice_at'] as $key) {
                test_assert_same(null, $sub[$key], $key);
            }
            test_assert_same(0, $count('raw_hosting_invoice_coverage'));
            test_assert_same(0, $count("service_events WHERE event_type='builder_coverage_started'"));
            test_assert_same(1, $count("service_events WHERE event_type='builder_hosting_prepaid'"));
            test_assert_same(1, $count("jobs WHERE type='service.provision'"));
            test_assert_same(1, $count('payments'));
        };

        RawHostingPaidOrderFixture::settle($app, $invoice, 1, 'unpaid', 9000);
        test_assert_same(0, $count('payments'));
        for ($i = 0; $i < 20; ++$i) {
            RawHostingPaidOrderFixture::settle($app, $invoice, 1, 'paid', 9000);
        }
        $stopped();
        test_assert_same($invoice, RawHostingCoverageSummary::pendingInitialInvoiceForWebsite($db, 1, $service, true));
        test_assert_same(null, RawHostingCoverageSummary::pendingInitialInvoiceForWebsite($db, 2, $service, true));
        test_assert_same(null, RawHostingCoverageSummary::pendingInitialInvoiceForWebsite($db, 1, $service));
        test_assert_same('queued', $subscription()['service_status']);
        $pending = $read("/services/$service");
        test_assert_true(str_contains($pending, 'Your first month starts when you can edit'));
        test_assert_true(str_contains($pending, 'href="/billing/invoices/' . $invoice . '"'));
        test_assert_true(!str_contains($pending, 'starts once SiteCritter confirms public access'));
        test_assert_throws(fn () => $app->provisioning()->provisionWebsiteService($service), RuntimeException::class);
        test_assert_true(!is_dir($path));
        $claim = static function (string $time, int $expected) use ($db, $app): array {
            $db->exec("SET timestamp=UNIX_TIMESTAMP('$time')");
            // Never deliver notifications from this isolated queue.
            $db->exec("UPDATE jobs SET available_at='2099-01-01' WHERE type='notification.deliver'");
            $job = $app->queue()->claimNext('builder-ready-fixture', ['service.provision']);
            test_assert_true(is_array($job));
            test_assert_same($expected, (int) $job['payload']['service_id']);
            return $job;
        };
        $retry = static function (array $job) use ($app, $stopped): void {
            $stopped();
            test_assert_true($app->queue()->fail((int) $job['id'], 'Synthetic setup interrupted', true, (int) $job['attempt_id']));
        };

        $first = $claim('2026-11-03 12:00:00', $service);
        test_assert_throws(fn () => $default->provisioning()->handle($first), RuntimeException::class);
        $db->exec("UPDATE service_events SET event_type='missing_fixture' WHERE event_type='builder_hosting_prepaid'");
        test_assert_throws(fn () => $app->provisioning()->handle($first), RuntimeException::class, 'prepayment record');
        $db->exec("UPDATE service_events SET event_type='builder_hosting_prepaid' WHERE event_type='missing_fixture'");
        $db->exec("UPDATE plans SET raw_hosting_pilot=1 WHERE id=1");
        test_assert_throws(fn () => $app->provisioning()->handle($first), RuntimeException::class, 'no longer eligible');
        $db->exec("UPDATE plans SET raw_hosting_pilot=0 WHERE id=1");
        test_assert_true(!is_dir($path));
        test_assert_throws(fn () => $app->provisioning()->handle($first), RuntimeException::class, 'An operator must inspect runtime state');
        test_assert_same('failed', $subscription()['service_status']);
        $failure = $read("/services/$service");
        test_assert_true(str_contains($failure, 'Setup stopped before Builder was ready.'));
        test_assert_true(!str_contains($failure, 'for the partial month'));
        test_assert_true(!str_contains($read('/dashboard'), 'for the partial month'));
        test_assert_true(str_contains($failure, 'id="website-setup-message"'));
        test_assert_true(str_contains($read("/billing/invoices/$invoice"), 'Setup needs attention.'));
        test_assert_same(0, $count('websites'));
        // Simulate operator reconciliation of this fixture's known zero-effect failure.
        $retry($first);
        $runtime->available = true;
        $second = $claim('2026-11-04 12:00:00', $service);
        file_put_contents($path . '/index.html', 'Keep this existing site');
        test_assert_throws(fn () => $app->provisioning()->handle($second), RuntimeException::class, 'empty website directory');
        test_assert_same('Keep this existing site', file_get_contents($path . '/index.html'));
        unlink($path . '/index.html');
        $retry($second);
        $third = $claim('2026-11-05 12:00:00', $service);
        $db->prepare("INSERT INTO websites(service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at)
            VALUES(?,'Existing',?,'draft','{}',0,NOW(),NOW())")->execute([$service, $path]);
        test_assert_throws(fn () => $app->provisioning()->handle($third), RuntimeException::class, 'existing website');
        test_assert_same(0, (int) $db->query('SELECT builder_enrolled FROM websites')->fetchColumn());
        $db->exec("DELETE FROM websites WHERE service_id=$service AND name='Existing'");
        $retry($third);

        // A late audit failure rolls back activation, enrollment and first coverage together.
        $fourth = $claim('2026-11-06 12:00:00', $service);
        $db->exec("CREATE TRIGGER stop_acceptance BEFORE INSERT ON audit_logs FOR EACH ROW
            BEGIN IF NEW.action='provisioning.completed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Acceptance interrupted'; END IF; END");
        test_assert_throws(fn () => $app->provisioning()->handle($fourth), PDOException::class, 'Acceptance interrupted');
        $db->exec('DROP TRIGGER stop_acceptance');
        test_assert_same(0, $count('websites'));
        $retry($fourth);

        // Retirement and price changes must not rewrite a paid order.
        $db->exec("UPDATE plans SET is_active=0, price_monthly=150 WHERE id=1");
        $last = $claim('2026-11-30 23:59:00', $service);
        test_assert_throws(fn () => $app->provisioning()->handle($first), RuntimeException::class);
        $stopped();
        $app->provisioning()->handle($last);
        $ready = $subscription();
        test_assert_same('active', $ready['service_status']);
        test_assert_same('current', $ready['billing_status']);
        test_assert_same('active', $ready['status']);
        test_assert_same('2026-11-30 23:59:00', $ready['activated_at']);
        test_assert_same('2026-11-30 23:59:00', $ready['current_period_starts_at']);
        test_assert_same('2026-12-30 23:59:00', $ready['current_period_ends_at']);
        test_assert_same($ready['current_period_ends_at'], $ready['next_invoice_at']);
        test_assert_same(1, $count("websites WHERE builder_enrolled=1 AND publish_status='draft' AND published_at IS NULL"));
        test_assert_same(1, $count("raw_hosting_invoice_coverage WHERE period_kind='first' AND amount_cents=9000"));
        test_assert_same(1, $count("service_events WHERE event_type='builder_coverage_started'"));
        test_assert_same(0, $count('website_pages'));
        test_assert_throws(fn () => $app->builder()->websiteForCustomerService(2, $service), RuntimeException::class);
        $app->templates()->seedDefaults();
        $overview = $read("/services/$service");
        test_assert_true(str_contains($overview, 'Latest paid hosting period'));
        foreach ([$overview, $read('/dashboard')] as $record) {
            test_assert_true(str_contains($record, 'Est. $2.91 for the partial month'));
            test_assert_true(str_contains($record, '2026-12-30T23:59:00Z'));
            test_assert_true(str_contains($record, '2027-01-01T00:00:00Z'));
            test_assert_true(str_contains($record, '$90.00 on the first of each month.'));
            test_assert_true(!str_contains($record, '$150.00 on the first'));
        }
        test_assert_same($ready, $subscription());
        test_assert_same(1, $count('invoices'));
        test_assert_true(!str_contains($overview, 'Your first month starts when you can edit'));
        test_assert_true(str_contains($read("/billing/invoices/$invoice"), 'First prepaid period'));
        $workspace = $read("/services/$service/builder");
        test_assert_true(str_contains($workspace, 'Start with a homepage'));
        test_assert_true(str_contains($workspace, 'Choose a starter design'));
        $editor = $app->builder()->websiteForCustomerService(1, $service);
        test_assert_same([], $editor['website']['pages']);
        test_assert_true($editor['website']['checked_preview_unavailable']);
        $page = $app->builder()->createPage(1, $service, [
            'title'=>'Workshop', 'slug'=>'/', 'is_homepage'=>1, 'hero_heading'=>'Open studio',
            'hero_body'=>'Explore the workshop and book a place at the next wheel class.',
        ], $owner);
        $app->provisioning()->handle($last);
        test_assert_true($app->queue()->complete((int) $last['id'], (int) $last['attempt_id']));
        test_assert_same($ready, $subscription());
        test_assert_same($page, (int) $app->builder()->websiteForCustomerService(1, $service)['website']['pages'][0]['id']);
        test_assert_same(1, $count("raw_hosting_invoice_coverage WHERE period_kind='first'"));
        test_assert_same(1, $count("websites WHERE publish_status='draft' AND published_at IS NULL"));
        test_assert_same(null, RawHostingCoverageSummary::pendingInitialInvoiceForWebsite($db, 1, $service, true));
        test_assert_same($invoice, RawHostingCoverageSummary::latestForWebsite($db, 1, $service)['invoiceId']);
        test_assert_same(null, RawHostingCoverageSummary::latestForWebsite($db, 2, $service));
        echo "PASS the claimed job creates a private editable workspace once after payment, failure, rollback and retry.\n";

        // Only an independent fixture binding and a matched primary domain
        // permit a checked release. Workspaces are already billed and editable.
        $websiteId = (int) $editor['website']['id'];
        $db->exec("INSERT INTO domains(customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
            VALUES(1,$service,'workshop.example.invalid',1,'dns_ready',NOW(),NOW())");
        $bound = new Application($config + ['builder'=>['release_bindings'=>[$service=>[
            'website_id'=>$websiteId, 'customer_id'=>1, 'origin'=>'https://workshop.example.invalid',
        ]]]]);
        $bound->db()->pdo()->exec("SET time_zone='+00:00', timestamp=UNIX_TIMESTAMP('2026-12-01 09:00:00')");
        $publisher = new BuilderRedirectPublication($bound);
        $review = $publisher->review(1, $service);
        test_assert_same(null, $review['release_error']);
        $candidate = $review['candidate']['id'];
        test_assert_same($candidate, $publisher->publish(1, $service, $owner, (int) $review['redirect_state']['revision'], $candidate));
        $response = (new \App\Hosting\CheckedBuilderReleaseHttp($publisher))->respond(1, $service, 'workshop.example.invalid', 'GET', '/');
        test_assert_same(200, (new ReflectionProperty(\App\Http\Response::class, 'status'))->getValue($response));
        test_assert_same($ready, $subscription());
        echo "PASS a later checked visitor release uses the owner’s payment without moving the anniversary.\n";

        // A fresh scheduler with the private hosting lane disabled must still
        // honor the Builder anniversary, price and first-of-month boundary.
        $sweep = static function (string $clock) use ($config): void {
            $worker = new Application($config);
            $worker->db()->pdo()->exec("SET time_zone='+00:00', timestamp=UNIX_TIMESTAMP('$clock')");
            $worker->billing()->handleRenewalSweep([]);
        };
        $sweep('2026-12-30 23:58:59');
        test_assert_same(1, $count('invoices'));
        $sweep('2026-12-30 23:59:00');
        $sweep('2026-12-31 09:00:00');
        test_assert_same(2, $count('invoices'));
        $bridge = (int) $db->query("SELECT invoice_id FROM raw_hosting_invoice_coverage
            WHERE period_kind='bridge' AND amount_cents=291 AND starts_at_utc='2026-12-30 23:59:00'
              AND ends_at_utc='2027-01-01 00:00:00'")->fetchColumn();
        test_assert_true($bridge > $invoice);
        $db->exec("SET timestamp=UNIX_TIMESTAMP('2027-01-02 10:00:00')");
        $checkout->startStripeCheckoutForCustomer(1, $bridge, $owner);
        RawHostingPaidOrderFixture::settle($app, $bridge, 1, 'paid', 291);
        test_assert_same('2027-01-01 00:00:00', $subscription()['next_invoice_at']);
        test_assert_true(!str_contains($read('/dashboard'), 'for the partial month'));
        test_assert_true(!str_contains($read("/services/$service"), 'for the partial month'));
        $sweep('2027-01-02 10:00:01');
        $sweep('2027-01-02 10:00:02');
        test_assert_same(3, $count('invoices'));
        $full = (int) $db->query("SELECT invoice_id FROM raw_hosting_invoice_coverage
            WHERE period_kind='monthly' AND amount_cents=9000 AND starts_at_utc='2027-01-01 00:00:00'
              AND ends_at_utc='2027-02-01 00:00:00'")->fetchColumn();
        test_assert_true($full > $bridge);
        $checkout->startStripeCheckoutForCustomer(1, $full, $owner);
        RawHostingPaidOrderFixture::settle($app, $full, 1, 'paid', 9000);
        test_assert_same('2027-02-01 00:00:00', $subscription()['next_invoice_at']);
        test_assert_same($ready['activated_at'], $subscription()['activated_at']);
        test_assert_same(1, $count("jobs WHERE type='service.provision'"));
        echo "PASS a late paid Builder bridge keeps the original monthly price and exact UTC boundaries.\n";

        // A second owner chooses a real starter instead of creating a blank
        // page. January 31 rolls to February 28, with a one-minute gap.
        $db->exec("UPDATE plans SET is_active=1, price_monthly=90 WHERE id=1");
        $starterInvoice = $app->billing()->createOrderFromPlan(2, 1, null);
        $checkout->startStripeCheckoutForCustomer(2, $starterInvoice, null);
        RawHostingPaidOrderFixture::settle($app, $starterInvoice, 2, 'paid', 9000);
        $other = (int) $db->query('SELECT id FROM services WHERE customer_id=2')->fetchColumn();
        $job = $claim('2027-01-31 23:59:00', $other);
        $app->provisioning()->handle($job);
        test_assert_true($app->queue()->complete((int) $job['id'], (int) $job['attempt_id']));
        $read("/services/$other", 302);
        $secondTerms = static function () use ($app, $other): ?\App\View\FirstHostingMonth {
            $rows = array_values(array_filter($app->billing()->listSubscriptionsForCustomer(2),
                static fn (array $sub): bool => (int) $sub['service_id'] === $other));
            test_assert_same(1, count($rows));
            return \App\View\FirstHostingMonth::fromSubscription($rows[0]);
        };
        $estimate = $secondTerms();
        test_assert_true($estimate?->freePartialMonth() === true);
        test_assert_same(0, $estimate?->partialCents);
        test_assert_true(!str_contains($read('/dashboard'), 'Est. $0.00 for the partial month'));
        $starter = $app->builder()->websiteForCustomerService(2, $other)['website'];
        test_assert_same([], $starter['pages']);
        test_assert_true(count($starter['available_templates']) > 0);
        $template = (int) $starter['available_templates'][0]['id'];
        test_assert_throws(fn () => $app->builder()->applyTemplate(1, $other, $template, $owner), RuntimeException::class);
        $app->builder()->applyTemplate(2, $other, $template, null);
        $saved = $app->builder()->websiteForCustomerService(2, $other)['website'];
        test_assert_true(count($saved['pages']) > 0);
        test_assert_same(null, $saved['published_at']);
        test_assert_same($page, (int) $app->builder()->websiteForCustomerService(1, $service)['website']['pages'][0]['id']);
        $sweep('2027-02-28 23:59:00');
        $sweep('2027-02-28 23:59:01');
        test_assert_same(1, $count('invoices WHERE customer_id=2'));
        test_assert_same(1, $count("raw_hosting_bridge_waivers WHERE first_invoice_id=$starterInvoice
            AND calculated_cents=0 AND waived_cents=0 AND ends_at_utc='2027-03-01 00:00:00'"));
        test_assert_same(1, $count("service_events WHERE service_id=$other AND event_type='renewal_bridge_waived'"));
        test_assert_same(null, $secondTerms());
        $freePeriod = RawHostingCoverageSummary::latestForWebsite($db, 2, $other);
        test_assert_same('$0.00', $freePeriod['waiver']['amount'] ?? null);
        test_assert_same(null, \App\View\FirstHostingMonth::fromReceipt($freePeriod ?? []));
        test_assert_same(null, RawHostingCoverageSummary::latestForWebsite($db, 1, $other));
        $sweep('2027-03-01 00:00:00');
        $sweep('2027-03-01 00:00:01');
        test_assert_same(2, $count('invoices WHERE customer_id=2'));
        test_assert_same(1, $count("invoices WHERE customer_id=2 AND status='unpaid' AND total_amount=90"));
        test_assert_same(1, $count("payments WHERE invoice_id=$starterInvoice"));
        echo "PASS another customer starts from a private template, gets the free partial month once and owes only the full renewal.\n";
    } finally {
        $_SESSION = [];
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) rmdir($entry->getPathname());
            else unlink($entry->getPathname());
        }
        rmdir($root);
    }
};
