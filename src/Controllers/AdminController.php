<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\AdminPaymentHistory;
use App\Services\AdminCatalogDraft;
use App\Services\AdminServiceBilling;
use App\Services\AdminWebsiteLaunch;
use App\Services\BackupRecoveryScope;
use App\Services\BuilderService;
use App\Services\CheckedBuilderReleaseBackup;
use App\Services\CertificateExpiryQueue;
use App\Services\DomainExpiryQueue;
use App\Services\LocalBackupProof;
use DateTimeImmutable;
use App\Services\CustomerSupportGrants;
use App\Services\OperatorAlertQueueService;
use App\Services\PlatformSuperAdmin;
use App\Services\QueuedRestoreWithdrawal;
use App\Services\RegistrarOperationLedger;
use PDO;
use RuntimeException;

class AdminController
{
    public function __construct(private readonly Application $app)
    {
    }

    /** @psalm-api */
    public function expiringDomains(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $page = filter_var($request->input('page', '1'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => DomainExpiryQueue::MAX_PAGE],
        ]);
        $filter = DomainExpiryQueue::filter($request->input('view'));
        try {
            $queue = DomainExpiryQueue::listing($this->app->db()->pdo(), new DateTimeImmutable(), $page === false ? 1 : $page, $filter);
        } catch (\Throwable) {
            return $this->app->render('admin/domain-expiry', ['unavailable' => true, 'expiryFilter' => $filter], 503)->withHeaders([
                'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
            ]);
        }

        return $this->app->render('admin/domain-expiry', $queue + ['expiryFilter' => $filter])->withHeaders([
            'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function dashboard(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        try {
            $activity = (new OperatorAlertQueueService($this->app))->overview((int) $guard['id']);
        } catch (\Throwable) {
            // Unverifiable triage must not look like an empty queue or fall back to raw diagnostics.
            $activity = null;
        }
        $paymentHistory = (new AdminPaymentHistory($this->app))->recent();
        $certificateReviewTime = new DateTimeImmutable();

        $data = [
            'paymentHistory' => $paymentHistory,
            'websiteLaunchCounts' => AdminWebsiteLaunch::counts($this->app->db()->pdo()),
            'metrics' => [
                'customers' => $this->countQuery('SELECT COUNT(*) FROM customers'),
                'services' => $this->countQuery('SELECT COUNT(*) FROM services'),
                'unpaid_invoices' => $this->countQuery("SELECT COUNT(*) FROM invoices WHERE status = 'unpaid'"),
                'overdue_invoices' => $this->countQuery("SELECT COUNT(*) FROM invoices WHERE status = 'overdue'"),
                'queued_jobs' => $this->countQuery("SELECT COUNT(*) FROM jobs WHERE status IN ('queued', 'running')"),
                'mailboxes' => $this->countQuery('SELECT COUNT(*) FROM mailboxes'),
                'subscriptions' => $this->countQuery("SELECT COUNT(*) FROM subscriptions WHERE status = 'active'"),
                'pending_domains' => $this->countQuery("SELECT COUNT(*) FROM domains WHERE status = 'pending_dns'"),
                'expiring_registered_domains' => DomainExpiryQueue::count($this->app->db()->pdo(), new DateTimeImmutable()),
                'failed_mailboxes' => $this->countQuery("SELECT COUNT(*) FROM mailboxes WHERE status = 'failed'"),
                'queued_notifications' => $this->countQuery("SELECT COUNT(*) FROM notifications WHERE status = 'queued'"),
                'failed_notifications' => $this->countQuery("SELECT COUNT(*) FROM notifications WHERE status = 'failed'"),
                'unconfirmed_notifications' => $this->countQuery("SELECT COUNT(*) FROM notifications WHERE status IN ('submitting', 'unknown')"),
                'expiring_certificates' => CertificateExpiryQueue::count($this->app->db()->pdo(), $certificateReviewTime),
                'incomplete_certificate_dates' => CertificateExpiryQueue::count($this->app->db()->pdo(), $certificateReviewTime, 'incomplete-dates'),
                'open_operator_alerts' => $activity['open'] ?? null,
            ],
            'jobs' => $this->app->queue()->recent(8),
            'alerts' => $activity['alerts'] ?? null,
        ];
        return new Response($this->app->view()->render('admin/dashboard', $data), 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function customers(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $rawSearch = $request->input('q', '');
        if (!is_string($rawSearch) || strlen($rawSearch) > 480 || !mb_check_encoding($rawSearch, 'UTF-8')) {
            $search = '';
            $invalidSearch = true;
        } else {
            $search = trim($rawSearch, " \t\r\n");
            $invalidSearch = mb_strlen($search, 'UTF-8') > 120 || preg_match('/[\x00-\x1F\x7F]/', $search) === 1;
        }
        $accountId = null;
        if (!$invalidSearch && preg_match('/^#([0-9]+)$/D', $search, $matches) === 1) {
            $digits = ltrim($matches[1], '0');
            if ($digits === '' || strlen($digits) > strlen((string) PHP_INT_MAX)
                || (strlen($digits) === strlen((string) PHP_INT_MAX) && strcmp($digits, (string) PHP_INT_MAX) > 0)) {
                $invalidSearch = true;
            } else {
                $accountId = (int) $digits;
            }
        }
        $customers = [];
        if (!$invalidSearch) {
            $where = '';
            $params = [];
            if ($accountId !== null) {
                $where = 'WHERE c.id = :account_id';
                $params = ['account_id' => $accountId];
            } elseif ($search !== '') {
                // Treat LIKE metacharacters as literal characters in names and email addresses.
                $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $where = "WHERE c.name LIKE :name ESCAPE '!' OR c.billing_email LIKE :email ESCAPE '!'";
                $params = ['name' => $pattern, 'email' => $pattern];
            }
            $statement = $this->app->db()->pdo()->prepare(
                "SELECT c.*, COUNT(s.id) AS service_count
                 FROM customers c
                 LEFT JOIN services s ON s.customer_id = c.id
                 $where
                 GROUP BY c.id
                 ORDER BY c.id DESC"
            );
            $statement->execute($params);
            $customers = $statement->fetchAll(PDO::FETCH_ASSOC);
        }

        return $this->app->render('admin/customers', [
            'customers' => $customers,
            'customerSearch' => $invalidSearch ? '' : $search,
            'customerSearchInvalid' => $invalidSearch,
        ], $invalidSearch ? 422 : 200)->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** @psalm-api HTTP route registered in bootstrap/app.php. */
    public function customerDetail(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $invoiceService = CustomerSupportGrants::id($request->input('invoice_service'));
        if ($request->input('invoice_service') !== null && $invoiceService === null) {
            return new Response('Choose a valid service number.', 422, ['Cache-Control' => 'private, no-store']);
        }
        $customerId = (int) $request->route('id');
        $customer = $invoiceService === null
            ? $this->app->services()->customerDetail($customerId)
            : $this->app->services()->customerDetailForInvoiceService($customerId, $invoiceService);
        $invoiceServiceRecord = null;
        if ($invoiceService !== null) {
            $matching = array_map(static function (mixed $candidate) use ($invoiceService): ?array {
                return is_array($candidate) && CustomerSupportGrants::id($candidate['id'] ?? null) === $invoiceService
                    ? $candidate : null;
            }, (array) ($customer['services'] ?? []));
            $invoiceServiceRecord = array_values(array_filter($matching))[0] ?? null;
            if ($invoiceServiceRecord === null) {
                return new Response('Service invoices unavailable.', 404, ['Cache-Control' => 'private, no-store']);
            }
        }

        if (!$customer) {
            FlashMessages::add('danger', 'Customer not found.');

            return $this->app->redirect('/admin/customers');
        }

        $supportEnabled = $this->app->config('customer_support_enabled', false) === true && $customer['status'] === 'active';
        $supportUnavailable = false;
        $supportTargets = [];
        if ($supportEnabled) {
            try {
                $supportTargets = (new CustomerSupportGrants($this->app))->switchTargets((int) $customer['id']);
            } catch (\Throwable) {
                $supportUnavailable = true;
            }
        }
        $freePlans = $customer['status'] === 'active' && (new \App\Services\PlatformSuperAdmin($this->app))->currentAccess() !== null
            ? array_filter($this->app->catalog()->listPlans(), [\App\Services\FreeWebsiteSignup::class, 'eligible'])
            : [];
        $rawHostingAccess = null;
        $rawHostingApprovalReceipt = null;
        $rawHostingOfferState = null;
        if (\App\Services\PlatformSuperAdmin::isDirectSession()) {
            try {
                $rawHostingReview = (new \App\Services\RawHostingAccess($this->app))->review((int) $customer['id']);
                $rawHostingAccess = $rawHostingReview['approved'] ?? null;
                $rawHostingApprovalReceipt = $rawHostingReview['receipt'] ?? null;
                if ($rawHostingAccess || $customer['status'] === 'active') {
                    $rawHostingOfferState = (new \App\Services\RawHostingPurchasePolicy($this->app))->staffOfferState();
                }
            } catch (\PDOException) {
                // Before the migration is applied, the approval control is unavailable.
            }
        }
        $invoiceRows = is_array($customer['invoices'] ?? null) ? $customer['invoices'] : [];
        $checkoutReview = \App\Services\StripeCheckoutReview::display(
            $this->app->db()->pdo(), (int)$customer['id'], $invoiceRows
        );
        return $this->app->render('admin/customer-detail', compact('customer', 'supportEnabled', 'supportUnavailable', 'supportTargets', 'freePlans', 'rawHostingAccess', 'rawHostingApprovalReceipt', 'rawHostingOfferState', 'invoiceServiceRecord', 'checkoutReview'))
            ->withHeaders(['Cache-Control' => 'private, no-store, max-age=0']);
    }

    public function products(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $canEditProducts = (new \App\Services\PlatformSuperAdmin($this->app))->currentAccess() !== null;
        return $this->app->render('admin/products', [
            'plans' => $this->app->catalog()->plansForManagement($canEditProducts),
            'canEditProducts' => $canEditProducts,
        ])->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    public function storeProduct(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) { return $user; }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');
            return $this->app->redirect('/admin/products')->withHeaders(['Cache-Control'=>'private, no-store']);
        }
        $draft = AdminCatalogDraft::capture('create_product', AdminCatalogDraft::body($request, 'create_product'));
        if ($draft['errors'] !== []) { return $this->catalogFormResponse($draft, 422); }
        try {
            $this->app->catalog()->createProductWithPlan($draft['values'] + ['description'=>''], (int) $user['id']);
        } catch (\PDOException) {
            $draft['message'] = 'Creation could not be confirmed. Check the latest saved catalog before trying again.';
            $draft['paused'] = true;
            return $this->catalogFormResponse($draft, 503);
        } catch (RuntimeException $error) {
            $message = AdminCatalogDraft::validationMessage($error->getMessage());
            $draft['message'] = $message ?? 'Creation could not be confirmed. Check the latest saved catalog before trying again.';
            $draft['paused'] = $message === null;
            return $this->catalogFormResponse($draft, $message === null ? 503 : 422);
        } catch (\Throwable) {
            $draft['message'] = 'Creation could not be confirmed. Check the latest saved catalog before trying again.';
            $draft['paused'] = true;
            return $this->catalogFormResponse($draft, 503);
        }
        FlashMessages::add('success', 'Product and plan created.');
        return $this->app->redirect('/admin/products');
    }

    public function updateProduct(Request $request): Response
    {
        $policy = new \App\Services\PlatformSuperAdmin($this->app);
        if ($policy->currentAccess() === null) {
            return new Response('Super admin access required.', 403, ['Cache-Control' => 'private, no-store']);
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            return new Response('Invalid session token.', 403, ['Cache-Control' => 'private, no-store']);
        }
        $planId = \App\Services\PlatformSuperAdmin::id($request->route('id'));
        $actorId = \App\Services\PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null);
        if ($planId === null || $actorId === null) {
            return new Response('Plan not found.', 404, ['Cache-Control' => 'private, no-store']);
        }
        $draft = AdminCatalogDraft::capture('edit_product', AdminCatalogDraft::body($request, 'edit_product'), $planId);
        if (isset($draft['errors']['edit_version']) || preg_match('/\A[a-f0-9]{64}\z/D', $draft['values']['edit_version'] ?? '') !== 1) {
            $draft['message'] = 'This saved version cannot be verified. Open a fresh catalog before saving again.';
            $draft['paused'] = true;
            return $this->catalogFormResponse($draft, 409);
        }
        if ($draft['errors'] !== []) { return $this->catalogFormResponse($draft, 422); }
        try {
            $changed = $this->app->catalog()->updateProductPlan($planId, $draft['values'] + ['description'=>''], $actorId);
        } catch (\PDOException) {
            $draft['message'] = 'Saving could not be confirmed. Compare the latest saved catalog before trying again.';
            $draft['paused'] = true;
            return $this->catalogFormResponse($draft, 503);
        } catch (RuntimeException $error) {
            $stale = $error->getMessage() === 'This plan changed or is no longer available. Reload before editing.';
            $message = $stale ? 'This plan changed or is no longer available. Your draft is kept below; compare a fresh saved copy before saving again.'
                : AdminCatalogDraft::validationMessage($error->getMessage());
            $draft['message'] = $message ?? 'Saving could not be confirmed. Compare the latest saved catalog before trying again.';
            $draft['paused'] = $stale || $message === null;
            return $this->catalogFormResponse($draft, $stale ? 409 : ($message === null ? 503 : 422));
        } catch (\Throwable) {
            $draft['message'] = 'Saving could not be confirmed. Compare the latest saved catalog before trying again.';
            $draft['paused'] = true;
            return $this->catalogFormResponse($draft, 503);
        }
        FlashMessages::add($changed ? 'success' : 'info', $changed ? 'Product and plan updated.' : 'No changes to save.');
        return new Response('', 303, ['Location' => '/admin/products', 'Cache-Control' => 'private, no-store']);
    }

    public function removeProductFromSale(Request $request): Response
    {
        $policy = new \App\Services\PlatformSuperAdmin($this->app);
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($policy->currentAccess() === null) {
            return new Response('Super admin access required.', 403, $headers);
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            return new Response('Invalid session token.', 403, $headers);
        }
        $productId = \App\Services\PlatformSuperAdmin::id($request->route('id'));
        $actorId = \App\Services\PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null);
        if ($productId === null || $actorId === null) {
            return new Response('Product not found.', 404, $headers);
        }
        $version = $request->bodyInput('removal_version');
        if ($request->bodyInput('confirm_remove') !== '1' || !is_string($version)) {
            return new Response('Confirm removal from sale before continuing.', 422, $headers);
        }
        try {
            $this->app->catalog()->removeProductFromSale($productId, $version, $actorId);
            FlashMessages::add('success', 'Product removed from sale. Existing services and billing were not changed.');
        } catch (\PDOException) {
            FlashMessages::add('danger', 'The removal could not be confirmed. Reload the catalog before retrying.');
        } catch (RuntimeException $error) {
            FlashMessages::add('danger', $error->getMessage());
        }
        return new Response('', 303, $headers + ['Location' => '/admin/products']);
    }

    public function templates(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        return $this->app->render('admin/templates', [
            'templates' => $this->app->templates()->adminTemplates(),
        ]);
    }

    public function storeTemplate(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) { return $user; }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');
            return $this->app->redirect('/admin/templates')->withHeaders(['Cache-Control'=>'private, no-store']);
        }
        $draft = AdminCatalogDraft::capture('create_template', AdminCatalogDraft::body($request, 'create_template'));
        if ($draft['errors'] !== []) { return $this->templateFormResponse($draft, 422); }
        try {
            $this->app->templates()->createTemplate($draft['values'], (int) $user['id']);
        } catch (\PDOException) {
            $draft['message'] = 'Creation could not be confirmed. Check the latest templates before trying again.';
            $draft['paused'] = true;
            return $this->templateFormResponse($draft, 503);
        } catch (RuntimeException $error) {
            $message = AdminCatalogDraft::validationMessage($error->getMessage());
            $draft['message'] = $message ?? 'Creation could not be confirmed. Check the latest templates before trying again.';
            $draft['paused'] = $message === null;
            return $this->templateFormResponse($draft, $message === null ? 503 : 422);
        } catch (\Throwable) {
            $draft['message'] = 'Creation could not be confirmed. Check the latest templates before trying again.';
            $draft['paused'] = true;
            return $this->templateFormResponse($draft, 503);
        }
        FlashMessages::add('success', 'Template created.');
        return $this->app->redirect('/admin/templates');
    }

    /** @param array<mixed> $draft */
    private function catalogFormResponse(array $draft, int $status): Response
    {
        $headers = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer'];
        try { $this->app->auth()->refreshUser(); }
        catch (\Throwable) { return new Response('Your access could not be verified. Reload the catalog before continuing.', 503, $headers); }
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) { return $guard->withHeaders($headers); }
        $canEditProducts = (new \App\Services\PlatformSuperAdmin($this->app))->currentAccess() !== null;
        if (($draft['kind'] ?? '') === 'edit_product' && !$canEditProducts) {
            return new Response('Super admin access required.', 403, $headers);
        }
        $unavailable = false;
        try { $plans = $this->app->catalog()->plansForManagement($canEditProducts); }
        catch (\Throwable) {
            $plans = []; $unavailable = true; $status = 503; $draft['paused'] = true;
            $draft['message'] = 'The saved catalog could not be loaded. Keep this draft and open a fresh copy before saving.';
        }
        return $this->app->render('admin/products', ['plans'=>$plans, 'canEditProducts'=>$canEditProducts,
            'catalogDraft'=>$draft, 'catalogUnavailable'=>$unavailable], $status)->withHeaders($headers);
    }

    /** @param array<mixed> $draft */
    private function templateFormResponse(array $draft, int $status): Response
    {
        $headers = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer'];
        try { $this->app->auth()->refreshUser(); }
        catch (\Throwable) { return new Response('Your access could not be verified. Reload templates before continuing.', 503, $headers); }
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) { return $guard->withHeaders($headers); }
        $unavailable = false;
        try { $templates = $this->app->templates()->adminTemplates(); }
        catch (\Throwable) {
            $templates = []; $unavailable = true; $status = 503; $draft['paused'] = true;
            $draft['message'] = 'Saved templates could not be loaded. Keep this draft and open a fresh copy before saving.';
        }
        return $this->app->render('admin/templates', ['templates'=>$templates,
            'catalogDraft'=>$draft, 'catalogUnavailable'=>$unavailable], $status)->withHeaders($headers);
    }

    public function services(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $rawSearch = $request->input('q', '');
        $search = is_string($rawSearch) && strlen($rawSearch) <= 480 && mb_check_encoding($rawSearch, 'UTF-8')
            ? trim($rawSearch, " \t\r\n")
            : '';
        $invalidSearch = !is_string($rawSearch) || strlen($rawSearch) > 480 || !mb_check_encoding($rawSearch, 'UTF-8')
            || mb_strlen($search, 'UTF-8') > 120 || preg_match('/[\x00-\x1F\x7F]/', $search) === 1;
        $launchLabels = AdminWebsiteLaunch::LABELS;
        /** @var mixed $rawLaunch */
        $rawLaunch = $request->input('launch_stage', '');
        $launch = is_string($rawLaunch) && isset($launchLabels[$rawLaunch]) ? $rawLaunch : '';
        $invalidLaunch = $rawLaunch !== '' && $launch === '';
        $launchPredicate = AdminWebsiteLaunch::predicate($launch);
        /** @var mixed $rawBilling */
        $rawBilling = $request->input('billing_status', '');
        $billing = is_string($rawBilling) && isset(AdminServiceBilling::LABELS[$rawBilling]) ? $rawBilling : '';
        $invalidBilling = $rawBilling !== '' && $billing === '';
        /** @var mixed $rawBefore */
        $rawBefore = $request->input('before', '');
        $before = \App\Services\CustomerSupportGrants::id($rawBefore);
        $invalidCursor = $rawBefore !== '' && $before === null;
        $services = [];
        $nextBefore = null;
        $invalid = $invalidSearch || $invalidLaunch || $invalidBilling || $invalidCursor;
        if (!$invalid) {
            $conditions = [];
            $params = [];
            if ($search !== '') {
                $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $nameOrId = "c.name LIKE :customer ESCAPE '!' OR s.name LIKE :service ESCAPE '!'";
                $params = ['customer' => $pattern, 'service' => $pattern];
                $numericId = preg_match('/\A[1-9][0-9]*\z/D', $search) === 1
                    ? filter_var($search, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
                if ($numericId !== false) {
                    $nameOrId .= ' OR s.id = :service_id';
                    $params['service_id'] = $numericId;
                }
                $conditions[] = '(' . $nameOrId . ')';
            }
            if ($launchPredicate !== '') {
                $conditions[] = "s.service_type = 'website_hosting'";
                $conditions[] = $launchPredicate;
            }
            if ($billing !== '') {
                $conditions[] = 's.billing_status = :billing_status';
                $params['billing_status'] = $billing;
            }
            if ($before !== null) {
                $conditions[] = 's.id < :service_before';
                $params['service_before'] = $before;
            }
            $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
            $statement = $this->app->db()->pdo()->prepare(
                "SELECT s.id, s.name, s.status, s.suspension_reason, s.billing_status, s.updated_at, s.customer_id,
                        c.name AS customer_name, p.name AS product_name, pl.name AS plan_name
                 FROM services s
                 INNER JOIN customers c ON c.id = s.customer_id
                 INNER JOIN plans pl ON pl.id = s.plan_id
                 INNER JOIN products p ON p.id = pl.product_id
                 $where
                 ORDER BY s.id DESC LIMIT 51"
            );
            $statement->execute($params);
            $services = $statement->fetchAll(PDO::FETCH_ASSOC);
            if (count($services) > 50) {
                array_pop($services);
                $nextBefore = \App\Services\CustomerSupportGrants::id($services[49]['id'] ?? null);
            }
        }

        return $this->app->render('admin/services', [
            'services' => $services,
            'serviceSearch' => $invalidSearch ? '' : $search,
            'serviceSearchInvalid' => $invalidSearch,
            'websiteLaunchStage' => $launch,
            'websiteLaunchStageInvalid' => $invalidLaunch,
            'websiteLaunchStages' => $launchLabels,
            'serviceBillingStatus' => $billing,
            'serviceBillingInvalid' => $invalidBilling,
            'serviceBefore' => $before,
            'serviceNextBefore' => $nextBefore,
            'serviceCursorInvalid' => $invalidCursor,
        ], $invalid ? 422 : 200)->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** @psalm-api Read-only administration route for saved mailbox failures. */
    public function failedMailboxes(Request $request): Response
    {
        $user = $this->app->auth()->user();
        if ($user === null) {
            \App\Support\FlashMessages::add('warning', 'Sign in as an admin to continue.');
            return $this->app->redirect('/login');
        }
        if (!$this->app->auth()->hasRole('admin')) {
            \App\Support\FlashMessages::add('danger', 'You do not have access to that area.');
            return $this->app->redirect('/dashboard');
        }

        $headers = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];
        /** @var mixed $rawBefore */
        $rawBefore = $request->input('before', '');
        $before = \App\Services\CustomerSupportGrants::id($rawBefore);
        $invalidCursor = $rawBefore !== '' && $before === null;
        /** @var mixed $rawSearch */
        $rawSearch = $request->input('q', '');
        $search = is_string($rawSearch) && strlen($rawSearch) <= 1016 && mb_check_encoding($rawSearch, 'UTF-8')
            ? trim($rawSearch) : '';
        $invalidSearch = !is_string($rawSearch) || strlen($rawSearch) > 1016 || !mb_check_encoding($rawSearch, 'UTF-8')
            || mb_strlen($search, 'UTF-8') > 254 || preg_match('/[\x00-\x1F\x7F]/', $rawSearch) === 1;
        if ($invalidCursor || $invalidSearch) {
            return $this->app->render('admin/failed-mailboxes', [
                'rows' => [], 'nextBefore' => null, 'before' => null, 'invalidCursor' => $invalidCursor,
                'search' => $invalidSearch ? '' : $search, 'invalidSearch' => $invalidSearch,
            ], 422)->withHeaders($headers);
        }
        $rows = [];
        $nextBefore = null;
        $hasOlder = $before !== null ? ' AND m.id < :before' : '';
        $matchesSearch = $search !== ''
            ? " AND (m.email_address LIKE :address ESCAPE '!' OR s.name LIKE :service ESCAPE '!' OR c.name LIKE :customer ESCAPE '!')"
            : '';
        $statement = $this->app->db()->pdo()->prepare(
            "SELECT m.id, m.email_address, m.updated_at, s.id AS service_id, s.name AS service_name, c.name AS customer_name
               FROM mailboxes m
               INNER JOIN services s ON s.id = m.service_id AND s.service_type = 'email_service'
               INNER JOIN customers c ON c.id = s.customer_id
              WHERE m.status = 'failed'$hasOlder$matchesSearch
              ORDER BY m.id DESC LIMIT 31"
        );
        if ($before !== null) {
            $statement->bindValue('before', $before, \PDO::PARAM_INT);
        }
        if ($search !== '') {
            $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            foreach (['address', 'service', 'customer'] as $field) {
                $statement->bindValue($field, $pattern, \PDO::PARAM_STR);
            }
        }
        $statement->execute();
        while (($row = $statement->fetch(\PDO::FETCH_ASSOC)) !== false) {
            $id = \App\Services\CustomerSupportGrants::id($row['id'] ?? null);
            $serviceId = \App\Services\CustomerSupportGrants::id($row['service_id'] ?? null);
            if ($id === null || $serviceId === null
                || !is_string($row['email_address'] ?? null) || !is_string($row['updated_at'] ?? null)
                || !is_string($row['service_name'] ?? null) || !is_string($row['customer_name'] ?? null)) {
                continue;
            }
            if (count($rows) === 30) {
                $nextBefore = $rows[29]['id'];
                break;
            }
            $rows[] = [
                'id' => $id, 'serviceId' => $serviceId, 'address' => $row['email_address'],
                'updated' => $row['updated_at'], 'service' => $row['service_name'], 'customer' => $row['customer_name'],
            ];
        }
        return $this->app->render('admin/failed-mailboxes', [
            'rows' => $rows, 'nextBefore' => $nextBefore, 'before' => $before, 'invalidCursor' => false,
            'search' => $search, 'invalidSearch' => false,
        ])->withHeaders($headers);
    }

    public function serviceDetail(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $service = $this->app->services()->forAdmin((int) $request->route('id'));

        if (!$service) {
            FlashMessages::add('danger', 'Service not found.');

            return $this->app->redirect('/admin/services');
        }

        $id = (int) $service['id'];
        $checked = BuilderService::usesCheckedReleases($this->app, $id);
        $offsiteReview = (new \App\Services\OffsiteBackupReview($this->app))->forService($id);
        $localBackupVerification = null;
        if ($offsiteReview !== null) {
            $backupReference = \App\Services\PlatformSuperAdmin::id($request->input('verify_saved_backup'));
            if ($backupReference !== null) {
                try {
                    $evidence = LocalBackupProof::inspect(
                        $this->app->db()->pdo(), $id, $backupReference, (string) $this->app->config('paths.backups', '')
                    );
                    $status = match ($evidence) {
                        'verified' => 'matched',
                        'receipt_unavailable' => 'not_eligible',
                        default => 'unverified',
                    };
                } catch (\DomainException | \PDOException) {
                    $status = 'unverified';
                }
                $localBackupVerification = ['reference' => $backupReference, 'status' => $status];
            }
        }
        return $this->app->render('admin/service-detail', [
            'service' => $service,
            'legacyBackupRestoreBlocked' => $checked || $this->app->backups()->hasCheckedReleaseHistory($id),
            'checkedReleaseBinding' => $checked && (new CheckedBuilderReleaseBackup($this->app))->canRequestRepair($id),
            'initialWaiverInvoice' => $this->app->billing()->initialWaiverCandidate($id),
            'selectedCheckedRelease' => $checked ? $this->app->backups()->selectedCheckedRelease($id) : null,
            'offsiteCopyReview' => $offsiteReview,
            'localBackupVerification' => $localBackupVerification,
        ])->withHeaders(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function waiveInitialInvoice(Request $request): Response
    {
        $policy = new \App\Services\PlatformSuperAdmin($this->app);
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($policy->currentAccess() === null) {
            return new Response('Super admin access required.', 403, $headers);
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            return new Response('Invalid session token.', 403, $headers);
        }
        $serviceId = \App\Services\PlatformSuperAdmin::id($request->route('id'));
        $invoiceId = \App\Services\PlatformSuperAdmin::id($request->bodyInput('invoice_id'));
        $actorId = \App\Services\PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null);
        $reason = $request->bodyInput('reason');
        if ($serviceId === null || $invoiceId === null || $actorId === null || !is_string($reason)
            || $request->bodyInput('confirm_waiver') !== '1') {
            return new Response('Confirm the invoice waiver and enter a reason.', 422, $headers);
        }
        try {
            $this->app->billing()->waiveInitialInvoice($serviceId, $invoiceId, $actorId, $reason);
            FlashMessages::add('success', 'Initial invoice waived. No payment was recorded. Service setup was queued.');
        } catch (\PDOException) {
            FlashMessages::add('danger', 'The waiver could not be confirmed. Reload before retrying.');
        } catch (RuntimeException $error) {
            FlashMessages::add('danger', $error->getMessage());
        }
        return new Response('', 303, $headers + ['Location' => '/admin/services/' . $serviceId]);
    }

    public function suspendService(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        try {
            $this->app->operations()->queueSuspend(
                (int) $request->route('id'),
                (string) $request->input('reason'),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        FlashMessages::add('success', 'Service suspension queued.');

        return $this->app->redirect('/admin/services/' . $request->route('id'));
    }

    public function reactivateService(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        try {
            $this->app->operations()->queueReactivate((int) $request->route('id'), (int) $user['id']);
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        FlashMessages::add('success', 'Service reactivation queued.');

        return $this->app->redirect('/admin/services/' . $request->route('id'));
    }

    public function runRenewalSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->billing()->queueRenewalSweep((int) $user['id']);
        FlashMessages::add('success', 'Renewal sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runCollectionsSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->billing()->queueCollectionsSweep((int) $user['id']);
        FlashMessages::add('success', 'Collections sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runSslRenewalSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->ssl()->queueRenewalSweep((int) $user['id']);
        FlashMessages::add('success', 'SSL renewal sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runDelegationSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->domains()->queueDelegationSweep((int) $user['id']);
        FlashMessages::add('success', 'Domain delegation sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runRegistrarSyncSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->domains()->queueRegistrarSyncSweep((int) $user['id']);
        FlashMessages::add('success', 'Registrar domain sync sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runDnsReconciliationSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->dns()->queueReconciliationSweep((int) $user['id']);
        FlashMessages::add('success', 'DNS reconciliation sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runMailboxReconciliationSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->email()->queueMailboxReconciliationSweep((int) $user['id']);
        FlashMessages::add('success', 'Mailbox reconciliation sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function acknowledgeAlert(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $alertId = (int) $request->route('id');
        if ($alertId < 1) {
            FlashMessages::add('danger', 'Alert not found.');

            return $this->app->redirect('/admin');
        }

        $this->app->alerts()->acknowledge($alertId, (int) $user['id']);
        FlashMessages::add('success', 'Alert acknowledged.');

        return $this->app->redirect('/admin');
    }

    public function restoreBackup(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        $scope = $request->input('recovery_scope', BackupRecoveryScope::BUILDER_METADATA);
        try {
            if (!is_string($scope)) {
                throw new RuntimeException('Choose a valid backup recovery option.');
            }
            $this->app->backups()->queueRestore(
                (int) $request->route('id'),
                (int) $request->route('backupId'),
                (int) $user['id'],
                $scope
            );
        } catch (RuntimeException|\DomainException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        FlashMessages::add('success', $scope === CheckedBuilderReleaseBackup::SCOPE ? 'Checked release repair queued. The owner can review the repaired release when it is ready.' : 'Backup restore queued.');

        return $this->app->redirect('/admin/services/' . $request->route('id'));
    }

    /** @psalm-api Dispatcher entry point for the authorized Jobs page. */
    public function jobs(Request $request): Response
    {
        $this->app->auth()->refreshUser();
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $statuses = ['queued'=>'Queued', 'running'=>'Running', 'completed'=>'Completed', 'failed'=>'Failed'];
        $status = $request->input('job_status', '');
        /** @var mixed $reference */
        $reference = $request->input('job', '');
        $id = null;
        $notice = '';
        if (!is_string($status) || ($status !== '' && !isset($statuses[$status]))) {
            $status = '';
            $notice = 'Choose a job status from the list.';
        }
        if ($reference !== '') {
            if (is_string($reference) && strlen($reference) <= 24
                && preg_match('/\A#?([1-9][0-9]{0,18})\z/D', trim($reference), $match) === 1) {
                $parsed = filter_var($match[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
                $id = $parsed === false ? null : $parsed;
            }
            if ($id === null) { $notice = 'Enter a positive job number, for example #125.'; }
        }

        $jobs = [];
        if ($notice === '') {
            // The queue list reads bounded operational metadata, not payloads or raw errors.
            $where = [];
            if ($status !== '') { $where[] = 'status = :status'; }
            if ($id !== null) { $where[] = 'id = :id'; }
            $statement = $this->app->db()->pdo()->prepare(
                'SELECT id,type,status,attempts,max_attempts,reserved_by,updated_at FROM jobs'
                . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
                . ' ORDER BY id DESC LIMIT 50'
            );
            if ($status !== '') { $statement->bindValue('status', $status, PDO::PARAM_STR); }
            if ($id !== null) { $statement->bindValue('id', $id, PDO::PARAM_INT); }
            $statement->execute();
            $jobs = $statement->fetchAll(PDO::FETCH_ASSOC);
        }

        $scheduledSweeps = null;
        if ($notice === '' && $status === '' && $id === null) {
            try {
                $scheduledSweeps = (new \App\Services\ScheduledSweepStatus())->recent($this->app->db()->pdo());
            } catch (\PDOException) {
                // Keep ordinary job search working when this optional read is unavailable.
            }
        }

        return $this->app->render('admin/jobs', [
            'jobs' => $jobs, 'scheduledSweeps' => $scheduledSweeps,
            'jobStatuses' => $statuses, 'jobStatus' => $status, 'jobReference' => $id, 'jobNotice' => $notice,
        ], $notice === '' ? 200 : 422)->withHeaders(['Cache-Control'=>'private, no-store']);
    }

    /**
     * Dispatcher entry point for GET /admin/jobs/{id}.
     * @psalm-api
     */
    public function jobDetail(Request $request): Response
    {
        $private = ['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer'];
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard->withHeaders($private);
        }

        $job = $this->app->services()->jobDetail((int) $request->route('id'));

        if (!$job) {
            FlashMessages::add('danger', 'Job not found.');

            return $this->app->redirect('/admin/jobs')->withHeaders($private);
        }

        if (PlatformSuperAdmin::isDirectSession() && ($job['status'] ?? null) === 'running'
            && in_array($job['type'] ?? null, \App\Services\InterruptedLifecycleReview::TYPES, true)) {
            try {
                $job['lifecycle_review'] = \App\Services\InterruptedLifecycleReview::read($this->app, (int) $job['id']);
            } catch (\Throwable) {
                $job['lifecycle_review'] = false;
            }
        }
        $withdrawal = null;
        if (($job['type'] ?? null) === 'backup.restore' && ($job['status'] ?? null) === 'queued'
            && PlatformSuperAdmin::isDirectSession()) {
            try {
                $withdrawal = QueuedRestoreWithdrawal::preview($this->app->db()->pdo(), (int) $job['id']);
            } catch (\Throwable) {
                // Unknown is not eligible for a write. The job remains available for investigation.
            }
        }

        return $this->app->render('admin/job-detail', [
            'job' => $job,
            'restoreWithdrawal' => $withdrawal,
            'registrarIntent' => (new RegistrarOperationLedger($this->app->db()->pdo()))->summaryForJob((int) $job['id']),
        ])->withHeaders($private);
    }

    /**
     * Dispatcher entry point for POST /admin/jobs/{id}/withdraw-backup-restore.
     * @psalm-api
     */
    public function withdrawBackupRestore(Request $request): Response
    {
        $private = ['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer'];
        $this->app->auth()->refreshUser();
        $user = $this->app->auth()->user();
        if ($user === null) {
            \App\Support\FlashMessages::add('warning', 'Sign in as an admin to continue.');
            return $this->app->redirect('/login')->withHeaders($private);
        }
        if (!$this->app->auth()->hasRole('admin')) {
            \App\Support\FlashMessages::add('danger', 'You do not have access to that area.');
            return $this->app->redirect('/dashboard')->withHeaders($private);
        }
        if (!PlatformSuperAdmin::isDirectSession()) { return new Response('Staff session required.', 403, $private); }
        $jobId = filter_var($request->route('id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $actor = filter_var($user['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($jobId === false || $actor === false) { return $this->app->redirect('/admin/jobs', 303)->withHeaders($private); }
        $destination = '/admin/jobs/' . $jobId;
        $csrf = $request->bodyInput('_csrf');
        $receipt = $request->bodyInput('receipt');
        if (!is_string($csrf) || !\App\Support\CsrfToken::verify($csrf) || $request->bodyInput('confirm') !== 'withdraw'
            || !is_string($receipt) || preg_match('/\A[0-9a-f]{64}\z/D', $receipt) !== 1) {
            \App\Support\FlashMessages::add('danger', 'Review the current job and explicitly confirm the withdrawal.');
            return $this->app->redirect($destination, 303)->withHeaders($private);
        }
        try {
            QueuedRestoreWithdrawal::withdraw($this->app->db()->pdo(), $jobId, $actor, $receipt);
            \App\Support\FlashMessages::add('success', QueuedRestoreWithdrawal::MESSAGE);
        } catch (\DomainException) {
            \App\Support\FlashMessages::add('danger', 'This restore is no longer eligible. Reload the job and review its status.');
        } catch (\Throwable) {
            \App\Support\FlashMessages::add('danger', 'The withdrawal could not be confirmed. Reload the job before trying again.');
        }
        return $this->app->redirect($destination, 303)->withHeaders($private);
    }

    public function reviewRegistrarOperation(Request $request): Response
    {
        $this->app->auth()->refreshUser();
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $jobId = $this->registrarReviewId($request->route('id'));
        if ($jobId === null) {
            FlashMessages::add('danger', 'Job not found.');
            return $this->app->redirect('/admin/jobs', 303);
        }
        $destination = '/admin/jobs/' . $jobId;
        $csrf = $request->bodyInput('_csrf');
        if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
            FlashMessages::add('danger', 'Your session expired. Reload the job before recording a review.');
            return $this->app->redirect($destination, 303);
        }

        $operation = $this->registrarReviewId($request->bodyInput('operation_id'));
        $revision = $this->registrarReviewId($request->bodyInput('revision'));
        $actor = $this->registrarReviewId($guard['id'] ?? null);
        $action = $request->bodyInput('action');
        $evidence = $request->bodyInput('evidence_sha256');
        if ($operation === null || $revision === null || $actor === null
            || !is_string($action) || !in_array($action, ['quarantine', 'cancel-unexecuted'], true)
            || !is_string($evidence) || strlen($evidence) !== 64 || preg_match('/\A[0-9a-f]{64}\z/D', $evidence) !== 1) {
            FlashMessages::add('danger', 'Choose a review action and enter the 64-character lowercase SHA-256 evidence reference.');
            return $this->app->redirect($destination, 303);
        }

        try {
            (new RegistrarOperationLedger($this->app->db()->pdo()))->review(
                $operation, $revision, $actor, $action, $evidence, expectedJobId: $jobId
            );
            FlashMessages::add('success', 'Local registrar review recorded.');
        } catch (RuntimeException|\JsonException) {
            FlashMessages::add('danger', 'The registrar review could not be confirmed. Reload the job and check its current state.');
        }
        return $this->app->redirect($destination, 303);
    }

    private function registrarReviewId(mixed $value): ?int
    {
        if ((!is_string($value) && !is_int($value)) || strlen((string) $value) > strlen((string) PHP_INT_MAX)
            || preg_match('/\A[1-9][0-9]*\z/D', (string) $value) !== 1) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    /** @psalm-api Dispatcher entry point for GET /admin/audit. */
    public function audit(Request $request): Response
    {
        $private = ['Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer'];
        try {
            $history = $this->app->audit()->history($request->only(['q', 'entity', 'entity_id', 'actor', 'recorded_from', 'recorded_through', 'before', 'after']));
        } catch (RuntimeException) {
            return $this->app->render('admin/audit', ['auditUnavailable' => true, 'entries' => []], 503)->withHeaders($private);
        }
        if ($history === null) {
            return new Response('Super admin access required.', 403, $private);
        }

        return $this->app->render('admin/audit', $history, $history['auditErrors'] === [] ? 200 : 422)->withHeaders($private);
    }

    /**
     * @return array<mixed>|Response
     */
    private function requireAdmin(): array|Response
    {
        $user = $this->app->auth()->user();

        if (!$user) {
            FlashMessages::add('warning', 'Sign in as an admin to continue.');

            return $this->app->redirect('/login');
        }

        if (!$this->app->auth()->hasRole('admin')) {
            FlashMessages::add('danger', 'You do not have access to that area.');

            return $this->app->redirect('/dashboard');
        }

        return $user;
    }

    /** @psalm-api Dispatcher entry point for GET /admin/registrar-holds. */
    public function registrarHoldQueue(Request $request): Response
    {
        $private = ['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer'];
        $auth = $this->app->auth();
        if ($auth->refreshUser() === null) {
            return $this->app->redirect('/login')->withHeaders($private);
        }
        if (!$auth->hasRole('admin')) {
            return $this->app->redirect('/dashboard')->withHeaders($private);
        }
        $before = \App\Services\CustomerSupportGrants::id($request->input('before'));
        /** @var mixed $rawHold */
        $rawHold = $request->input('hold');
        $lookupActive = $rawHold !== null && (!is_string($rawHold) || trim($rawHold) !== '');
        $searchValue = is_string($rawHold) && mb_check_encoding($rawHold, 'UTF-8') ? mb_substr(trim($rawHold), 0, 24, 'UTF-8') : '';
        $holdId = is_string($rawHold) ? \App\Services\CustomerSupportGrants::id(preg_replace('/\A#/', '', trim($rawHold))) : null;
        $status = 200;
        $notice = '';
        $holds = ['rows'=>[], 'nextBefore'=>null];
        if ($lookupActive && $holdId === null) {
            $status = 422;
            $notice = 'Enter one valid hold number, such as #123, to find its unresolved record.';
        } elseif ($request->input('before') !== null && $before === null) {
            $status = 422;
            $notice = 'That page link is invalid. Open the newest registrar holds.';
        } else {
            if ($holdId !== null) { $before = null; }
            try {
                $holds = (new RegistrarOperationLedger($this->app->db()->pdo()))->unresolvedPage($before, $holdId);
            } catch (\RuntimeException) {
                $status = 503;
                $notice = 'Saved registrar holds are unavailable. Try again later before relying on this list.';
            }
        }
        return $this->app->render('admin/registrar-holds', ['registrarHolds'=>$holds,
            'registrarHoldBefore'=>$before, 'registrarHoldNotice'=>$notice, 'registrarHoldSearch'=>$searchValue,
            'registrarHoldLookupActive'=>$lookupActive, 'registrarHoldReference'=>$holdId], $status)
            ->withHeaders($private);
    }

    private function countQuery(string $sql): int
    {
        return (int) $this->app->db()->query($sql)->fetchColumn();
    }
}
