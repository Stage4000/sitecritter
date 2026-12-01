<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\PlatformSuperAdmin;
use App\Services\NameSiloPricingCache;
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
        $credentialKeys = ['Stripe payments' => 'stripe.secret_key', 'Stripe webhooks' => 'stripe.webhook_secret',
            'Domain registrar' => 'registrar.api_key', 'Pixabay' => 'pixabay.api_key'];
        $integrations = [];
        foreach ($credentialKeys as $label => $key) {
            $integrations[$label] = trim((string) $this->app->config($key, '')) !== '';
        }
        try {
            $markup = $policy->configuredNameSiloMarkup();
        } catch (RuntimeException) {
            $markup = null;
        }
        $rates = [];
        $storage = $this->app->config('paths.storage');
        if ($markup !== null && is_string($storage)) {
            try {
                $cache = new NameSiloPricingCache($storage . '/registrar-pricing');
                $now = time();
                foreach (['registration' => 'Registration', 'renewal' => 'Renewal', 'transfer' => 'Transfer'] as $operation => $label) {
                    $estimate = $cache->standardTldEstimate('com', $operation, $markup, $now);
                    if ($estimate !== null) {
                        $rates[$label] = [
                            'cost' => number_format($estimate['cost_minor'] / 100, 2, '.', ''),
                            'estimate' => number_format($estimate['estimate_minor'] / 100, 2, '.', ''),
                            'fetched_at' => gmdate('Y-m-d H:i \U\T\C', $estimate['fetched_at']),
                        ];
                    }
                }
            } catch (RuntimeException) {
                $rates = [];
            }
        }
        $data = [
            'namesiloExampleRates' => $rates,
            'namesiloMarkup' => $markup === null ? '' : number_format($markup / 100, 2, '.', ''),
            'canManageGrants' => $access === PlatformSuperAdmin::OWNER,
            'integrations' => $integrations,
            'platformName' => $policy->configuredDisplayName() ?? (string) $this->app->config('name', 'SiteCritter'),
            'platformEnvironment' => (string) $this->app->config('env', ''),
        ];
        return new Response($this->app->view()->render('admin/platform-settings', $data), 200, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function changeNameSiloMarkup(Request $request): Response
    {
        $policy = new PlatformSuperAdmin($this->app);
        $token = $request->bodyInput('_csrf');
        if ($policy->currentAccess() === null || !is_string($token) || $token === '' || !verify_csrf($token)) {
            return $this->denied();
        }
        $markup = $request->bodyInput('namesilo_markup');
        $password = $request->bodyInput('current_password');
        if (!is_string($markup) || !is_string($password)) {
            flash('danger', 'Enter a markup from 0 to 100 percent and your current password.');
            return $this->app->redirect('/admin/platform-settings', 303);
        }
        try {
            $policy->changeNameSiloMarkup($markup, $password);
            flash('success', 'NameSilo markup saved. The pricing sync schedule was not changed.');
        } catch (RuntimeException) {
            flash('danger', 'The markup could not be confirmed. Check the percentage and your password, then review the current value.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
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
