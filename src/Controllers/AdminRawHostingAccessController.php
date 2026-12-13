<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\PlatformSuperAdmin;
use App\Services\RawHostingAccess;
use RuntimeException;

final class AdminRawHostingAccessController
{
    public function __construct(private readonly Application $app) {}

    /** @psalm-api POST /admin/customers/{id}/raw-hosting-access route handler. */
    public function update(Request $request): Response
    {
        $actor = $this->app->auth()->user();
        if (!PlatformSuperAdmin::isDirectSession() || !in_array('admin', $actor['roles'] ?? [], true)) {
            return new Response('Direct administrator access is required.', 403);
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            return new Response('Invalid session token.', 403);
        }
        $customerId = PlatformSuperAdmin::id($request->route('id'));
        $action = $request->bodyInput('access');
        if ($customerId === null || !in_array($action, ['grant', 'revoke'], true)) {
            return new Response('Choose a customer and approval action.', 422);
        }
        $receipt = $request->bodyInput('approval_receipt');
        if (!is_string($receipt) || preg_match('/\A[a-f0-9]{64}\z/D', $receipt) !== 1) {
            return (new Response('Open the customer page again to review the current raw hosting approval.', 422))
                ->withHeaders(['Cache-Control' => 'private, no-store, max-age=0']);
        }
        try {
            $changed = (new RawHostingAccess($this->app))->setApproval($customerId, $action === 'grant', $receipt);
            FlashMessages::add('success', $changed ? 'Raw hosting approval updated. Existing services have not changed.' : 'Raw hosting approval is already set.');
        } catch (\PDOException) {
            FlashMessages::add('danger', 'Raw hosting approval could not be confirmed. Reload before retrying.');
        } catch (RuntimeException $error) {
            FlashMessages::add('danger', $error->getMessage());
        }
        return $this->app->redirect('/admin/customers/' . $customerId, 303);
    }
}
