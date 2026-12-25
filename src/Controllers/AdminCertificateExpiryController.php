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
        /** @var mixed $rawLookup */
        $rawLookup = $request->input('certificate');
        $lookup = is_string($rawLookup) ? trim($rawLookup) : '';
        $active = $rawLookup !== null && (!is_string($rawLookup) || $lookup !== '');
        $reference = $active && preg_match('/\A#?[1-9][0-9]{0,18}\z/', $lookup) === 1
            ? filter_var(ltrim($lookup, '#'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
        $invalid = $active && $reference === false;
        if ($invalid) {
            $queue = ['records'=>[], 'total'=>0, 'page'=>1, 'lastPage'=>1];
        } else {
            $pdo = $this->app->db()->pdo();
            $now = new DateTimeImmutable();
            if ($reference !== false) {
                // Exact searches cross the two existing review scopes, not the
                // full certificate inventory or a live TLS check.
                $filter = 'all';
                $queue = CertificateExpiryQueue::listing($pdo, $now, 1, $filter, $reference);
                if ($queue['total'] === 0) {
                    $filter = 'incomplete-dates';
                    $queue = CertificateExpiryQueue::listing($pdo, $now, 1, $filter, $reference);
                }
            } else {
                $queue = CertificateExpiryQueue::listing($pdo, $now, $page === false ? 1 : $page, $filter);
            }
        }

        return $this->app->render('admin/certificate-expiry', $queue + ['certificateFilter'=>$filter,
            'certificateLookupActive'=>$active, 'certificateLookupId'=>$reference === false ? null : $reference,
            'certificateLookupInvalid'=>$invalid], $invalid ? 422 : 200)->withHeaders([
            'Cache-Control'=>'private, no-store',
            'Referrer-Policy'=>'no-referrer',
        ]);
    }
}
