<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Controllers\AuthController;
use App\Http\Request;
use App\Services\AuthService;

final class AuthPrivacyIdentity extends AuthService
{
    public bool $success = false;
    public bool $admin = false;
    public bool $customer = false;
    /** @var array<mixed>|null */
    public ?array $currentUser = null;
    public int $attempts = 0;
    public int $registrations = 0;
    public int $logouts = 0;
    public ?\Throwable $failure = null;
    public bool $receivedPassword = false;

    public function __construct() {}
    public function user(): ?array { return $this->currentUser; }
    public function hasRole(string $role): bool { return match($role) { 'admin'=>$this->admin, 'customer'=>$this->customer, default=>false }; }
    public function attempt(string $email, string $password): bool
    {
        $this->attempts++;
        $this->receivedPassword = $password === 'SYNTHETIC-AUTH-PRIVATE-PASSWORD';
        if ($this->failure !== null) { throw $this->failure; }
        if ($this->success) { $_SESSION['auth_user_id'] = 7; }
        return $this->success;
    }
    public function registerCustomer(string $companyName, string $fullName, string $email, string $password): array
    {
        $this->registrations++;
        $this->receivedPassword = $password === 'SYNTHETIC-AUTH-PRIVATE-PASSWORD';
        if ($this->failure !== null) { throw $this->failure; }
        $_SESSION['auth_user_id'] = 7;
        return ['id' => 7, 'customer_id' => 3];
    }
    public function logout(): void { $this->logouts++; unset($_SESSION['auth_user_id']); }
}

final class AuthPrivacyApplication extends Application
{
    public AuthPrivacyIdentity $identity;
    public function __construct(string $root, int $limit = 3)
    {
        parent::__construct(['name' => 'Synthetic auth', 'url' => 'https://fixture.invalid',
            'paths' => ['views' => dirname(__DIR__, 2) . '/views', 'storage' => $root],
            'security' => ['auth_rate_limit' => ['login_attempts' => $limit, 'register_attempts' => $limit]]]);
        $this->identity = new AuthPrivacyIdentity();
        foreach (['/login' => ['showLogin', 'login'], '/register' => ['showRegister', 'register']] as $path => [$get, $post]) {
            $this->router()->get($path, [AuthController::class, $get]);
            $this->router()->post($path, [AuthController::class, $post]);
        }
        $this->router()->post('/logout', [AuthController::class, 'logout']);
    }
    public function auth(): AuthService { return $this->identity; }
}

function auth_privacy_response(AuthPrivacyApplication $app, string $path, array $input = [], string $method = 'POST'): array
{
    $response = $app->router()->dispatch(new Request($method, $path, $method === 'GET' ? $input : [], $method === 'POST' ? $input : [], '', ['REMOTE_ADDR' => '192.0.2.51']), $app);
    $value = static fn(string $name): mixed => (new \ReflectionProperty($response, $name))->getValue($response);
    return ['status' => $value('status'), 'body' => $value('body'), 'headers' => $value('headers')];
}

function with_auth_privacy(callable $test, int $limit = 3): void
{
    $previous = $_SESSION ?? [];
    $_SESSION = ['_csrf_token' => 'synthetic-auth-csrf', 'unrelated_cart' => 42];
    $root = sys_get_temp_dir() . '/sitecritter-auth-privacy-' . bin2hex(random_bytes(8));
    mkdir($root, 0700);
    try { $test(new AuthPrivacyApplication($root, $limit), $root); }
    finally {
        $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
        $_SESSION = $previous;
    }
}
