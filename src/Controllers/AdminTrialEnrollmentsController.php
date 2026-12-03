<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AdminTrialEnrollments;
use App\Services\PlatformSuperAdmin;

final class AdminTrialEnrollmentsController
{
    public function __construct(private readonly Application $app) {}

    public function index(Request $request): Response
    {
        $authority = new PlatformSuperAdmin($this->app);
        $headers = ['Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex'];
        if ($authority->currentAccess() === null) { return new Response('Direct Super admin access required.', 403, $headers); }
        try {
            $filters = AdminTrialEnrollments::filters($request->input('state'), $request->input('q'), $request->input('before'));
            $page = (new AdminTrialEnrollments($this->app))->read($filters);
            return $this->app->render('admin/trial-offers', $page + ['filters' => $filters, 'trialMonitor' => true])->withHeaders($headers);
        } catch (\InvalidArgumentException $error) {
            return new Response('<p>'.e($error->getMessage()).'</p><p><a href="/admin/trial-offers?view=enrollments">Open trial records</a></p>',
                422, $headers + ['Content-Type' => 'text/html; charset=utf-8']);
        } catch (\Throwable) {
            if ($authority->currentAccess() === null) { return new Response('Direct Super admin access required.', 403, $headers); }
            return new Response('Trial records are unavailable. Reload after their storage is available.', 503, $headers);
        }
    }
}
