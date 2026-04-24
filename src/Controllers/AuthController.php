<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use RuntimeException;

class AuthController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function showLogin(Request $request): Response
    {
        return $this->app->render('auth/login');
    }

    public function login(Request $request): Response
    {
        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/login');
        }

        remember_input($request->all());
        $email = strtolower(trim((string) $request->input('email')));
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

        $success = $this->app->auth()->attempt(
            $email,
            (string) $request->input('password')
        );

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

        return $this->app->auth()->hasRole('admin')
            ? $this->app->redirect('/admin')
            : $this->app->redirect('/dashboard');
    }

    public function showRegister(Request $request): Response
    {
        return $this->app->render('auth/register');
    }

    public function register(Request $request): Response
    {
        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/register');
        }

        remember_input($request->all());

        $companyName = trim((string) $request->input('company_name'));
        $fullName = trim((string) $request->input('full_name'));
        $email = strtolower(trim((string) $request->input('email')));
        $password = (string) $request->input('password');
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
        } catch (RuntimeException $exception) {
            $this->app->rateLimiter()->recordFailure(
                'auth.register',
                $scope,
                $rateLimit['attempts'],
                $rateLimit['window_seconds'],
                $rateLimit['lockout_seconds']
            );
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/register');
        }

        $this->app->rateLimiter()->clear('auth.register', $scope);
        clear_old_input();
        flash('success', 'Account created. You can now purchase your first website plan.');

        return $this->app->redirect('/catalog');
    }

    public function logout(Request $request): Response
    {
        if (verify_csrf((string) $request->input('_csrf'))) {
            $this->app->auth()->logout();
        }

        flash('success', 'You have been signed out.');

        return $this->app->redirect('/');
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
