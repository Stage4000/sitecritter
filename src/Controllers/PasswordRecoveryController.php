<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AccountPasswordRecovery;
use App\Support\CsrfToken;
use App\Support\FlashMessages;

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
        if (!CsrfToken::verify($this->input($request, '_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');
            return $this->private($this->app->redirect('/forgot-password'));
        }
        if (!$this->service()->available()) {
            FlashMessages::add('danger', 'Email recovery is unavailable right now. Please contact support.');
            return $this->private($this->app->redirect('/forgot-password'));
        }

        $started = hrtime(true);
        $email = strtolower(trim($this->input($request, 'email')));
        $limits = $this->app->rateLimiter();
        $scopes = ['ip=' . $request->peerIp(), 'email=' . hash('sha256', $email)];
        $allowed = filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 255
            && $limits->admit('auth.recovery', $scopes, 5, 3600, 3600);
        if ($allowed) {
            try { $this->service()->request($email); }
            catch (\Throwable) { /* Same public outcome for unknown accounts and delivery failures. */ }
        }
        // The response never waits for mail. Bound the remaining DB work difference too.
        $remainingNs = 150_000_000 - (hrtime(true) - $started);
        if ($remainingNs > 0) usleep((int) ceil($remainingNs / 1000));
        FlashMessages::add('success', 'If an account uses that address and email delivery is available, a reset link will arrive shortly.');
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
        if (!CsrfToken::verify($this->input($request, '_csrf'))) {
            return $this->resetError($token, 'Your session expired. Please open the reset link again.');
        }
        $password = $this->input($request, 'password');
        if (strlen($password) < 12 || strlen($password) > 1024 || $password !== $this->input($request, 'password_confirmation')) {
            return $this->resetError($token, 'Choose a password of at least 12 characters and enter it the same way twice.');
        }
        try { $complete = $this->service()->reset($token, $password); }
        catch (\Throwable) { return $this->resetError($token, 'We could not save the new password. Please try again.'); }
        if (!$complete) return $this->resetError('', 'This link has expired or was already used. Request a new one.');
        FlashMessages::add('success', 'Your password has been changed. Sign in with the new password.');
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
        return $this->recovery ?? AccountPasswordRecovery::fromApplication($this->app);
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
