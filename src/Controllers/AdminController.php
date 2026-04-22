<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use PDO;
use RuntimeException;

class AdminController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function dashboard(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $pdo = $this->app->db()->pdo();

        return $this->app->render('admin/dashboard', [
            'metrics' => [
                'customers' => (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn(),
                'services' => (int) $pdo->query('SELECT COUNT(*) FROM services')->fetchColumn(),
                'unpaid_invoices' => (int) $pdo->query("SELECT COUNT(*) FROM invoices WHERE status = 'unpaid'")->fetchColumn(),
                'overdue_invoices' => (int) $pdo->query("SELECT COUNT(*) FROM invoices WHERE status = 'overdue'")->fetchColumn(),
                'queued_jobs' => (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE status IN ('queued', 'running')")->fetchColumn(),
                'mailboxes' => (int) $pdo->query('SELECT COUNT(*) FROM mailboxes')->fetchColumn(),
                'subscriptions' => (int) $pdo->query("SELECT COUNT(*) FROM subscriptions WHERE status = 'active'")->fetchColumn(),
                'pending_domains' => (int) $pdo->query("SELECT COUNT(*) FROM domains WHERE status = 'pending_dns'")->fetchColumn(),
                'failed_mailboxes' => (int) $pdo->query("SELECT COUNT(*) FROM mailboxes WHERE status = 'failed'")->fetchColumn(),
                'expiring_certificates' => (int) $pdo->query(
                    "SELECT COUNT(*) FROM certificates
                     WHERE status = 'active'
                       AND expires_at IS NOT NULL
                       AND expires_at <= DATE_ADD(NOW(), INTERVAL 30 DAY)"
                )->fetchColumn(),
            ],
            'jobs' => $this->app->queue()->recent(8),
        ]);
    }

    public function customers(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $statement = $this->app->db()->pdo()->query(
            'SELECT c.*, COUNT(s.id) AS service_count
             FROM customers c
             LEFT JOIN services s ON s.customer_id = c.id
             GROUP BY c.id
             ORDER BY c.id DESC'
        );

        return $this->app->render('admin/customers', [
            'customers' => $statement->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    public function customerDetail(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $customer = $this->app->services()->customerDetail((int) $request->route('id'));

        if (!$customer) {
            flash('danger', 'Customer not found.');

            return $this->app->redirect('/admin/customers');
        }

        return $this->app->render('admin/customer-detail', [
            'customer' => $customer,
        ]);
    }

    public function products(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        return $this->app->render('admin/products', [
            'plans' => $this->app->catalog()->listPlans(),
        ]);
    }

    public function storeProduct(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin/products');
        }

        try {
            $this->app->catalog()->createProductWithPlan($request->all(), (int) $user['id']);
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/admin/products');
        }

        flash('success', 'Product and plan created.');

        return $this->app->redirect('/admin/products');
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
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin/templates');
        }

        try {
            $this->app->templates()->createTemplate($request->all(), (int) $user['id']);
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/admin/templates');
        }

        flash('success', 'Template created.');

        return $this->app->redirect('/admin/templates');
    }

    public function services(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $statement = $this->app->db()->pdo()->query(
            'SELECT s.*, c.name AS customer_name, p.name AS product_name, pl.name AS plan_name
             FROM services s
             INNER JOIN customers c ON c.id = s.customer_id
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             ORDER BY s.id DESC'
        );

        return $this->app->render('admin/services', [
            'services' => $statement->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    public function serviceDetail(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $service = $this->app->services()->forAdmin((int) $request->route('id'));

        if (!$service) {
            flash('danger', 'Service not found.');

            return $this->app->redirect('/admin/services');
        }

        return $this->app->render('admin/service-detail', [
            'service' => $service,
        ]);
    }

    public function suspendService(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        try {
            $this->app->operations()->queueSuspend(
                (int) $request->route('id'),
                (string) $request->input('reason'),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        flash('success', 'Service suspension queued.');

        return $this->app->redirect('/admin/services/' . $request->route('id'));
    }

    public function reactivateService(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        try {
            $this->app->operations()->queueReactivate((int) $request->route('id'), (int) $user['id']);
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        flash('success', 'Service reactivation queued.');

        return $this->app->redirect('/admin/services/' . $request->route('id'));
    }

    public function runRenewalSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->billing()->queueRenewalSweep((int) $user['id']);
        flash('success', 'Renewal sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runCollectionsSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->billing()->queueCollectionsSweep((int) $user['id']);
        flash('success', 'Collections sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runSslRenewalSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->ssl()->queueRenewalSweep((int) $user['id']);
        flash('success', 'SSL renewal sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runDelegationSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->domains()->queueDelegationSweep((int) $user['id']);
        flash('success', 'Domain delegation sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runDnsReconciliationSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->dns()->queueReconciliationSweep((int) $user['id']);
        flash('success', 'DNS reconciliation sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function runMailboxReconciliationSweep(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin');
        }

        $this->app->email()->queueMailboxReconciliationSweep((int) $user['id']);
        flash('success', 'Mailbox reconciliation sweep queued.');

        return $this->app->redirect('/admin');
    }

    public function restoreBackup(Request $request): Response
    {
        $user = $this->requireAdmin();
        if ($user instanceof Response) {
            return $user;
        }

        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        try {
            $this->app->backups()->queueRestore(
                (int) $request->route('id'),
                (int) $request->route('backupId'),
                (int) $user['id']
            );
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/admin/services/' . $request->route('id'));
        }

        flash('success', 'Backup restore queued.');

        return $this->app->redirect('/admin/services/' . $request->route('id'));
    }

    public function jobs(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        return $this->app->render('admin/jobs', [
            'jobs' => $this->app->queue()->recent(50),
        ]);
    }

    public function jobDetail(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        $job = $this->app->services()->jobDetail((int) $request->route('id'));

        if (!$job) {
            flash('danger', 'Job not found.');

            return $this->app->redirect('/admin/jobs');
        }

        return $this->app->render('admin/job-detail', [
            'job' => $job,
        ]);
    }

    public function audit(Request $request): Response
    {
        $guard = $this->requireAdmin();
        if ($guard instanceof Response) {
            return $guard;
        }

        return $this->app->render('admin/audit', [
            'entries' => $this->app->audit()->recent(50),
        ]);
    }

    private function requireAdmin(): array|Response
    {
        $user = $this->app->auth()->user();

        if (!$user) {
            flash('warning', 'Sign in as an admin to continue.');

            return $this->app->redirect('/login');
        }

        if (!$this->app->auth()->hasRole('admin')) {
            flash('danger', 'You do not have access to that area.');

            return $this->app->redirect('/dashboard');
        }

        return $user;
    }
}
