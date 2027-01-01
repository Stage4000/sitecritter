<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AccountPasswordRecovery;
use App\Services\PublicSupportContact;
use App\Support\CsrfToken;
use App\Support\FlashMessages;

final class PasswordRecoveryController
{
    public function __construct(private readonly Application $app, private readonly ?AccountPasswordRecovery $recovery = null)
    {
    }

    /** @psalm-api Registered GET /forgot-password route. */
    public function showRequest(Request $_request): Response
    {
        return $this->private($this->app->render('auth/forgot-password', [
            'recovery_available' => $this->service()->canRequest(),
            'publicSupportContact' => PublicSupportContact::fromConfiguration($this->app->config('public_support_email')),
        ]));
    }

    /** @psalm-api Registered POST /forgot-password route. */
    public function request(Request $request): Response
    {
        if (!CsrfToken::verify($this->input($request, '_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');
            return $this->private($this->app->redirect('/forgot-password'));
        }
        if (!$this->service()->canRequest()) {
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

    /** @psalm-api Registered GET /reset-password route. */
    public function showReset(Request $request): Response
    {
        return $this->resetForm($this->input($request, 'token'));
    }

    /** @psalm-api Registered POST /reset-password route. */
    public function reset(Request $request): Response
    {
        $token = $this->input($request, 'token');
        if (!CsrfToken::verify($this->input($request, '_csrf'))) {
            return $this->resetForm($token, 'Your session expired. Enter the password again to continue.');
        }
        $password = $this->input($request, 'password');
        if (strlen($password) < 12 || strlen($password) > 1024 || $password !== $this->input($request, 'password_confirmation')) {
            return $this->resetForm($token, 'Choose a password of at least 12 characters and enter it the same way twice.');
        }
        try {
            $service = $this->service();
            $complete = $service->available() ? $service->reset($token, $password) : null;
        } catch (\Throwable) {
            // A failed acknowledgement cannot tell us whether the change committed.
            return $this->resetUnavailable(true);
        }
        if ($complete === null) return $this->resetUnavailable();
        if (!$complete) return $this->expiredLink();
        FlashMessages::add('success', 'Your password has been changed. Sign in with the new password.');
        return $this->private($this->app->redirect('/login'));
    }

    private function resetForm(string $token, ?string $error = null): Response
    {
        try {
            $service = $this->service();
            $valid = $service->available() ? $service->valid($token) : null;
        } catch (\Throwable) {
            return $this->resetUnavailable();
        }
        if ($valid === null) return $this->resetUnavailable();
        if (!$valid) return $this->expiredLink();
        return $this->private($this->app->render('auth/reset-password',
            ['reset_token' => $token, 'reset_valid' => true, 'reset_error' => $error], $error === null ? 200 : 422));
    }

    private function expiredLink(): Response
    {
        return $this->private($this->app->render('auth/reset-password', ['reset_valid' => false], 410));
    }

    private function resetUnavailable(bool $changeUnconfirmed = false): Response
    {
        $contact = PublicSupportContact::fromConfiguration($this->app->config('public_support_email'));
        return $this->private($this->app->render('auth/reset-password', [
            'reset_valid' => false,
            'reset_unavailable' => true,
            'publicSupportContact' => $contact,
            'reset_error' => $changeUnconfirmed
                ? 'We couldn’t confirm your password change. Try signing in with the new password. If that doesn’t work, reopen the link from your email later.'
                : 'We can’t check your link right now. Reopen the link from your email later.',
        ], 503));
    }

    private function service(): AccountPasswordRecovery
    {
        return $this->recovery ?? AccountPasswordRecovery::fromApplication($this->app);
    }

    private function input(Request $request, string $key): string
    {
        return self::stringValue($request->input($key));
    }

    private static function stringValue(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function private(Response $response): Response
    {
        return $response->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
