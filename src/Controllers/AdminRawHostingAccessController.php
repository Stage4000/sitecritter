<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\PlatformSuperAdmin;
use App\Services\RawHostingAccess;
use RuntimeException;

final class AdminRawHostingAccessController
{
    public function __construct(private readonly Application $app) {}

    public function update(Request $request): Response
    {
        $actor = $this->app->auth()->user();
        if (!PlatformSuperAdmin::isDirectSession() || !in_array('admin', $actor['roles'] ?? [], true)) {
            return new Response('Direct administrator access is required.', 403);
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !verify_csrf($token)) {
            return new Response('Invalid session token.', 403);
        }
        $customerId = PlatformSuperAdmin::id($request->route('id'));
        $action = $request->bodyInput('access');
        if ($customerId === null || !in_array($action, ['grant', 'revoke'], true)) {
            return new Response('Choose a customer and approval action.', 422);
        }
        try {
            $changed = (new RawHostingAccess($this->app))->setApproval($customerId, $action === 'grant');
            flash('success', $changed ? 'Raw hosting approval updated. Existing services have not changed.' : 'Raw hosting approval is already set.');
        } catch (\PDOException) {
            flash('danger', 'Raw hosting approval could not be confirmed. Reload before retrying.');
        } catch (RuntimeException $error) {
            flash('danger', $error->getMessage());
        }
        return $this->app->redirect('/admin/customers/' . $customerId, 303);
    }
}
