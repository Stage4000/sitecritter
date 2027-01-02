<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\AnnualDomainOffers;
use App\Services\BuilderEnrollmentService;
use App\Services\BuilderLaunchSelection;
use App\Services\CustomerDomainDirectory;
use App\Services\CustomerSupportGrants;
use App\Services\DashboardRecentPages;
use App\Services\DashboardServiceSearch;
use App\Services\DashboardServices;
use App\Services\DashboardWebsiteFilter;
use App\Services\SiteHealthChecklist;
use App\Services\DashboardWorkQueues;
use App\Services\InvalidInboxQuantity;
use App\Services\InvoicePaymentEvidence;
use App\Services\RawHostingCoverageSummary;
use App\Services\StripeCheckoutReview;
use App\Services\WebsiteDirectory;
use App\View\DefaultLayout;
use App\View\WebsitePlanGuide;
use PDO;
use RuntimeException;

class CustomerController
{
    public function __construct(private readonly Application $app)
    {
    }

    /** @psalm-api Website directory and scoped switcher. */
    public function websites(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }
        if ($this->app->auth()->inCustomerSupport()) {
            return $this->app->redirect('/dashboard');
        }
        $actor = SiteConnectionController::canOfferWorkspace($user) ? (int) $user['id'] : null;
        if ($request->route('id') === null && $request->input('view') === 'domains') {
            if ($actor === null) {
                return new Response('Domain list unavailable.', 403, ['Cache-Control' => 'private, no-store']);
            }
            return $this->domainDirectory((int) $user['customer_id'], $request);
        }
        $directory = WebsiteDirectory::find($this->app->db()->pdo(), (int) $user['customer_id'], $request, $actor);
        if ($directory === null) {
            return new Response('Website unavailable.', 404, ['Cache-Control' => 'private, no-store']);
        }
        $data = ['directory' => $directory, 'showDomainDates' => $actor !== null];
        if (!isset($directory['page_library']) && !isset($directory['source'])) {
            $data['websiteGuide'] = WebsitePlanGuide::forCustomer($this->app->catalog(), (int) $user['customer_id']);
        }
        $body = $this->app->view()->renderStandalone('customer/websites', $data);

        return new Response(DefaultLayout::renderContent($this->app, $body), 200, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store',
        ]);
    }

    private function domainDirectory(int $customerId, Request $request): Response
    {
        try {
            $dates = CustomerDomainDirectory::listing(
                $this->app->db()->pdo(), $customerId, new \DateTimeImmutable(),
                $request->input('q'), $request->input('show'), $request->input('page')
            );
        } catch (RuntimeException) {
            $dates = null;
        }
        $body = $this->app->view()->renderStandalone('customer/domain-dates', ['dates' => $dates]);

        return new Response(DefaultLayout::renderContent($this->app, $body), $dates === null ? 503 : 200, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Customer dashboard route, dispatched through the router.
     * @psalm-api
     */
    public function dashboard(Request $request): Response
    {
        if ($request->input('download_invoices') === '1') {
            return $this->downloadInvoiceRegister($request);
        }
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $pdo = $this->app->db()->pdo();
        $inCustomerSupport = $this->app->auth()->inCustomerSupport();
        $checkoutReturn = $request->only(['checkout_invoice', 'payment']);
        if ($inCustomerSupport) {
            $statement = $pdo->prepare(
                'SELECT s.id, s.name, s.status, s.service_type, p.name AS product_name, pl.name AS plan_name,
                        pl.builder_enabled, w.id AS website_id, w.builder_enrolled,
                        CASE WHEN ' . SiteHealthChecklist::RECORDED_HOLD_SQL . ' THEN 1 ELSE 0 END AS recorded_website_hold
                 FROM services s JOIN plans pl ON pl.id = s.plan_id JOIN products p ON p.id = pl.product_id
                 LEFT JOIN websites w ON w.service_id = s.id
                 WHERE s.customer_id = :customer_id ORDER BY s.id DESC'
            );
            $statement->execute(['customer_id' => $user['customer_id']]);
            $supportOrdering = ($user['support_mode'] ?? null) === 'admin_switch';
            $services = $statement->fetchAll(PDO::FETCH_ASSOC);
            foreach ($services as &$service) {
                $service['website'] = $service['website_id'] !== null
                    ? ['builder_enrolled' => $service['builder_enrolled']] : null;
            }
            unset($service);

            $invoices = $supportOrdering ? $this->customerInvoices((int) $user['customer_id'], false) : [];

            return $this->app->render('customer/dashboard', [
                'inCustomerSupport' => true,
                'invoiceFilterInput' => $request->input('invoice_status'),
                'support_ordering_enabled' => $supportOrdering,
                'serviceSearch' => $supportOrdering ? DashboardServiceSearch::query($request->input('service_search')) : '',
                'websiteStatus' => $supportOrdering ? DashboardWebsiteFilter::query($request->input('website_status')) : '',
                'checkoutReturn' => $checkoutReturn,
                'services' => $services,
                'invoices' => $invoices,
                'checkoutReview' => StripeCheckoutReview::display($pdo, (int)$user['customer_id'], $invoices),
                'subscriptions' => [], 'notifications' => [],
                'mailbox_metrics' => ['total_mailboxes' => 0, 'active_mailboxes' => 0],
                'stripe_checkout_enabled' => $supportOrdering && $this->app->billing()->stripeCheckoutEnabled(),
                'dashboard_onboarding' => [],
            ]);
        }

        $services = (new DashboardServices($pdo, (int) $user['customer_id']))
            ->cards($this->app->onboarding(), SiteConnectionController::canOfferWorkspace($user));

        $mailboxStatement = $pdo->prepare(
            'SELECT COUNT(*) AS total_mailboxes,
                    SUM(CASE WHEN m.status = \'active\' THEN 1 ELSE 0 END) AS active_mailboxes
             FROM mailboxes m
             INNER JOIN services s ON s.id = m.service_id
             WHERE s.customer_id = :customer_id'
        );
        $mailboxStatement->execute(['customer_id' => $user['customer_id']]);
        $mailboxMetrics = $mailboxStatement->fetch(PDO::FETCH_ASSOC) ?: ['total_mailboxes' => 0, 'active_mailboxes' => 0];

        $invoices = $this->customerInvoices((int) $user['customer_id']);
        $serviceSearch = DashboardServiceSearch::query($request->input('service_search'));
        $websiteStatus = DashboardWebsiteFilter::query($request->input('website_status'));
        $direct = \App\Services\PlatformSuperAdmin::isDirectSession();
        $websiteGuide = $direct && !in_array('website_hosting', array_column($services, 'service_type'), true)
            ? WebsitePlanGuide::forCustomer($this->app->catalog(), (int) $user['customer_id'])
            : null;
        $canBrowseBusinessEmail = false;
        if ($direct && $serviceSearch === '' && !in_array('email_service', array_column($services, 'service_type'), true)) {
            try {
                $canBrowseBusinessEmail = $this->app->catalog()->canBrowseBusinessEmail((int) $user['customer_id']);
            } catch (\PDOException) {
                // An optional email offer must not hide the customer's existing services and invoices.
            }
        }

        return $this->app->render('customer/dashboard', [
            'websiteGuide' => $websiteGuide,
            'can_browse_business_email' => $canBrowseBusinessEmail,
            'domainOrdersAvailable' => $direct && ($user['roles'] ?? []) === ['customer'] && AnnualDomainOffers::enabled($this->app),
            'inCustomerSupport' => false,
            'invoiceFilterInput' => $request->input('invoice_status'),
            'invoiceSearchInput' => $request->input('invoice_search'),
            'invoiceHistoryPageInput' => $request->input('invoice_history_page'),
            'invoiceServiceInput' => $request->input('invoice_service'),
            'invoiceDueFromInput' => $request->input('invoice_due_from'),
            'invoiceDueThroughInput' => $request->input('invoice_due_through'),
            'checkoutReturn' => $checkoutReturn,
            'serviceSearch' => $serviceSearch,
            'websiteStatus' => $websiteStatus,
            'workQueues' => DashboardWorkQueues::forCustomer($pdo, $user, $services, $serviceSearch, $websiteStatus),
            'recentDesigns' => DashboardRecentPages::forCustomer(
                $pdo, (int) $user['customer_id'], $services, $serviceSearch, $websiteStatus,
                SiteConnectionController::canOfferWorkspace($user)
            ),
            'services' => $services,
            'invoices' => $invoices,
            'checkoutReview' => StripeCheckoutReview::display($pdo, (int)$user['customer_id'], $invoices),
            'subscriptions' => $this->app->billing()->listSubscriptionsForCustomer((int) $user['customer_id']),
            'mailbox_metrics' => $mailboxMetrics,
            'webmailShortcuts' => \App\Services\WebmailAccess::dashboard($this->app, $services, $serviceSearch),
            'notifications' => $this->app->notifications()->recentForCustomer((int) $user['customer_id'], 8),
            'stripe_checkout_enabled' => $this->app->billing()->stripeCheckoutEnabled(),
            'dashboard_onboarding' => $this->withHomepageChoices($this->app->onboarding()->dashboardSummary($services)),
        ])->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    /**
     * Only load starter choices for the one suggested site. Never change access, enrollment or launch status.
     * @param array<mixed> $step
     * @return array<mixed>
     */
    private function withHomepageChoices(array $step): array
    {
        if (!isset($step['homepage_service_id']) || $this->app->auth()->inCustomerSupport()
            || !\App\Services\PlatformSuperAdmin::isDirectSession()) {
            return $step;
        }
        try {
            $step['homepages'] = $this->app->templates()->homepageChoices();
        } catch (\PDOException) {
            // A catalog outage must leave the original domain action available.
            return $step;
        }
        return $step;
    }

    public function catalog(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $customerId = (int) $user['customer_id'];
        $websitesOnly = $request->input('category') === 'websites';
        $navigation = [
            'website_plans_only' => $websitesOnly,
            'website_plans_from_dashboard' => $websitesOnly && $request->input('from') === 'dashboard',
        ];
        try {
            $plans = $this->app->catalog()->listPlans($customerId);
            if ($websitesOnly) {
                $plans = array_values(array_filter($plans, static fn (array $plan): bool => $plan['service_type'] === 'website_hosting'));
            }
            $freePlans = array_filter($plans, static fn (mixed $plan): bool =>
                is_array($plan) && \App\Services\FreeWebsiteSignup::eligible($plan)
            );
            $enrollments = $freePlans === [] ? [] : (new \App\Services\FreeWebsiteSignup($this->app))->enrollmentStates($customerId);
            $emailParents = $this->app->services()->listActiveHostingParentsForCustomer(
                $customerId,
                !$websitesOnly && in_array('email_service', array_column($plans, 'service_type'), true)
                    && !$this->app->auth()->inCustomerSupport() && \App\Services\PlatformSuperAdmin::isDirectSession()
            );
        } catch (\PDOException) {
            // Never present a partial price list, a lost selection or an order form after a failed read.
            $body = $this->app->view()->render('customer/catalog', $navigation + [
                'plans' => [], 'catalog_read_failed' => true, 'responseStatus' => 503,
            ]);
            return new Response($body, 503, [
                'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store',
            ]);
        }

        $domainOffers = [];
        if (!$websitesOnly && SiteConnectionController::canOfferWorkspace($user) && ($user['roles'] ?? []) === ['customer']) {
            try {
                $domainOffers = (new AnnualDomainOffers($this->app))->listing();
            } catch (\PDOException) {
                // Unavailable domain terms must not hide independent hosting and email plans.
            }
        }

        return $this->app->render('customer/catalog', $navigation + [
            'domainOffers' => $domainOffers,
            'plans' => $plans,
            'free_website_enrollments' => $enrollments,
            'email_parent_services' => $emailParents,
            'email_website_hint' => $request->input('website'),
            'edit_inbox_plan' => CustomerSupportGrants::id($request->input('edit_inboxes')),
            'signup_plan_id' => \App\Services\CatalogService::signupPlanId($request->input('plan')),
            'signup_trial_links' => $this->trialLinks($customerId),
        ]);
    }

    /** @return array{plans:list<int>,recorded:?int} */
    private function trialLinks(int $customerId): array
    {
        $none=['plans'=>[],'recorded'=>null];
        if ($this->app->config('billing.signup_trials_enabled',false) !== true
            || !\App\Services\PlatformSuperAdmin::isDirectSession() || $this->app->auth()->inCustomerSupport()) { return $none; }
        try {
            $pdo=$this->app->db()->pdo();
            $record=$pdo->prepare('SELECT plan_id FROM signup_trial_enrollments WHERE customer_id=?');$record->execute([$customerId]);
            $recorded=\App\Services\PlatformSuperAdmin::id($record->fetchColumn());
            if ($recorded !== null) { return ['plans'=>[],'recorded'=>$recorded]; }
            $query=$pdo->prepare("SELECT pl.id, pl.raw_hosting_pilot, pl.builder_enabled, p.service_type
                FROM signup_trial_offers t JOIN customers c ON c.id=?
                JOIN plans pl ON pl.id=t.plan_id JOIN products p ON p.id=pl.product_id
                WHERE t.enabled=1 AND c.status='active' AND pl.is_active=1 AND p.is_active=1
                    AND p.service_type='website_hosting' AND pl.currency='USD' AND pl.price_monthly BETWEEN 0.01 AND 999999.99
                    AND pl.free_website_signup=0 AND pl.billing_model IS NULL AND pl.billing_unit_amount IS NULL
                    AND NOT EXISTS(SELECT 1 FROM services s WHERE s.customer_id=c.id)");
            $query->execute([$customerId]);
            $plans=[];
            $policy = new \App\Services\RawHostingPurchasePolicy($this->app);
            foreach ($query->fetchAll(\PDO::FETCH_ASSOC) as $plan) {
                $id = \App\Services\PlatformSuperAdmin::id($plan['id']);
                if ($id !== null && $policy->allowsTrialOffer($plan)) { $plans[]=$id; }
            }
            return ['plans'=>$plans,'recorded'=>null];
        } catch (\PDOException) { return $none; }
    }

    public function createOrder(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/catalog');
        }

        $actor = $this->purchaseActor($user);
        if ($actor === null) {
            return new Response('Customer ordering is no longer authorized.', 403);
        }

        try {
            $billing = $this->app->billing();
            $customerId = (int) $user['customer_id'];
            $planId = (int) $request->input('plan_id');
            $parentInput = $request->input('parent_service_id');
            $parent = $parentInput !== null ? (int) $parentInput : null;
            $inboxQuantity = $request->bodyInput('inbox_quantity');
            $requestKey = $request->bodyInput('purchase_request_key');
            if ($requestKey !== null && !is_string($requestKey)) {
                throw new RuntimeException('This order form is not valid. Reload the plans page.');
            }
            $invoiceId = $requestKey !== null
                ? $billing->createOrderOnce($customerId, $planId, $actor, $parent, $inboxQuantity, $requestKey)
                : ($inboxQuantity === null
                    ? $billing->createOrderFromPlan($customerId, $planId, $actor, $parent)
                    : $billing->createOrderWithInboxQuantity($customerId, $planId, $actor, $parent, $inboxQuantity));
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());
            if ($exception instanceof InvalidInboxQuantity && !$this->app->auth()->inCustomerSupport()) {
                // Navigation hints only. The catalog rechecks the current plan and owned websites.
                $plan = CustomerSupportGrants::id($request->bodyInput('plan_id'));
                $website = CustomerSupportGrants::id($request->bodyInput('parent_service_id'));
                if ($plan !== null && $website !== null) {
                    return $this->app->redirect("/catalog?website={$website}&edit_inboxes={$plan}#plan-{$plan}-inboxes", 303);
                }
            }

            return $this->app->redirect('/catalog');
        }

        // A repeated form can return the original invoice after it has moved
        // to an older page of paid history. Show that exact owned invoice, not
        // a checkout-return banner or a request to pay it again.
        \App\Support\FlashMessages::add('success', 'Order saved. Your invoice shows whether payment is needed.');
        $invoiceFocus = $this->app->auth()->inCustomerSupport() ? '' : '?invoice_search=%23' . $invoiceId;

        return $this->app->redirect('/dashboard' . $invoiceFocus . '#invoice-' . $invoiceId, 303);
    }

    public function startFreeWebsite(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            return new Response('Invalid session token.', 403);
        }
        $actor = $this->purchaseActor($user);
        $plan = \App\Services\CatalogService::signupPlanId($request->bodyInput('plan_id'));
        if ($actor === null) {
            return new Response('Customer ordering is no longer authorized.', 403);
        }
        if ($plan === null || (string) (int) $plan !== $plan || $request->bodyInput('parent_service_id') !== null || $request->bodyInput('inbox_quantity') !== null) {
            return new Response('Choose an available free website plan.', 422);
        }
        try {
            $service = (new \App\Services\FreeWebsiteSignup($this->app))->start((int) $user['customer_id'], (int) $plan, $actor);
        } catch (\PDOException) {
            FlashMessages::add('danger', 'Free signup could not be confirmed. Reload the catalog before retrying.');
            return $this->app->redirect('/catalog', 303);
        } catch (RuntimeException $error) {
            FlashMessages::add('danger', $error->getMessage());
            return $this->app->redirect('/catalog', 303);
        }
        FlashMessages::add('success', 'Your free website plan is in your workspace. No payment is due.');
        return $this->app->redirect('/services/' . $service . '#website', 303);
    }

    /**
     * Private invoice summary download, dispatched through the router.
     * @psalm-api
     */
    public function downloadInvoiceSummary(Request $request): Response
    {
        $this->app->auth()->refreshUser();
        $user = $this->requireCustomer();
        $headers = ['Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer'];
        if ($user instanceof Response) {
            return $user->withHeaders($headers);
        }
        if ($this->app->auth()->inCustomerSupport()) {
            return new Response('Invoice downloads require a direct customer session.', 403, $headers);
        }

        $id = CustomerSupportGrants::id($request->route('id'));
        if ($id === null) {
            return new Response('Invoice summary not found.', 404, $headers);
        }
        $statement = $this->app->db()->pdo()->prepare(
            "SELECT i.id, i.status, i.total_amount, i.currency, i.due_at, i.paid_at, c.subscription_id, c.period_kind,
                    c.starts_at_utc, c.ends_at_utc, c.amount_cents AS coverage_cents, c.currency AS coverage_currency,
                    CASE WHEN c.invoice_id IS NOT NULL THEN " . RawHostingCoverageSummary::RECORDED_PAYMENT_MATCH_SQL . "
                        ELSE 0 END AS coverage_paid_match
             FROM invoices i
             INNER JOIN orders o ON o.id = i.order_id AND o.customer_id = i.customer_id
             LEFT JOIN raw_hosting_invoice_coverage c ON c.invoice_id = i.id AND i.status = 'paid'
                 AND ((o.order_type = 'initial' AND c.period_kind = 'first')
                    OR (o.order_type = 'renewal' AND c.period_kind IN ('bridge', 'monthly')))
                 AND EXISTS (
                     SELECT 1 FROM subscriptions sub
                     INNER JOIN services s ON s.id = sub.service_id AND s.customer_id = sub.customer_id
                     WHERE sub.id = c.subscription_id AND sub.customer_id = i.customer_id AND s.service_type = 'website_hosting'
                     AND s.id = (SELECT MIN(oi.service_id) FROM order_items oi WHERE oi.order_id = o.id HAVING COUNT(*) = 1)
                 )
             WHERE i.id = :invoice_id AND i.customer_id = :customer_id AND i.status IN ('paid', 'waived')"
        );
        $statement->execute(['invoice_id' => $id, 'customer_id' => (int) $user['customer_id']]);
        $invoice = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$invoice) {
            return new Response('Invoice summary not found.', 404, $headers);
        }

        $paid = $invoice['status'] === 'paid';
        $lines = [
            'SiteCritter invoice summary',
            'Invoice #' . $id,
            'Status: ' . ($paid ? 'Paid' : 'Payment waived'),
            'Invoice total: ' . $invoice['total_amount'] . ' ' . $invoice['currency'],
            'Due: ' . $invoice['due_at'],
        ];
        if ($paid && !empty($invoice['paid_at'])) {
            $lines[] = 'Paid: ' . $invoice['paid_at'];
            $lines = [...$lines, ...RawHostingCoverageSummary::lines($invoice, $this->app->db()->pdo()),
                ...$this->savedInvoiceChargeLines($id, (int) $user['customer_id'], $invoice)];
        } elseif (!$paid) {
            $lines[] = 'No payment was collected for this invoice.';
        }

        return new Response(implode("\n", $lines) . "\n", 200, $headers + [
            'Content-Type' => 'text/plain; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="sitecritter-invoice-' . $id . '.txt"',
        ]);
    }

    /** @param array<mixed> $invoice
     * @return list<string>
     */
    private function savedInvoiceChargeLines(int $id, int $customer, array $invoice): array
    {
        $currency = (string) $invoice['currency'];
        $total = $this->savedInvoiceCents($invoice['total_amount']);
        if ($total === null || preg_match('/\A[A-Z]{3}\z/D', $currency) !== 1) {
            return [];
        }
        $items = $this->app->db()->pdo()->prepare(
            "SELECT ii.description, ii.amount
             FROM invoice_items ii
             INNER JOIN invoices i ON i.id=ii.invoice_id AND i.customer_id=:customer AND i.status='paid'
             INNER JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
             WHERE ii.invoice_id=:invoice ORDER BY ii.id LIMIT 26"
        );
        $items->execute(['customer' => $customer, 'invoice' => $id]);
        $rows = $items->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === [] || count($rows) > 25) {
            return [];
        }
        $sum = 0;
        $lines = ['Recorded invoice lines:'];
        foreach ($rows as $item) {
            $recordedAmount = $item['amount'] ?? null;
            if (!is_string($recordedAmount)) { return []; }
            $amount = $this->savedInvoiceCents($recordedAmount);
            // Do not allow a saved label to introduce a new receipt line or direction control.
            $label = trim(preg_replace('/[\p{C}\p{Z}]+/u', ' ', (string) $item['description']) ?? '');
            if ($amount === null || $label === '' || mb_strlen($label, 'UTF-8') > 255) {
                return [];
            }
            $sum += $amount;
            $lines[] = '- ' . $label . ': ' . $recordedAmount . ' ' . $currency;
        }
        return $sum === $total ? $lines : [];
    }

    private function savedInvoiceCents(mixed $amount): ?int
    {
        if (!is_string($amount) || preg_match('/\A(-?)([0-9]{1,8})\.([0-9]{2})\z/D', $amount, $parts) !== 1) {
            return null;
        }
        return ($parts[1] === '-' ? -1 : 1) * ((int) $parts[2] * 100 + (int) $parts[3]);
    }

    public function startStripeCheckout(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!CsrfToken::verify((string) $request->input('_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/dashboard');
        }

        $actor = $this->purchaseActor($user);
        if ($actor === null) {
            return new Response('Customer ordering is no longer authorized.', 403);
        }

        try {
            $url = $this->app->billing()->startStripeCheckoutForCustomer(
                (int) $user['customer_id'],
                (int) $request->input('invoice_id'),
                $actor
            );

            return $this->app->redirect($url, 303);
        } catch (\App\Services\StripeCheckoutPending $pending) {
            $invoice = $pending->invoiceId();
            return $this->app->redirect('/dashboard?checkout_invoice=' . $invoice . '&payment=pending#invoice-' . $invoice, 303);
        } catch (\PDOException) {
            \App\Support\FlashMessages::add('danger', 'SiteCritter could not confirm this checkout. Check your invoice before trying again.');

            return $this->app->redirect('/dashboard', 303);
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/dashboard');
        }
    }

    private function downloadInvoiceRegister(Request $request): Response
    {
        $this->app->auth()->refreshUser();
        $user = $this->requireCustomer();
        $headers = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer',
            'X-Content-Type-Options'=>'nosniff', 'X-Robots-Tag'=>'noindex, nofollow'];
        if ($user instanceof Response) {
            return $user->withHeaders($headers);
        }
        if ($this->app->auth()->inCustomerSupport() || !\App\Services\PlatformSuperAdmin::isDirectSession()) {
            return new Response('Invoice downloads require a direct customer session.', 403, $headers);
        }
        $filter = \App\Services\DashboardInvoiceFilter::apply($this->customerInvoices((int) $user['customer_id']),
            $request->input('invoice_status'), $request->input('invoice_search'), $request->input('invoice_due_from'),
            $request->input('invoice_due_through'), $request->input('invoice_service'));
        if ($filter['notice'] !== '' || count($filter['rows']) > 5000) {
            return new Response('Return to Invoices and use a valid, narrower filter before downloading.', 422, $headers);
        }
        try {
            $csv = \App\Services\DashboardInvoiceFilter::downloadCsv($filter['rows']);
        } catch (RuntimeException) {
            return new Response('The invoice export is currently unavailable.', 503, $headers);
        }
        return new Response($csv, 200, $headers + ['Content-Type'=>'text/csv; charset=utf-8',
            'Content-Disposition'=>'attachment; filename="sitecritter-invoices.csv"']);
    }

    /** @return list<array<mixed>> */
    private function customerInvoices(int $customer, bool $includeBilledService = true): array
    {
        $serviceColumns = $includeBilledService ? ', s.id AS billed_service_id, s.name AS billed_service_name, s.status AS billed_service_status' : '';
        $serviceJoin = $includeBilledService ? \App\Services\ServiceQueryService::billedInvoiceServiceJoin() : '';
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT i.*, o.order_type,
                    ' . InvoicePaymentEvidence::SAVED_PAYMENT_SQL . ' AS saved_payment' . $serviceColumns . '
             FROM invoices i
             INNER JOIN orders o ON o.id = i.order_id AND o.customer_id = i.customer_id' . $serviceJoin . '
             WHERE i.customer_id = :customer_id
             ORDER BY i.id DESC'
        );
        $statement->execute(['customer_id' => $customer]);
        return array_values($statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array<mixed> $effectiveUser */
    private function purchaseActor(array $effectiveUser): ?int
    {
        $auth = $this->app->auth();
        if (!$auth->inCustomerSupport()) {
            return CustomerSupportGrants::id($effectiveUser['id'] ?? null);
        }
        $session = CustomerSupportGrants::session();
        $real = $auth->refreshRealUser();
        $actor = CustomerSupportGrants::id($real['id'] ?? null);
        if (($effectiveUser['support_mode'] ?? null) !== 'admin_switch' || !$session || !$actor
            || $session['admin_id'] !== $actor
            || $session['customer_id'] !== CustomerSupportGrants::id($effectiveUser['customer_id'] ?? null)
            || !in_array('admin', (array) ($real['roles'] ?? []), true)) {
            return null;
        }
        return $actor;
    }

    /** Entry point registered by the service-detail router.
     * @psalm-api
     */
    public function serviceDetail(Request $request): Response
    {
        if ($request->input('download_dns') === '1') {
            return (new SavedDnsExportController($this->app))->download($request);
        }
        if ($request->input('download_email_inventory') === '1') {
            return (new SavedEmailInventoryController($this->app))->download($request);
        }

        $this->app->auth()->refreshUser();
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->app->auth()->hasRole('customer') || empty($user['customer_id'])) {
            return $this->app->redirect('/login');
        }

        $noteInput = $request->input('download_backup_note');
        if ($noteInput !== null) {
            return $this->savedBackupNote($user, $request, $noteInput);
        }

        $restoreNoteInput = $request->input('download_restore_note');
        if ($restoreNoteInput !== null) {
            return $this->savedBackupNote($user, $request, $restoreNoteInput, true);
        }

        $service = $this->app->services()->forCustomer((int) $user['customer_id'], (int) $request->route('id'));

        if (!$service) {
            FlashMessages::add('danger', 'Service not found.');

            return $this->app->redirect('/dashboard');
        }

        if ($service['service_type'] === 'domain_service' && $service['status'] === 'simulated'
            && SiteConnectionController::canOfferWorkspace($user) && AnnualDomainOffers::enabled($this->app)) {
            return $this->app->redirect('/domains/' . (int) $service['id']);
        }

        $mailFeedback = $this->takeMailFeedback((int) $user['id'], (int) $user['customer_id'], (int) $service['id']);
        if ($mailFeedback !== null && $service['service_type'] !== 'email_service') {
            FlashMessages::add($mailFeedback['type'], $mailFeedback['message']);
            $mailFeedback = null;
        }

        // Search only the already authorized domains on this service. Keep the full
        // service record for the launch checklist, certificate and email sections.
        $domainSearch = $service['service_type'] === 'website_hosting'
            ? \App\Services\DashboardServiceSearch::query($request->input('domain_search')) : '';
        $connectedDomains = array_values(array_filter((array) ($service['domains'] ?? []), 'is_array'));
        $registrarRecordReview = $service['service_type'] === 'website_hosting'
            ? \App\Services\DomainRenewalNotice::needsRecordReview($connectedDomains)
            : [];
        if ($service['service_type'] === 'website_hosting' && $domainSearch !== '') {
            $connectedDomains = array_values(array_filter($connectedDomains, static fn (array $domain): bool =>
                is_string($domain['domain_name'] ?? null) && stripos($domain['domain_name'], $domainSearch) !== false));
        }

        $directCustomer = !$this->app->auth()->inCustomerSupport()
            && SiteConnectionController::canOfferWorkspace($user);
        $service['connection_workspace_available'] = $directCustomer;
        if ($directCustomer && $service['service_type'] === 'website_hosting'
            && (int) ($service['customer_id'] ?? 0) === (int) $user['customer_id']) {
            // This is a display hint only. Reading a service must not load
            // registrar credentials or perform a live availability lookup.
            /** @var mixed $provider */
            $provider = $this->app->config('registrar.provider', 'simulated');
            $provider = is_string($provider) ? strtolower(trim($provider)) : '';
            $service['registrationSimulation'] = $provider === 'simulated' || $provider === '';
            if (AnnualDomainOffers::enabled($this->app) && $user['roles'] === ['customer']) {
                try {
                    $service['testRegistrations'] = (new \App\Services\DomainWebsiteLinks($this->app))
                        ->forWebsite((int) $service['id']);
                } catch (\DomainException | RuntimeException) {
                    $service['testRegistrations'] = null;
                }
            }
            $before = CustomerSupportGrants::id($request->input('requests_before'));
            $service['reviewingOlderRequests'] = $before !== null;
            $service['registrationReview'] = (new \App\Services\RegistrarOperationLedger($this->app->db()->pdo()))
                ->customerRequests((int) $user['customer_id'], (int) $service['id'], $before);
        }
        $builderSelection = $directCustomer
            ? BuilderLaunchSelection::read($this->app, (int) $user['customer_id'], $service)
            : null;
        $savedConnectionObservation = null;
        if ($service['connection_workspace_available'] && \App\Services\SiteConnectionService::mayOfferCheck($service)) {
            try {
                $savedConnectionObservation = (new \App\Services\SiteConnectionService($this->app))
                    ->launchObservation((int) $user['customer_id'], (int) $service['id'], (int) $user['id']);
            } catch (\App\Services\SiteConnectionException | \PDOException) {
                // The optional saved observation is unavailable; do not break the service overview.
            }
        }


        $savedMailboxStorage = null;
        if ($service['service_type'] === 'email_service' && !$this->app->auth()->inCustomerSupport()
            && SiteConnectionController::canOfferWorkspace($user)
            && $this->app->config('mail_storage_pilot_service', 0) === (int)$service['id']) {
            try {
                $savedMailboxStorage = (new \App\Services\SavedMailboxStorage($this->app->db()->pdo()))
                    ->read((int)$user['customer_id'],(int)$service['id'],new \DateTimeImmutable('now'));
            } catch (\PDOException) {
                // No observations are confirmed when storage or the migration is unavailable.
                $savedMailboxStorage = [];
            }
        }

        /** @var mixed $configuredRenewalWindow */
        $configuredRenewalWindow = $this->app->config('ssl.renewal_window_days', 'auto');
        $managedRenewalWindow = \App\Services\CertificateEvidence::configuredIssuer($this->app->config('ssl.provider', 'simulated')) === 'acme-dns01-certbot'
            ? (is_string($configuredRenewalWindow) || is_int($configuredRenewalWindow) ? $configuredRenewalWindow : 'auto')
            : null;

        $showServiceInvoices = !$this->app->auth()->inCustomerSupport();
        $rawPaidCoverage = null;
        $rawPaidPosition = null;
        $rawCurrentCoverage = null;
        $pendingRawInvoice = null;
        if ($showServiceInvoices && \App\Services\PlatformSuperAdmin::isDirectSession()
            && !$this->app->auth()->hasRole('admin')
            && $service['service_type'] === 'website_hosting') {
            // Only a single, unambiguous receipt warrants the extra lookup.
            // These hints never grant access. Recheck owner and ledger in SQL.
            $builderPrepaid = ($service['builder_prepaid_marker_count'] ?? 0) === 1
                && ($service['raw_prepaid_marker_count'] ?? 0) === 0;
            if ($builderPrepaid || \App\Services\ServiceActivity::hasRawPrepayment($service)) {
                $rawPaidCoverage = RawHostingCoverageSummary::latestForWebsite(
                    $this->app->db()->pdo(), (int)$user['customer_id'], (int)$service['id']);
                if ($rawPaidCoverage !== null) {
                    $now = new \DateTimeImmutable('now');
                    $rawPaidPosition = RawHostingCoverageSummary::position($rawPaidCoverage, $now);
                    if ($rawPaidPosition === 'upcoming') {
                        $current = RawHostingCoverageSummary::currentForWebsite(
                            $this->app->db()->pdo(), (int)$user['customer_id'], (int)$service['id'], $now
                        );
                        // Canonical strings may omit zero microseconds. Compare
                        // actual instants, rather than sorting the formatted output.
                        if ($current !== null && $current['invoiceId'] !== $rawPaidCoverage['invoiceId']
                            && new \DateTimeImmutable($current['endsAt']) <= new \DateTimeImmutable($rawPaidCoverage['startsAt'])) {
                            $rawCurrentCoverage = $current;
                        }
                    }
                }
                if ($rawPaidCoverage === null) {
                    $pendingRawInvoice = RawHostingCoverageSummary::pendingInitialInvoiceForWebsite(
                        $this->app->db()->pdo(), (int)$user['customer_id'], (int)$service['id'], $builderPrepaid);
                }
            }
        }

        $serviceActivity = null;
        if (array_key_exists('raw_prepaid_marker_count', $service)) {
            try {
                $serviceActivity = \App\Services\ServiceActivity::storedPage(
                    $this->app->db()->pdo(), (int) $user['customer_id'], (int) $service['id'],
                    $request->input('activity_category'), $request->input('activity_page'));
            } catch (\PDOException) {
                $serviceActivity = \App\Services\ServiceActivity::unavailable();
            }
        }
        $onboarding = $this->app->onboarding()->serviceChecklist($service);
        if (is_array($onboarding['next_step'] ?? null)) {
            $onboarding['next_step'] = $this->withHomepageChoices($onboarding['next_step']);
        }
        $directSetupRecovery = !$this->app->auth()->inCustomerSupport() && \App\Services\PlatformSuperAdmin::isDirectSession();
        $response = $this->app->render('customer/service-detail', [
            'directSetupRecovery' => $directSetupRecovery,
            'publicSupportContact' => $directSetupRecovery
                ? \App\Services\PublicSupportContact::fromConfiguration($this->app->config('public_support_email')) : null,
            'serviceActivity' => $serviceActivity,
            'rawPaidCoverage' => $rawPaidCoverage,
            'rawPaidPosition' => $rawPaidPosition,
            'rawCurrentCoverage' => $rawCurrentCoverage,
            'pendingRawInvoice' => $pendingRawInvoice,
            'mail_action_feedback' => $mailFeedback,
            'showSavedBackupDownloads' => SiteConnectionController::canOfferWorkspace($user),
            'showSavedEmailInventory' => !$this->app->auth()->inCustomerSupport() && SiteConnectionController::canOfferWorkspace($user),
            'showServiceInvoices' => $showServiceInvoices,
            'savedConnectionObservation' => $savedConnectionObservation,
            'builderSelection' => $builderSelection,
            'savedMailboxStorage' => $savedMailboxStorage,
            'managedRenewalWindow' => $managedRenewalWindow,
            'dnsRecordFilter' => \App\Services\SavedDnsRecordFilter::apply((array) ($service['dns_records'] ?? []), $request->input('dns_type'), $request->input('dns_host'), $request->input('dns_zone')),
            'domain_check_feedback' => $this->takeDomainCheckFeedback((int) $user['id'], (int) $user['customer_id'], (int) $service['id']),
            'service' => $service,
            'domainSearch' => $domainSearch,
            'registrarRecordReview' => $registrarRecordReview,
            'connectedDomains' => $connectedDomains,
            'backupPageInput' => $request->input('backup_page'),
            'backupStatusInput' => $request->input('backup_status'),
            'backupReferenceInput' => $request->input('backup_reference'),
            'restoreReferenceInput' => $request->input('restore_reference'),
            'activityCategoryInput' => $request->input('activity_category'),
            'activityPageInput' => $request->input('activity_page'),
            'emailDirectoryFilters' => \App\Services\EmailDirectorySearch::apply($service, $request->input('mailbox_search'), $request->input('forwarder_search'), $request->input('mailbox_state'), $request->input('mailbox_domain'),
                $request->input('mailbox_page'), $mailFeedback['mailbox_id'] ?? null, $request->input('mailbox_reference'),
                $request->input('mailbox_storage'), $savedMailboxStorage),
            'onboarding' => $onboarding,
            'manual_backup_pending' => $this->app->backups()->hasPendingManualBackup((int) $service['id']),
        ]);
        return $rawPaidCoverage === null && $pendingRawInvoice === null && $savedMailboxStorage === null
            && $builderSelection === null ? $response : $response->withHeaders([
            'Cache-Control'=>'private, no-store', 'Referrer-Policy'=>'no-referrer',
        ]);
    }

    /** @param array<mixed> $user */
    private function savedBackupNote(array $user, Request $request, mixed $input, bool $restore = false): Response
    {
        $headers = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer',
            'X-Content-Type-Options'=>'nosniff','X-Robots-Tag'=>'noindex, nofollow'];
        if (!SiteConnectionController::canOfferWorkspace($user)) {
            return new Response('Backup summaries require a direct customer session.', 403, $headers);
        }
        $serviceId = CustomerSupportGrants::id($request->route('id'));
        $reference = CustomerSupportGrants::id($input);
        $kind = $restore ? 'restore' : 'backup';
        if ($reference === null || $serviceId === null) {
            return new Response('Saved ' . $kind . ' record not found.', 404, $headers);
        }
        $service = $this->app->services()->forCustomer((int) $user['customer_id'], $serviceId);
        $body = $service === null ? null : ($restore
            ? \App\Services\BackupRecoveryScope::savedRestoreNote($service, $reference)
            : \App\Services\BackupRecoveryScope::savedRecordNote($service, $reference));
        if ($body === null) {
            return new Response('Saved ' . $kind . ' record not found.', 404, $headers);
        }
        return new Response($body, 200, $headers + ['Content-Type'=>'text/plain; charset=utf-8',
            'Content-Disposition'=>'attachment; filename="sitecritter-' . $kind . '-' . $reference . '.txt"']);
    }

    public function enrollBuilder(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $serviceId = CustomerSupportGrants::id($request->route('id'));
        if ($serviceId === null) {
            return new Response('Service not found.', 404);
        }

        $destination = '/services/' . $serviceId;
        $token = $request->input('_csrf');
        if (!is_string($token) || $token === '' || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect($destination);
        }

        if ($request->input('confirm_builder_enrollment') !== '1') {
            FlashMessages::add('danger', 'Confirm that you want to enroll this empty website in the builder.');

            return $this->app->redirect($destination);
        }

        try {
            (new BuilderEnrollmentService($this->app))->enrollForCustomer(
                (int) $user['customer_id'],
                $serviceId,
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect($destination);
        }

        FlashMessages::add('success', 'Website builder enrollment is complete. You can now open the builder.');

        return $this->app->redirect($destination);
    }

    public function attachDomain(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $serviceId = CustomerSupportGrants::id($request->route('id'));
        if ($serviceId === null) {
            return new Response('Service not found.', 404);
        }

        $token = $request->input('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $serviceId);
        }

        try {
            $this->app->domains()->attachPrimaryDomain(
                (int) $user['customer_id'],
                $serviceId,
                (string) $request->input('domain_name'),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $serviceId);
        }

        FlashMessages::add('success', 'Primary domain attached. DNS guidance is now available on the service page.');

        return $this->app->redirect('/services/' . $serviceId);
    }

    public function searchDomain(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $serviceId = CustomerSupportGrants::id($request->route('id'));
        if ($serviceId === null) {
            return new Response('Service not found.', 404);
        }

        $token = $request->input('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $serviceId);
        }

        try {
            $result = $this->app->domains()->searchAvailability(
                (int) $user['customer_id'],
                $serviceId,
                (string) $request->input('domain_name')
            );

            if (!empty($result['already_attached_to_service'])) {
                FlashMessages::add('warning', 'That domain is already attached to this service.');

                return $this->app->redirect('/services/' . $serviceId);
            }

            if (!empty($result['already_attached'])) {
                FlashMessages::add('danger', 'That domain is already attached in this platform.');

                return $this->app->redirect('/services/' . $serviceId);
            }

            if (!empty($result['available'])) {
                $price = format_money((float) ($result['registration_price'] ?? 0));
                $suffix = !empty($result['premium']) ? ' (premium pricing tier).' : '.';
                FlashMessages::add('success', 'Domain available: ' . (string) $result['domain_name'] . ' with an observed registration price of ' . (string) $price . $suffix . ' Availability and pricing must be rechecked before an authorized purchase.');
            } else {
                FlashMessages::add('warning', 'Domain is currently unavailable at the configured registrar.');
            }
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());
        }

        return $this->app->redirect('/services/' . $serviceId);
    }

    public function registerDomain(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $serviceId = CustomerSupportGrants::id($request->route('id'));
        if ($serviceId === null) {
            return new Response('Service not found.', 404);
        }

        $token = $request->input('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $serviceId);
        }

        try {
            $this->app->domains()->queueRegistration(
                (int) $user['customer_id'],
                $serviceId,
                (string) $request->input('domain_name'),
                (int) $request->input('registration_years', 1),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $serviceId);
        }

        FlashMessages::add('info', 'Registration request queued. This does not confirm a purchase or reserve the name. Check Domains before trying again.');

        return $this->app->redirect('/services/' . $serviceId);
    }

    public function renewDomain(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $serviceId = CustomerSupportGrants::id($request->route('id'));
        if ($serviceId === null) {
            return new Response('Service not found.', 404);
        }
        $domainId = CustomerSupportGrants::id($request->route('domainId'));
        if ($domainId === null) {
            return new Response('Domain not found.', 404);
        }

        $token = $request->input('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $serviceId);
        }

        try {
            $this->app->domains()->queueRenewal(
                (int) $user['customer_id'],
                $serviceId,
                $domainId,
                (int) $request->input('years', 1),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $serviceId);
        }

        FlashMessages::add('info', 'Renewal request queued. This does not confirm a new expiry date. Check Domains before trying again.');

        return $this->app->redirect('/services/' . $serviceId);
    }

    public function syncDomain(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $serviceId = CustomerSupportGrants::id($request->route('id'));
        if ($serviceId === null) {
            return new Response('Service not found.', 404);
        }
        $domainId = CustomerSupportGrants::id($request->route('domainId'));
        if ($domainId === null) {
            return new Response('Domain not found.', 404);
        }

        $token = $request->input('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $serviceId);
        }

        try {
            $this->app->domains()->queueSync(
                (int) $user['customer_id'],
                $serviceId,
                $domainId,
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $serviceId);
        }

        FlashMessages::add('success', 'Registrar domain sync has been queued.');

        return $this->app->redirect('/services/' . $serviceId);
    }

    public function verifyDomain(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $serviceId = CustomerSupportGrants::id($request->route('id'));
        if ($serviceId === null) {
            return new Response('Service not found.', 404);
        }
        $domainId = CustomerSupportGrants::id($request->route('domainId'));
        if ($domainId === null) {
            return new Response('Domain not found.', 404);
        }

        $returnPath = '/services/' . $serviceId;
        $token = $request->input('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect($returnPath);
        }

        $verifiedDomainId = null;
        try {
            $service = $this->app->services()->forCustomer((int) $user['customer_id'], $serviceId);

            if ($service === null || ($service['service_type'] ?? null) !== 'website_hosting') {
                throw new RuntimeException('Service not found.');
            }

            $domains = array_filter(is_array($service['domains'] ?? null) ? $service['domains'] : [], 'is_array');
            $ownedDomain = false;
            foreach ($domains as $item) {
                if (CustomerSupportGrants::id($item['id'] ?? null) === $domainId) {
                    $ownedDomain = true;
                    break;
                }
            }
            if (!$ownedDomain) {
                throw new RuntimeException('Domain not found.');
            }

            $verifiedDomainId = $domainId;
            $this->app->domains()->queueDelegationCheck((int) $service['id'], $domainId, (int) $user['id'], (int) $user['customer_id']);
        } catch (RuntimeException $exception) {
            if ($verifiedDomainId !== null) {
                return $this->domainCheckFeedbackRedirect($user, $serviceId, $verifiedDomainId, 'danger', 'The DNS check could not be queued. Please try again.');
            }
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect($returnPath);
        }

        return $this->domainCheckFeedbackRedirect($user, $serviceId, $domainId, 'success', 'DNS check queued. The last recorded result stays visible until the new check finishes.');
    }

    public function requestSsl(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $serviceId = CustomerSupportGrants::id($request->route('id'));
        if ($serviceId === null) {
            return new Response('Service not found.', 404);
        }

        $token = $request->input('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/services/' . $serviceId);
        }

        try {
            $service = $this->app->services()->forCustomer((int) $user['customer_id'], $serviceId);

            if ($service === null) {
                throw new RuntimeException('Service not found.');
            }

            $domains = array_filter((array) ($service['domains'] ?? []), 'is_array');
            $domainId = \App\Services\PrimarySslRequest::requestedDomainId($domains,
                $request->bodyInput('domain_id'), $request->bodyInput('certificate_scope') === 'primary');

            $this->app->ssl()->queueCertificateRequest((int) $service['id'], $domainId, (int) $user['id']);
        } catch (RuntimeException $exception) {
            FlashMessages::add('danger', $exception->getMessage());

            return $this->app->redirect('/services/' . $serviceId);
        }

        FlashMessages::add('success', 'SSL issuance has been queued.');

        return $this->app->redirect('/services/' . $serviceId);
    }

    public function createBackup(Request $request): Response
    {
        $user = $this->app->auth()->refreshUser();
        if (!$user) { return $this->app->redirect('/login'); }
        if (in_array('admin', (array) ($user['roles'] ?? []), true)) { return $this->app->redirect('/admin'); }
        $rawId = $request->route('id');
        $serviceId = (is_string($rawId) || is_int($rawId))
            ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($serviceId === false) {
            FlashMessages::add('danger', 'Service not found.');
            return $this->app->redirect('/dashboard');
        }
        $destination = '/services/' . $serviceId . '#backups';
        $token = $request->input('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Refresh this page before requesting a backup.');
            return $this->app->redirect($destination);
        }
        try {
            $receipt = $this->app->backups()->requestManualBackupForCustomer((int) ($user['customer_id'] ?? 0), $serviceId, (int) $user['id']);
            $reference = $receipt['backup_id'];
        } catch (\App\Services\ManualBackupPending $pending) {
            FlashMessages::add('info', 'A manual backup is already queued or running. Check its status below.');
            return $this->app->redirect('/services/' . $serviceId . '?backup_reference=' . $pending->getCode() . '#backup-record-' . $pending->getCode());
        } catch (\DomainException) {
            FlashMessages::add('danger', 'This service is unavailable. No backup was requested.');
            return $this->app->redirect('/dashboard');
        } catch (\Throwable) {
            FlashMessages::add('warning', 'We could not confirm the backup request. Check the backup list before trying again.');
            return $this->app->redirect($destination);
        }
        FlashMessages::add('success', 'Backup requested. It is queued, not finished. Check its status below.');
        return $this->app->redirect('/services/' . $serviceId . '?backup_reference=' . $reference . '#backup-record-' . $reference);
    }

    /**
     * Customer mailbox creation route invoked by the dispatcher.
     * @psalm-api
     */
    public function createMailbox(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !\App\Support\CsrfToken::verify($token)) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger', 'Your session expired. Please try again.');
        }

        try {
            $this->app->email()->createMailbox(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                array_replace($request->all(), ['password'=>$request->bodyInput('password')]),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger', $exception->getMessage());
        }

        return $this->mailFeedbackRedirect($request, $user, 'business-email', 'success', 'Mailbox queued for provisioning.');
    }

    public function updateMailboxPassword(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !\App\Support\CsrfToken::verify($token)) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger', 'Your session expired. Please try again.');
        }

        $password = $request->bodyInput('password');
        if (!is_string($password)) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger', 'Enter a new mailbox password.');
        }

        try {
            $this->app->email()->updateMailboxPassword(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                (int) $request->route('mailboxId'),
                $password,
                (int) $user['id']
            );
        } catch (\PDOException) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger',
                'The mailbox password change could not be confirmed. Try again shortly.');
        } catch (RuntimeException $exception) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger', $exception->getMessage());
        }

        return $this->mailFeedbackRedirect($request, $user, 'business-email', 'success', 'Mailbox password updated.');
    }

    public function updateMailboxStatus(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger', 'Your session expired. Please try again.');
        }

        $targetState = match ($request->bodyInput('status')) {
            'active' => 'active',
            'suspended' => 'suspended',
            default => null,
        };
        if ($targetState === null) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger', 'Unsupported mailbox status change.');
        }
        try {
            $this->app->email()->updateMailboxStatus(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                (int) $request->route('mailboxId'),
                $targetState,
                (int) $user['id']
            );
        } catch (\PDOException) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger',
                'The mailbox status change could not be confirmed. Try again shortly.');
        } catch (RuntimeException $exception) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger', $exception->getMessage());
        }

        return $this->mailFeedbackRedirect($request, $user, 'business-email', 'success', 'Mailbox status updated.', $targetState);
    }

    public function updateMailboxResponder(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !\App\Support\CsrfToken::verify($token)) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger', 'Your session expired. Please try again.');
        }

        try {
            $this->app->email()->updateAutoresponder(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                (int) $request->route('mailboxId'),
                [
                    'responder_enabled'=>$request->bodyInput('responder_enabled'),
                    'responder_subject'=>$request->bodyInput('responder_subject'),
                    'responder_message'=>$request->bodyInput('responder_message'),
                ],
                (int) $user['id']
            );
        } catch (\PDOException) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger',
                'The autoresponder save could not be confirmed. Review the saved settings before saving again.');
        } catch (RuntimeException $exception) {
            return $this->mailFeedbackRedirect($request, $user, 'business-email', 'danger', $exception->getMessage());
        }

        return $this->mailFeedbackRedirect($request, $user, 'business-email', 'success', 'Autoresponder settings updated.');
    }

    /**
     * Customer forwarder creation route invoked by the dispatcher.
     * @psalm-api
     */
    public function createForwarder(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }

        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !\App\Support\CsrfToken::verify($token)) {
            return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'danger', 'Your session expired. Please try again.');
        }

        try {
            $this->app->email()->createForwarder(
                (int) $user['customer_id'],
                (int) $request->route('id'),
                $request->all(),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'danger', $exception->getMessage());
        }

        return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'success', 'Forwarder created.');
    }

    /**
     * Mailbox forwarder pause and resume route, called by the customer controller dispatcher.
     * @psalm-api
     */
    public function updateForwarderStatus(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !\App\Support\CsrfToken::verify($token)) {
            return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'danger', 'Your session expired. Please try again.');
        }
        $action = $request->bodyInput('forwarder_action');
        if (!in_array($action, ['pause', 'resume'], true)) {
            return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'danger', 'Choose Pause or Resume on the saved forwarder.');
        }
        try {
            $this->app->email()->setForwarderPaused((int)$user['customer_id'], (int)$request->route('id'),
                (int)$request->route('forwarderId'), $action === 'pause', (int)$user['id']);
        } catch (\DomainException $error) {
            return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'danger', $error->getMessage());
        } catch (\Throwable) {
            return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'danger', 'We could not confirm the change. Check the saved status before trying again.');
        }
        return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'success',
            $action === 'pause' ? 'Forwarder paused.' : 'Forwarder resumed.');
    }

    /**
     * Mailbox forwarder destination replacement route, called by the customer controller dispatcher.
     * @psalm-api
     */
    public function updateForwarderDestination(Request $request): Response
    {
        $user = $this->requireCustomer();
        if ($user instanceof Response) {
            return $user;
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !\App\Support\CsrfToken::verify($token)) {
            return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'danger', 'Your session expired. Please try again.');
        }
        $previous = $request->bodyInput('saved_destination');
        $destination = $request->bodyInput('destination_address');
        if (!is_string($previous) || !is_string($destination)) {
            return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'danger', 'Choose a valid destination inbox on this email service.');
        }
        try {
            $this->app->email()->changeForwarderDestination((int)$user['customer_id'], (int)$request->route('id'),
                (int)$request->route('forwarderId'), $previous, $destination, (int)$user['id']);
        } catch (\DomainException $error) {
            return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'danger', $error->getMessage());
        } catch (\Throwable) {
            return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'danger', 'We could not confirm the change. Check the saved destination before trying again.');
        }
        return $this->mailFeedbackRedirect($request, $user, 'forwarders', 'success', 'Forwarder destination saved.');
    }

    /** @param array<mixed> $user */
    private function domainCheckFeedbackRedirect(array $user, int $serviceId, int $domainId, string $type, string $message): Response
    {
        $_SESSION['customer_domain_check_feedback'] = [
            'user_id' => (int) $user['id'], 'customer_id' => (int) $user['customer_id'], 'service_id' => $serviceId,
            'domain_id' => $domainId, 'type' => $type, 'message' => $message,
        ];

        return $this->app->redirect('/services/' . $serviceId . '#connected-domain-' . $domainId);
    }

    /** @return array{domain_id:int,type:string,message:string}|null */
    private function takeDomainCheckFeedback(int $userId, int $customerId, int $serviceId): ?array
    {
        $feedback = $_SESSION['customer_domain_check_feedback'] ?? null;
        if (!is_array($feedback) || ($feedback['user_id'] ?? null) !== $userId
            || ($feedback['customer_id'] ?? null) !== $customerId || ($feedback['service_id'] ?? null) !== $serviceId) {
            return null;
        }

        unset($_SESSION['customer_domain_check_feedback']);
        if (!is_int($feedback['domain_id'] ?? null) || !is_string($feedback['message'] ?? null)
            || !in_array($feedback['type'] ?? null, ['success', 'danger'], true)) {
            return null;
        }

        return ['domain_id' => $feedback['domain_id'], 'type' => $feedback['type'], 'message' => $feedback['message']];
    }

    /** @param array<mixed> $user */
    private function mailFeedbackRedirect(Request $request, array $user, string $section, string $type, string $message, ?string $changedState = null): Response
    {
        $id = (int) $request->route('id');
        $_SESSION['customer_mail_feedback'] = [
            'user_id' => (int) $user['id'], 'customer_id' => (int) $user['customer_id'],
            'service_id' => $id, 'section' => $section, 'type' => $type, 'message' => $message,
        ];
        $mailboxId = filter_var($request->route('mailboxId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $target = $section;
        $params = [];
        $forwarderId = filter_var($request->route('forwarderId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (($section === 'business-email' && $mailboxId !== false) || ($section === 'forwarders' && $forwarderId !== false)) {
            foreach (['mailbox_search', 'forwarder_search'] as $key) {
                $query = DashboardServiceSearch::query($request->bodyInput($key));
                if ($query !== '') {
                    $params[$key] = $query;
                }
            }
            $state = \App\Services\EmailDirectorySearch::mailboxState($request->bodyInput('mailbox_state'));
            // A successful transition may move the selected mailbox out of the filter.
            // Drop only that filter so the record and its confirmation remain visible.
            if ($state !== '' && ($changedState === null || $changedState === $state)) {
                $params['mailbox_state'] = $state;
            }
            $domain = \App\Services\EmailDirectorySearch::mailboxDomain($request->bodyInput('mailbox_domain'));
            if ($domain !== '') $params['mailbox_domain'] = $domain;
            $mailboxPage = \App\Services\EmailDirectorySearch::mailboxPage($request->bodyInput('mailbox_page'));
            if ($mailboxPage > 1) $params['mailbox_page'] = (string)$mailboxPage;
            // A successful operation has already established ownership of this mailbox.
            if ($type === 'success' && $mailboxId !== false && $section === 'business-email') {
                $_SESSION['customer_mail_feedback']['mailbox_id'] = $mailboxId;
                $target = 'mailbox-address-' . $mailboxId;
            }
            if ($type === 'success' && $forwarderId !== false && $section === 'forwarders') {
                $target = 'forwarder-address-' . $forwarderId;
            }
        }
        $queryString = $params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return $this->app->redirect('/services/' . $id . $queryString . '#' . $target);
    }

    /** @return array{section:string,type:string,message:string,mailbox_id?:int}|null */
    private function takeMailFeedback(int $userId, int $customerId, int $serviceId): ?array
    {
        $feedback = $_SESSION['customer_mail_feedback'] ?? null;
        if (!is_array($feedback) || ($feedback['user_id'] ?? null) !== $userId
            || ($feedback['customer_id'] ?? null) !== $customerId || ($feedback['service_id'] ?? null) !== $serviceId) {
            return null;
        }

        unset($_SESSION['customer_mail_feedback']);
        if (!in_array($feedback['section'] ?? null, ['business-email', 'forwarders'], true)
            || !in_array($feedback['type'] ?? null, ['success', 'danger'], true) || !is_string($feedback['message'] ?? null)) {
            return null;
        }

        $notice = ['section' => $feedback['section'], 'type' => $feedback['type'], 'message' => $feedback['message']];
        if ($notice['section'] === 'business-email' && $notice['type'] === 'success'
            && is_int($feedback['mailbox_id'] ?? null) && $feedback['mailbox_id'] > 0) {
            $notice['mailbox_id'] = $feedback['mailbox_id'];
        }
        return $notice;
    }

    /**
     * @return array<mixed>|Response
     */
    private function requireCustomer(): array|Response
    {
        $user = $this->app->auth()->user();

        if (!$user) {
            FlashMessages::add('warning', 'Sign in to continue.');

            return $this->app->redirect('/login');
        }

        if ($this->app->auth()->hasRole('admin')) {
            return $this->app->redirect('/admin');
        }

        if (!$this->app->auth()->hasRole('customer') || empty($user['customer_id'])) {
            FlashMessages::add('warning', 'Sign in with a customer account to continue.');

            return $this->app->redirect('/login');
        }

        return $user;
    }
}
