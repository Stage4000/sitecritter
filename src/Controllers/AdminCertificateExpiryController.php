<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CertificateExpiryQueue;
use DateTimeImmutable;

/**
 * Route target registered by the application bootstrap outside static scan paths.
 *
 * @psalm-api
 */
final class AdminCertificateExpiryController
{
    public function __construct(private readonly Application $app) {}

    /**
     * Read-only staff queue, routed by GET /admin/certificates/expiring.
     * @psalm-api
     */
    public function index(Request $request): Response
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
        $page = filter_var($request->input('page', '1'), FILTER_VALIDATE_INT, [
            'options'=>['min_range'=>1, 'max_range'=>CertificateExpiryQueue::MAX_PAGE],
        ]);
        $filter = CertificateExpiryQueue::filter($request->input('view'));
        $queue = CertificateExpiryQueue::listing($this->app->db()->pdo(), new DateTimeImmutable(), $page === false ? 1 : $page, $filter);

        return $this->app->render('admin/certificate-expiry', $queue + ['certificateFilter'=>$filter])->withHeaders([
            'Cache-Control'=>'private, no-store',
            'Referrer-Policy'=>'no-referrer',
        ]);
    }
}
