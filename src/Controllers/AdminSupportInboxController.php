<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Response;
use App\Services\AdminSupportPolicy;
use App\Services\CustomerSupportGrants;

final class AdminSupportInboxController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(): Response
    {
        $headers = ['Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer'];
        $auth = $this->app->auth();
        if ($auth->inCustomerSupport() || isset($_SESSION[CustomerSupportGrants::SESSION_KEY])) {
            return new Response('End the customer support session before opening the staff inbox.', 403, $headers);
        }

        // The router already refreshed the real session user before invoking this /admin route.
        $actor = $auth->user();
        if ($actor === null) {
            return $this->app->redirect('/login?support_return=admin')->withHeaders($headers);
        }
        if (!AdminSupportPolicy::canOpenStaffInbox($this->app, $actor)) {
            return new Response('The staff inbox is not available to your account.', 403, $headers);
        }

        $shell = file_get_contents(dirname(__DIR__, 2) . '/public/support/index.html');
        $start = '<!-- support-inbox-content:start -->';
        $end = '<!-- support-inbox-content:end -->';
        // Render only the fixed, shipped markup shared with the static app. Never
        // include its standalone document, navigation, manifest, or scripts.
        if ($shell === false || substr_count($shell, $start) !== 1 || substr_count($shell, $end) !== 1) {
            return new Response('The staff inbox is temporarily unavailable.', 503, $headers);
        }
        $startAt = strpos($shell, $start) + strlen($start);
        $endAt = strpos($shell, $end);
        if ($endAt <= $startAt) {
            return new Response('The staff inbox is temporarily unavailable.', 503, $headers);
        }

        return $this->app->render('admin/support-inbox', [
            'staffSupportInbox' => true,
            'supportInboxMarkup' => substr($shell, $startAt, $endAt - $startAt),
        ])->withHeaders($headers);
    }
}
