<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\FreeWebsiteSignup;
use App\Services\PlatformSuperAdmin;
use RuntimeException;

final class AdminFreeWebsiteEnrollmentController
{
    public function __construct(private readonly Application $app) {}

    public function approve(Request $request): Response
    {
        $auth = new PlatformSuperAdmin($this->app);
        if ($auth->currentAccess() === null) {
            return new Response('Super admin access is required.', 403);
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            return new Response('Invalid session token.', 403);
        }
        $customer = PlatformSuperAdmin::id($request->route('id'));
        $plan = PlatformSuperAdmin::id($request->bodyInput('plan_id'));
        $actor = PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null);
        if ($customer === null || $plan === null || $actor === null) {
            return new Response('Choose a customer and free plan.', 422);
        }
        try {
            $created = (new FreeWebsiteSignup($this->app))->approve($customer, $plan, $actor);
            FlashMessages::add('success', $created ? 'This customer may now start one free website on that plan.' : 'This customer already has an approval for that plan. Its use limit was not reset.');
        } catch (\PDOException) {
            FlashMessages::add('danger', 'Enrollment could not be confirmed. Reload before retrying.');
        } catch (RuntimeException $error) {
            FlashMessages::add('danger', $error->getMessage());
        }
        return $this->app->redirect('/admin/customers/' . $customer, 303);
    }
}
