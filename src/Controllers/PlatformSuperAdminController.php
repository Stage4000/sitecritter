<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\PlatformSuperAdmin;
use App\Services\PlatformIntegrationCredentials;
use App\Services\NameSiloPricingCache;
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

    public function save(Request $request): Response
    {
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || $token === '' || !CsrfToken::verify($token)
            || (new PlatformSuperAdmin($this->app))->currentAccess() === null) {
            return $this->denied();
        }

        $password = $request->bodyInput('current_password');
        $values = [];
        foreach (['display_name', 'namesilo_markup', 'pixabay_key', 'namesilo_key', 'stripe_payment_key', 'stripe_webhook_secret'] as $field) {
            $value = $request->bodyInput($field);
            if ($value !== null) {
                $values[$field] = $value;
            }
        }
        try {
            if (!is_string($password)) {
                throw new RuntimeException('Current password is required.');
            }
            $count = (new PlatformIntegrationCredentials($this->app))->savePlatformSettings($values, $password);
            FlashMessages::add('success', $count > 0 ? 'Platform settings saved.' : 'No platform settings changed.');
        } catch (Throwable) {
            // An exception or submitted input may contain sensitive values; never echo either.
            FlashMessages::add('danger', 'Platform settings could not be confirmed. Check the field formats and your current password, then review the saved settings.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
    }

    public function changeNameSiloMarkup(Request $request): Response
    {
        $policy = new PlatformSuperAdmin($this->app);
        $token = $request->bodyInput('_csrf');
        if ($policy->currentAccess() === null || !is_string($token) || $token === '' || !CsrfToken::verify($token)) {
            return $this->denied();
        }
        $markup = $request->bodyInput('namesilo_markup');
        $password = $request->bodyInput('current_password');
        if (!is_string($markup) || !is_string($password)) {
            FlashMessages::add('danger', 'Enter a markup from 0 to 100 percent and your current password.');
            return $this->app->redirect('/admin/platform-settings', 303);
        }
        try {
            $policy->changeNameSiloMarkup($markup, $password);
            FlashMessages::add('success', 'NameSilo markup saved. The pricing sync schedule was not changed.');
        } catch (RuntimeException) {
            FlashMessages::add('danger', 'The markup could not be confirmed. Check the percentage and your password, then review the current value.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
    }

    public function changeDisplayName(Request $request): Response
    {
        $policy = new PlatformSuperAdmin($this->app);
        $token = $request->bodyInput('_csrf');
        if ($policy->currentAccess() === null || !is_string($token) || $token === '' || !CsrfToken::verify($token)) {
            return $this->denied();
        }
        $name = $request->bodyInput('display_name');
        $password = $request->bodyInput('current_password');
        if (!is_string($name) || !is_string($password) || strlen($name) > 320) {
            FlashMessages::add('danger', 'Use a display name of 1 to 80 characters and confirm your current password.');
            return $this->app->redirect('/admin/platform-settings', 303);
        }
        try {
            $policy->changeDisplayName($name, $password);
            FlashMessages::add('success', 'Platform display name updated.');
        } catch (RuntimeException) {
            FlashMessages::add('danger', 'The setting could not be confirmed. Check your password and verify the current display name before trying again.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
    }

    public function replacePixabayKey(Request $request): Response
    {
        $token = $request->bodyInput('_csrf');
        if ((new PlatformSuperAdmin($this->app))->currentAccess() === null
            || !is_string($token) || $token === '' || !CsrfToken::verify($token)) {
            return $this->denied();
        }
        $secret = $request->bodyInput('replacement');
        $password = $request->bodyInput('current_password');
        try {
            if (!is_string($secret) || !is_string($password)) {
                throw new RuntimeException('Required inputs missing.');
            }
            (new PlatformIntegrationCredentials($this->app))->replacePixabayKey($secret, $password);
            FlashMessages::add('success', 'Pixabay credential replaced.');
        } catch (Throwable) {
            FlashMessages::add('danger', 'Replacement could not be confirmed. Check the operator key, your current password, and the integration status before retrying.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
    }

    public function replaceNameSiloKey(Request $request): Response
    {
        $token = $request->bodyInput('_csrf');
        if ((new PlatformSuperAdmin($this->app))->currentAccess() === null
            || !is_string($token) || $token === '' || !CsrfToken::verify($token)) {
            return $this->denied();
        }
        $secret = $request->bodyInput('replacement');
        $password = $request->bodyInput('current_password');
        try {
            if (!is_string($secret) || !is_string($password)) {
                throw new RuntimeException('Required inputs missing.');
            }
            (new PlatformIntegrationCredentials($this->app))->replaceNameSiloKey($secret, $password);
            FlashMessages::add('success', 'NameSilo credential replaced.');
        } catch (Throwable) {
            FlashMessages::add('danger', 'Replacement could not be confirmed. Check the integration status and your current password before retrying.');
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
        if ($policy->currentAccess() === null || !is_string($token) || $token === '' || !CsrfToken::verify($token)) {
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
            FlashMessages::add('success', $webhook ? 'Stripe webhook secret replaced.' : 'Stripe payment key replaced.');
        } catch (Throwable) {
            FlashMessages::add('danger', 'Replacement could not be confirmed. Check the required credential format, your current password and the integration status before retrying.');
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
        if (!is_string($token) || $token === '' || !CsrfToken::verify($token)) {
            return $this->denied();
        }
        $target = PlatformSuperAdmin::id($request->bodyInput('user_id'));
        $password = $request->bodyInput('owner_password');
        $action = $request->bodyInput('decision');
        if ($target === null || !is_string($password) || !in_array($action, ['grant', 'revoke'], true)) {
            FlashMessages::add('danger', 'Enter a staff account ID, select a role action, and confirm with your current password.');
            return $this->app->redirect('/admin/platform-settings', 303);
        }
        try {
            $roles->changeGrant($target, $action === 'grant', $password);
            FlashMessages::add('success', 'Super admin access updated.');
        } catch (RuntimeException) {
            FlashMessages::add('danger', 'The role change could not be confirmed. Check your password and the staff account, then verify its current role.');
        }
        return $this->app->redirect('/admin/platform-settings', 303);
    }

    private function denied(): Response
    {
        return new Response('Super admin access required.', 403, ['Cache-Control' => 'private, no-store']);
    }
}
