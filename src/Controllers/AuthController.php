<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\RegistrationConflict;

class AuthController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function showLogin(Request $request): Response
    {
        sanitize_old_input();
        return $this->app->render('auth/login');
    }

    public function login(Request $request): Response
    {
        sanitize_old_input();
        if (!verify_csrf($this->stringInput($request, '_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/login');
        }

        remember_input($request->only(['email']));
        $email = strtolower(trim($this->stringInput($request, 'email')));
        $rateLimit = $this->loginRateLimitSettings();
        $scope = $this->loginRateLimitScope($request, $email);
        $rateLimitState = $this->app->rateLimiter()->inspect(
            'auth.login',
            $scope,
            $rateLimit['attempts'],
            $rateLimit['window_seconds'],
            $rateLimit['lockout_seconds']
        );

        if ($rateLimitState['limited']) {
            flash('danger', $this->lockoutMessage('sign in', (int) $rateLimitState['retry_after_seconds']));

            return $this->app->redirect('/login');
        }

        try {
            $success = $this->app->auth()->attempt($email, $this->stringInput($request, 'password'));
        } catch (\Throwable) {
            flash('danger', 'Sign in could not be completed. Please try again.');
            return $this->app->redirect('/login');
        }

        if (!$success) {
            $this->app->rateLimiter()->recordFailure(
                'auth.login',
                $scope,
                $rateLimit['attempts'],
                $rateLimit['window_seconds'],
                $rateLimit['lockout_seconds']
            );
            flash('danger', 'Invalid email or password.');

            return $this->app->redirect('/login');
        }

        $this->app->rateLimiter()->clear('auth.login', $scope);
        clear_old_input();

        return $this->forgetSupportCookie($this->app->auth()->hasRole('admin')
            ? $this->app->redirect('/admin')
            : $this->app->redirect('/dashboard'));
    }

    public function showRegister(Request $request): Response
    {
        sanitize_old_input();
        return $this->app->render('auth/register');
    }

    public function register(Request $request): Response
    {
        sanitize_old_input();
        if (!verify_csrf($this->stringInput($request, '_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/register');
        }

        remember_input($request->only(['company_name', 'full_name', 'email']));

        $companyName = trim($this->stringInput($request, 'company_name'));
        $fullName = trim($this->stringInput($request, 'full_name'));
        $email = strtolower(trim($this->stringInput($request, 'email')));
        $password = $this->stringInput($request, 'password');
        $rateLimit = $this->registerRateLimitSettings();
        $scope = $this->registerRateLimitScope($request, $email);
        $rateLimitState = $this->app->rateLimiter()->inspect(
            'auth.register',
            $scope,
            $rateLimit['attempts'],
            $rateLimit['window_seconds'],
            $rateLimit['lockout_seconds']
        );

        if ($rateLimitState['limited']) {
            flash('danger', $this->lockoutMessage('registration', (int) $rateLimitState['retry_after_seconds']));

            return $this->app->redirect('/register');
        }

        if ($companyName === '' || $fullName === '' || $email === '' || strlen($password) < 10) {
            $this->app->rateLimiter()->recordFailure(
                'auth.register',
                $scope,
                $rateLimit['attempts'],
                $rateLimit['window_seconds'],
                $rateLimit['lockout_seconds']
            );
            flash('danger', 'Provide company name, full name, email, and a password of at least 10 characters.');

            return $this->app->redirect('/register');
        }

        try {
            $this->app->auth()->registerCustomer($companyName, $fullName, $email, $password);
        } catch (\Throwable $exception) {
            $this->app->rateLimiter()->recordFailure(
                'auth.register',
                $scope,
                $rateLimit['attempts'],
                $rateLimit['window_seconds'],
                $rateLimit['lockout_seconds']
            );
            flash('danger', $exception instanceof RegistrationConflict
                ? $exception->getMessage()
                : 'Account creation could not be confirmed. Try signing in, or contact support before retrying.');

            return $this->app->redirect('/register');
        }

        $this->app->rateLimiter()->clear('auth.register', $scope);
        clear_old_input();
        flash('success', 'Account created. You can now purchase your first website plan.');

        return $this->forgetSupportCookie($this->app->redirect('/catalog'));
    }

    public function logout(Request $request): Response
    {
        sanitize_old_input();
        if (!verify_csrf($this->stringInput($request, '_csrf'))) {
            flash('danger', 'Sign out could not be completed. Please try again.');
            return $this->app->redirect('/');
        }

        try {
            $this->app->auth()->logout();
            flash('success', 'You have been signed out.');
        } catch (\Throwable) {
            // The auth service ends the platform session even if support revocation fails.
            flash('danger', 'Signed out of SiteCritter, but remembered support access could not be confirmed as revoked. Sign in again to review your remembered devices.');
        }
        clear_old_input();
        return $this->forgetSupportCookie($this->app->redirect('/'));
    }

    private function forgetSupportCookie(Response $response): Response
    {
        return $response->withHeaders(['Set-Cookie' => \App\SupportDesk\DeviceSessions::CLEAR_COOKIE]);
    }

    private function stringInput(Request $request, string $key): string
    {
        $value = $request->input($key);
        return is_string($value) ? $value : '';
    }

    /**
     * @return array{attempts: int, window_seconds: int, lockout_seconds: int}
     */
    private function loginRateLimitSettings(): array
    {
        return [
            'attempts' => max(1, (int) $this->app->config('security.auth_rate_limit.login_attempts', 6)),
            'window_seconds' => max(1, (int) $this->app->config('security.auth_rate_limit.login_window_seconds', 900)),
            'lockout_seconds' => max(1, (int) $this->app->config('security.auth_rate_limit.login_lockout_seconds', 900)),
        ];
    }

    /**
     * @return array{attempts: int, window_seconds: int, lockout_seconds: int}
     */
    private function registerRateLimitSettings(): array
    {
        return [
            'attempts' => max(1, (int) $this->app->config('security.auth_rate_limit.register_attempts', 5)),
            'window_seconds' => max(1, (int) $this->app->config('security.auth_rate_limit.register_window_seconds', 3_600)),
            'lockout_seconds' => max(1, (int) $this->app->config('security.auth_rate_limit.register_lockout_seconds', 3_600)),
        ];
    }

    private function loginRateLimitScope(Request $request, string $email): string
    {
        $normalizedEmail = $email !== '' ? $email : 'unknown';

        return 'ip=' . $request->ip() . '|email=' . $normalizedEmail;
    }

    private function registerRateLimitScope(Request $request, string $email): string
    {
        $normalizedEmail = $email !== '' ? $email : 'unknown';

        return 'ip=' . $request->ip() . '|email=' . $normalizedEmail;
    }

    private function lockoutMessage(string $workflow, int $retryAfterSeconds): string
    {
        if ($retryAfterSeconds < 60) {
            return 'Too many ' . $workflow . ' attempts. Please try again in under one minute.';
        }

        $minutes = (int) ceil($retryAfterSeconds / 60);

        if ($minutes === 1) {
            return 'Too many ' . $workflow . ' attempts. Please try again in about 1 minute.';
        }

        return 'Too many ' . $workflow . ' attempts. Please try again in about ' . $minutes . ' minutes.';
    }
}
