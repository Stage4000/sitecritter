<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\PlatformSuperAdmin;
use App\Services\PlatformIntegrationCredentials;
use Throwable;
use RuntimeException;

final class PlatformSuperAdminController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response
    {
        $policy = new PlatformSuperAdmin($this->app);
        $access = $policy->currentAccess();
        if ($access === null) {
            return $this->denied();
        }
        $credentials = new PlatformIntegrationCredentials($this->app);
        $data = [
            'canManageGrants' => $access === PlatformSuperAdmin::OWNER,
            'pixabayCredential' => $credentials->pixabayStatus(),
            'namesiloCredential' => $credentials->namesiloStatus(),
            'stripePaymentsCredential' => $credentials->stripePaymentsStatus(),
            'stripeWebhookCredential' => $credentials->stripeWebhookStatus(),
            'platformName' => $policy->configuredDisplayName() ?? (string) $this->app->config('name', 'SiteCritter'),
            'platformEnvironment' => (string) $this->app->config('env', ''),
        ];
        return new Response($this->app->view()->render('admin/platform-settings', $data), 200, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function changeDisplayName(Request $request): Response
    {
        $policy = new PlatformSuperAdmin($this->app);
        $token = $request->bodyInput('_csrf');
        if ($policy->currentAccess() === null || !is_string($token) || $token === '' || !verify_csrf($token)) {
            return $this->denied();
        }
        $name = $request->bodyInput('display_name');
        $password = $request->bodyInput('current_password');
        if (!is_string($name) || !is_string($password) || strlen($name) > 320) {
            flash('danger', 'Use a display name of 1 to 80 characters and confirm your current password.');
            return $this->app->redirect('/admin/platform-settings', 303);
        }
        try {
            $policy->changeDisplayName($name, $password);
            flash('success', 'Platform display name updated.');
        } catch (RuntimeException) {
            flash('danger', 'The setting could not be confirmed. Check your password and verify the current display name before trying again.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
    }

    public function replacePixabayKey(Request $request): Response
    {
        $token = $request->bodyInput('_csrf');
        if ((new PlatformSuperAdmin($this->app))->currentAccess() === null
            || !is_string($token) || $token === '' || !verify_csrf($token)) {
            return $this->denied();
        }
        $secret = $request->bodyInput('replacement');
        $password = $request->bodyInput('current_password');
        try {
            if (!is_string($secret) || !is_string($password)) {
                throw new RuntimeException('Required inputs missing.');
            }
            (new PlatformIntegrationCredentials($this->app))->replacePixabayKey($secret, $password);
            flash('success', 'Pixabay credential replaced.');
        } catch (Throwable) {
            flash('danger', 'Replacement could not be confirmed. Check the operator key, your current password, and the integration status before retrying.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
    }

    public function replaceNameSiloKey(Request $request): Response
    {
        $token = $request->bodyInput('_csrf');
        if ((new PlatformSuperAdmin($this->app))->currentAccess() === null
            || !is_string($token) || $token === '' || !verify_csrf($token)) {
            return $this->denied();
        }
        $secret = $request->bodyInput('replacement');
        $password = $request->bodyInput('current_password');
        try {
            if (!is_string($secret) || !is_string($password)) {
                throw new RuntimeException('Required inputs missing.');
            }
            (new PlatformIntegrationCredentials($this->app))->replaceNameSiloKey($secret, $password);
            flash('success', 'NameSilo credential replaced.');
        } catch (Throwable) {
            flash('danger', 'Replacement could not be confirmed. Check the integration status and your current password before retrying.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
    }

    public function replaceStripeSecretKey(Request $request): Response
    {
        return $this->replaceStripeCredential($request, false);
    }

    public function replaceStripeWebhookSecret(Request $request): Response
    {
        return $this->replaceStripeCredential($request, true);
    }

    private function replaceStripeCredential(Request $request, bool $webhook): Response
    {
        $policy = new PlatformSuperAdmin($this->app);
        $token = $request->bodyInput('_csrf');
        if ($policy->currentAccess() === null || !is_string($token) || $token === '' || !verify_csrf($token)) {
            return $this->denied();
        }
        $secret = $request->bodyInput('replacement');
        $password = $request->bodyInput('current_password');
        try {
            if (!is_string($secret) || !is_string($password)) {
                throw new RuntimeException('Required inputs are missing.');
            }
            $credentials = new PlatformIntegrationCredentials($this->app);
            if ($webhook) {
                $credentials->replaceStripeWebhookSecret($secret, $password);
            } else {
                $credentials->replaceStripeSecretKey($secret, $password);
            }
            flash('success', $webhook ? 'Stripe webhook secret replaced.' : 'Stripe payment key replaced.');
        } catch (Throwable) {
            flash('danger', 'Replacement could not be confirmed. Check the required credential format, your current password and the integration status before retrying.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
    }

    public function changeGrant(Request $request): Response
    {
        $roles = new PlatformSuperAdmin($this->app);
        if ($roles->currentAccess() !== PlatformSuperAdmin::OWNER) {
            return $this->denied();
        }
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || $token === '' || !verify_csrf($token)) {
            return $this->denied();
        }
        $target = PlatformSuperAdmin::id($request->bodyInput('user_id'));
        $password = $request->bodyInput('owner_password');
        $action = $request->bodyInput('decision');
        if ($target === null || !is_string($password) || !in_array($action, ['grant', 'revoke'], true)) {
            flash('danger', 'Enter a staff account ID, select a role action, and confirm with your current password.');
            return $this->app->redirect('/admin/platform-settings', 303);
        }
        try {
            $roles->changeGrant($target, $action === 'grant', $password);
            flash('success', 'Super admin access updated.');
        } catch (RuntimeException) {
            flash('danger', 'The role change could not be confirmed. Check your password and the staff account, then verify its current role.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
    }

    private function denied(): Response
    {
        return new Response('Super admin access required.', 403, ['Cache-Control' => 'private, no-store']);
    }
}
