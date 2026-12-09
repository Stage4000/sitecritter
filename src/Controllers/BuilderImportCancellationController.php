<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderImportCancellation;
use App\Services\CustomerSupportGrants;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use DomainException;
use Throwable;

final class BuilderImportCancellationController
{
    public function __construct(private readonly Application $app) {}

    /** @psalm-api Registered owner-only Builder import cancellation POST. */
    public function cancel(Request $request): Response
    {
        $headers = ['Cache-Control' => 'private, no-store', 'Content-Type' => 'text/plain; charset=utf-8'];
        try {
            $auth = $this->app->auth();
            if (array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? []) || $auth->inCustomerSupport()) {
                return new Response('Sign in directly to cancel a queued import.', 403, $headers);
            }
            $user = $auth->refreshRealUser();
            if ($user === null) { return new Response('', 302, $headers + ['Location' => '/login']); }
            $roles = (array) ($user['roles'] ?? []);
            $customer = CustomerSupportGrants::id($user['customer_id'] ?? null);
            $actor = CustomerSupportGrants::id($user['id'] ?? null);
            if ($customer === null || $actor === null || !in_array('customer', $roles, true) || in_array('admin', $roles, true)) {
                return new Response('Sign in directly to cancel a queued import.', 403, $headers);
            }
            $token = $request->bodyInput('_csrf');
            if (!is_string($token) || !CsrfToken::verify($token)) {
                return new Response('Your session needs refreshing. Open Builder again before cancelling.', 403, $headers);
            }
            $service = CustomerSupportGrants::id($request->route('id'));
            $importId = CustomerSupportGrants::id($request->route('importId'));
            if ($service === null || $importId === null) { return new Response('Import unavailable.', 404, $headers); }

            $cancelled = (new BuilderImportCancellation($this->app))->cancel($customer, $service, $actor, $importId);
            FlashMessages::add($cancelled ? 'success' : 'warning', $cancelled
                ? 'The queued import was cancelled. Your draft pages and live website did not change.'
                : 'This import can no longer be cancelled. Check its current status below.');
            return $this->app->redirect('/services/' . $service . '/builder#builder-import-history', 303)
                ->withHeaders(['Cache-Control' => 'private, no-store']);
        } catch (DomainException) {
            return new Response('Import unavailable.', 404, $headers);
        } catch (Throwable) {
            return new Response('Cancellation could not be confirmed. Check your import history before trying again.', 503, $headers);
        }
    }
}
