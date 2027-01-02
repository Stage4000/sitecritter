<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerAccountReview;
use App\Services\CustomerProfileService;
use App\Services\CustomerSupportGrants;
use App\Services\CustomerTrialNotice;
use App\Services\PlatformSuperAdmin;
use App\Services\ProfileAccessDenied;
use Throwable;

/** An inventory of existing customer records. Grants no export or closure authority. */
final class AccountReviewController
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store, max-age=0',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public function __construct(private readonly Application $app) {}

    /** @psalm-api Registered GET /account/review. */
    public function show(Request $request): Response
    {
        $auth = $this->app->auth();
        try {
            if ($auth->inCustomerSupport() || !PlatformSuperAdmin::isDirectSession()) {
                throw new ProfileAccessDenied();
            }
            $user = $auth->refreshUser();
            if ($user === null) {
                return $this->app->redirect('/login')->withHeaders(self::HEADERS);
            }
            $actor = CustomerSupportGrants::id($user['id'] ?? null);
            $customer = CustomerSupportGrants::id($user['customer_id'] ?? null);
            if ($actor === null || $customer === null || ($user['roles'] ?? null) !== ['customer']) {
                throw new ProfileAccessDenied();
            }

            $db = $this->app->db()->pdo();
            if ($db->inTransaction() || !$db->beginTransaction()) {
                throw new \RuntimeException('Account review requires a fresh snapshot.');
            }
            try {
                (new CustomerProfileService($this->app))->read($actor, $customer);
                $review = CustomerAccountReview::read($db, $customer, $request->input('page'));
                $review['trialNotice'] = CustomerTrialNotice::forAccount($this->app, $user);
            } finally {
                // Close the owned read snapshot before rendering. Never commit side effects.
                $db->rollBack();
            }

            return $this->app->render('customer/account-review', [
                'review' => $review,
                'publicSupportContact' => \App\Services\PublicSupportContact::fromConfiguration($this->app->config('public_support_email')),
            ])->withHeaders(self::HEADERS);
        } catch (ProfileAccessDenied) {
            return new Response('Sign in directly as a customer to review this account.', 403, self::HEADERS);
        } catch (Throwable) {
            // Missing evidence must not look like an empty account.
            return new Response('<!doctype html><html lang="en"><meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>Account review unavailable</title>'
                . '<main><h1>Account review unavailable</h1><p>We couldn’t confirm the saved records. Nothing changed.</p>'
                . '<a href="/account/review">Try again</a> · <a href="/account">Account settings</a></main></html>',
                503, self::HEADERS + ['Content-Type' => 'text/html; charset=utf-8']);
        }
    }
}
