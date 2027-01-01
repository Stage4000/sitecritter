<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\RegistrationConflict;
use App\Services\CatalogService;
use App\Services\SignupName;
use App\Services\PublicPlanComparison;

class AuthController
{
    public function __construct(private readonly Application $app)
    {
    }

    /** @psalm-api HTTP route registered in bootstrap/app.php. */
    public function showLogin(Request $request): Response
    {
        sanitize_old_input();
        if (($signedIn = $this->signedInDestination($request, true)) !== null) return $signedIn;
        $context = $this->signupContext($request);
        return $this->app->render('auth/login', $context + [
            'support_return' => $this->supportReturn($request),
            'publicSupportContact' => \App\Services\PublicSupportContact::fromConfiguration($this->app->config('public_support_email')),
        ]);
    }

    /** @psalm-api HTTP route registered in bootstrap/app.php. */
    public function login(Request $request): Response
    {
        sanitize_old_input();
        if (!CsrfToken::verify($this->stringInput($request, '_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect($this->loginPath($request));
        }
        if (($signedIn = $this->signedInDestination($request, true)) !== null) return $signedIn;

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
            FlashMessages::add('danger', $this->lockoutMessage('sign in', $rateLimitState['retry_after_seconds']));

            return $this->app->redirect($this->loginPath($request));
        }

        try {
            $success = $this->app->auth()->attempt($email, $this->stringInput($request, 'password'));
        } catch (\Throwable) {
            FlashMessages::add('danger', 'Sign in could not be completed. Please try again.');
            return $this->app->redirect($this->loginPath($request));
        }

        if (!$success) {
            $this->app->rateLimiter()->recordFailure(
                'auth.login',
                $scope,
                $rateLimit['attempts'],
                $rateLimit['window_seconds'],
                $rateLimit['lockout_seconds']
            );
            FlashMessages::add('danger', 'Invalid email or password.');

            return $this->app->redirect($this->loginPath($request));
        }

        $this->app->rateLimiter()->clear('auth.login', $scope);
        clear_old_input();

        $admin = $this->app->auth()->hasRole('admin');
        $customer = $this->app->auth()->hasRole('customer');
        $support = $this->supportDestination($request, $admin, $customer);
        if ($support !== null) {
            return $this->forgetSupportCookie($this->app->redirect($support));
        }

        return $this->forgetSupportCookie($admin
            ? $this->app->redirect('/admin')
            : $this->app->redirect(CatalogService::signupPlanId($request->input('plan')) !== null
                ? $this->signupPath('/catalog', $request, true) : '/dashboard'));
    }

    public function showRegister(Request $request): Response
    {
        sanitize_old_input();
        if (($signedIn = $this->signedInDestination($request)) !== null) return $signedIn;
        $context = $this->signupContext($request);
        if ($context['signup_plan_id'] === null) {
            // Direct signup has no choice yet. Keep it usable if rates cannot be loaded.
            try {
                $plans = PublicPlanComparison::fromPlans($this->app->catalog()->listPlans());
                $context['signup_guide'] = ['websites' => $plans['websites'], 'approval' => $plans['approval']];
            } catch (\Throwable) {
                $context['signup_guide'] = null;
            }
        }

        return $this->app->render('auth/register', $context);
    }

    public function register(Request $request): Response
    {
        sanitize_old_input();
        if (!CsrfToken::verify($this->stringInput($request, '_csrf'))) {
            FlashMessages::add('danger', 'Your session expired. Please try again.');

            return $this->app->redirect($this->signupPath('/register', $request));
        }
        if (($signedIn = $this->signedInDestination($request)) !== null) return $signedIn;

        remember_input($request->only(['company_name', 'full_name', 'email']));

        $companyName = trim($this->stringInput($request, 'company_name'), ' ');
        $fullName = trim($this->stringInput($request, 'full_name'), ' ');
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
            FlashMessages::add('danger', $this->lockoutMessage('registration', $rateLimitState['retry_after_seconds']));

            return $this->app->redirect($this->signupPath('/register', $request));
        }

        $issue = match (true) {
            $companyName === '', $fullName === '' => 'Enter your business name and full name.',
            mb_strlen($companyName, 'UTF-8') > 255, mb_strlen($fullName, 'UTF-8') > 255
                => 'Use up to 255 characters for each name.',
            SignupName::issue($companyName) !== null, SignupName::issue($fullName) !== null
                => 'Use plain text for both names. Remove links, HTML or line breaks, then re-enter your password.',
            filter_var($email, FILTER_VALIDATE_EMAIL) === false => 'Enter a complete email address like name@example.com.',
            strlen($password) < 10 => 'Use at least 10 characters for your password.',
            default => null,
        };
        if ($issue !== null) {
            $this->app->rateLimiter()->recordFailure(
                'auth.register',
                $scope,
                $rateLimit['attempts'],
                $rateLimit['window_seconds'],
                $rateLimit['lockout_seconds']
            );
            FlashMessages::add('danger', $issue);

            return $this->app->redirect($this->signupPath('/register', $request));
        }

        // Count valid submissions at the network boundary, even if registration succeeds.
        // Reuse the security limiter's hashed scope and atomic admission; never collect a
        // new account identifier or clear this aggregate on successful signup.
        $admissionAction = 'auth.register.admission';
        $admissionScope = 'ip=' . $request->ip();
        $admissionLimit = max(1, (int) $this->app->config('security.auth_rate_limit.register_admission_attempts', 12));
        if (!$this->app->rateLimiter()->admit($admissionAction, [$admissionScope], $admissionLimit,
            $rateLimit['window_seconds'], $rateLimit['lockout_seconds'])) {
            $admissionState = $this->app->rateLimiter()->inspect($admissionAction, $admissionScope,
                $admissionLimit, $rateLimit['window_seconds'], $rateLimit['lockout_seconds']);
            FlashMessages::add('danger', $admissionState['limited']
                ? $this->lockoutMessage('registration', $admissionState['retry_after_seconds'])
                : 'Registration is temporarily busy. Please try again shortly.');
            return $this->app->redirect($this->signupPath('/register', $request));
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
            FlashMessages::add('danger', $exception instanceof RegistrationConflict
                ? $exception->getMessage()
                : 'Account creation could not be confirmed. Try signing in, or contact support before retrying.');

            return $this->app->redirect($this->signupPath('/register', $request));
        }

        $this->app->rateLimiter()->clear('auth.register', $scope);
        clear_old_input();
        FlashMessages::add('success', 'Account created.');

        return $this->forgetSupportCookie($this->app->redirect($this->signupPath('/catalog', $request, true)));
    }

    public function logout(Request $request): Response
    {
        sanitize_old_input();
        if (!CsrfToken::verify($this->stringInput($request, '_csrf'))) {
            FlashMessages::add('danger', 'Sign out could not be completed. Please try again.');
            return $this->app->redirect('/');
        }

        try {
            $this->app->auth()->logout();
            FlashMessages::add('success', 'You have been signed out.');
        } catch (\Throwable) {
            // The auth service ends the platform session even if support revocation fails.
            FlashMessages::add('danger', 'Signed out of SiteCritter, but remembered support access could not be confirmed as revoked. Sign in again to review your remembered devices.');
        }
        clear_old_input();
        return $this->forgetSupportCookie($this->app->redirect('/'));
    }

    private function forgetSupportCookie(Response $response): Response
    {
        return $response->withHeaders(['Set-Cookie' => \App\SupportDesk\DeviceSessions::CLEAR_COOKIE]);
    }

    /** @return array{signup_plan_id: ?string, signup_plan: array<mixed>|null} */
    private function signupContext(Request $request): array
    {
        $id = CatalogService::signupPlanId($request->input('plan'));
        try { $plan = $id === null ? null : $this->app->catalog()->signupWebsitePlan($id); }
        catch (\Throwable) { $plan = null; }
        return ['signup_plan_id' => $id, 'signup_plan' => $plan];
    }

    private function signupPath(string $path, Request $request, bool $fragment = false): string
    {
        $id = CatalogService::signupPlanId($request->input('plan'));
        return $path . ($id !== null ? '?plan=' . $id . ($fragment ? '#plan-' . $id : '') : '');
    }

    private function supportReturn(Request $request): ?string
    {
        if (CatalogService::signupPlanId($request->input('plan')) !== null) {
            return null;
        }
        return match ($request->input('support_return')) {
            'app' => 'app',
            'admin' => 'admin',
            default => null,
        };
    }

    private function loginPath(Request $request): string
    {
        $support = $this->supportReturn($request);
        return $support === null ? $this->signupPath('/login', $request) : '/login?support_return=' . $support;
    }

    /** Only fixed entry points are allowed. Support still checks live inbox membership. */
    private function supportDestination(Request $request, bool $admin, bool $customer): ?string
    {
        return match ($this->supportReturn($request)) {
            'admin' => $admin ? '/admin/support' : null,
            'app' => $admin || $customer ? '/support/' : null,
            default => null,
        };
    }

    private function signedInDestination(Request $request, bool $allowSupport = false): ?Response
    {
        $user = $this->app->auth()->user();
        if ($user === null) return null;
        $roles = is_array($user['roles'] ?? null) ? $user['roles'] : [];
        $admin = in_array('admin', $roles, true);
        $customer = in_array('customer', $roles, true) && !empty($user['customer_id']);
        $support = $allowSupport ? $this->supportDestination($request, $admin, $customer) : null;
        if ($support !== null) { $path = $support; }
        elseif ($admin) { $path = '/admin'; }
        elseif ($customer) {
            $path = CatalogService::signupPlanId($request->input('plan')) !== null
                ? $this->signupPath('/catalog', $request, true) : '/dashboard';
        } else return null;
        clear_old_input();
        return $this->app->redirect($path);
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
