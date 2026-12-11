<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AccountPasswordRecovery;
use App\Services\TransactionalEmailService;

final class PasswordRecoveryController
{
    public function __construct(private readonly Application $app, private readonly ?AccountPasswordRecovery $recovery = null)
    {
    }

    public function showRequest(Request $request): Response
    {
        return $this->private($this->app->render('auth/forgot-password', ['recovery_available' => $this->service()->available()]));
    }

    public function request(Request $request): Response
    {
        if (!verify_csrf($this->input($request, '_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');
            return $this->private($this->app->redirect('/forgot-password'));
        }
        if (!$this->service()->available()) {
            flash('danger', 'Email recovery is unavailable right now. Please contact support.');
            return $this->private($this->app->redirect('/forgot-password'));
        }

        $email = strtolower(trim($this->input($request, 'email')));
        $limits = $this->app->rateLimiter();
        $scopes = ['ip=' . $request->peerIp(), 'email=' . hash('sha256', $email)];
        $allowed = filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 255;
        foreach ($scopes as $scope) {
            if ($limits->inspect('auth.recovery', $scope, 5, 3600, 3600)['limited']) $allowed = false;
        }
        if ($allowed) {
            foreach ($scopes as $scope) $limits->recordFailure('auth.recovery', $scope, 5, 3600, 3600);
            try { $this->service()->request($email); }
            catch (\Throwable) { /* Same public outcome for unknown accounts and delivery failures. */ }
        }
        flash('success', 'If an account uses that address and email delivery is available, a reset link will arrive shortly.');
        return $this->private($this->app->redirect('/forgot-password'));
    }

    public function showReset(Request $request): Response
    {
        $token = $this->input($request, 'token');
        $valid = $this->service()->valid($token);
        return $this->private($this->app->render('auth/reset-password', ['reset_token' => $valid ? $token : '', 'reset_valid' => $valid], $valid ? 200 : 410));
    }

    public function reset(Request $request): Response
    {
        $token = $this->input($request, 'token');
        if (!verify_csrf($this->input($request, '_csrf'))) {
            return $this->resetError($token, 'Your session expired. Please open the reset link again.');
        }
        $password = $this->input($request, 'password');
        if (strlen($password) < 12 || strlen($password) > 1024 || $password !== $this->input($request, 'password_confirmation')) {
            return $this->resetError($token, 'Choose a password of at least 12 characters and enter it the same way twice.');
        }
        try { $complete = $this->service()->reset($token, $password); }
        catch (\Throwable) { return $this->resetError($token, 'We could not save the new password. Please try again.'); }
        if (!$complete) return $this->resetError('', 'This link has expired or was already used. Request a new one.');
        flash('success', 'Your password has been changed. Sign in with the new password.');
        return $this->private($this->app->redirect('/login'));
    }

    private function resetError(string $token, string $message): Response
    {
        try { $valid = $token !== '' && $this->service()->valid($token); }
        catch (\Throwable) { $valid = false; }
        return $this->private($this->app->render('auth/reset-password',
            ['reset_token' => $valid ? $token : '', 'reset_valid' => $valid, 'reset_error' => $message], $valid ? 422 : 410));
    }

    private function service(): AccountPasswordRecovery
    {
        return $this->recovery ?? new AccountPasswordRecovery(
            $this->app->db()->pdo(),
            TransactionalEmailService::fromConfig((array) $this->app->config('notifications', []), (array) $this->app->config('paths', [])),
            (string) $this->app->config('url', ''),
            $this->app->config('notifications.email_transport', 'log') === 'mail'
        );
    }

    private function input(Request $request, string $key): string
    {
        $value = $request->input($key);
        return is_string($value) ? $value : '';
    }

    private function private(Response $response): Response
    {
        return $response->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
