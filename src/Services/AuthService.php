<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;

class AuthService
{
    /** @var array<mixed> */
    private ?array $user = null;
    /** @var array<mixed>|null */
    private ?array $supportUser = null;

    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @return array<mixed>
     */
    public function user(): ?array
    {
        return $this->supportUser ?? $this->realUser();
    }

    /** @return array<mixed>|null */
    private function realUser(): ?array
    {
        if ($this->user !== null) {
            return $this->user;
        }

        $userId = $_SESSION['auth_user_id'] ?? null;

        if (!$userId) {
            return null;
        }

        $statement = $this->app->db()->pdo()->prepare(
            'SELECT u.id, u.customer_id, u.name, u.email, u.is_active, u.auth_generation, c.name AS customer_name,
                    GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ",") AS role_names
             FROM users u
             LEFT JOIN customers c ON c.id = u.customer_id
             LEFT JOIN user_roles ur ON ur.user_id = u.id
             LEFT JOIN roles r ON r.id = ur.role_id
             WHERE u.id = :id
             GROUP BY u.id, u.customer_id, u.name, u.email, u.is_active, u.auth_generation, c.name'
        );
        $statement->execute(['id' => $userId]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$user || !(bool) $user['is_active'] || (int) ($_SESSION['auth_generation'] ?? 0) !== (int) $user['auth_generation']) {
            unset($_SESSION['auth_user_id'], $_SESSION['auth_generation'], $_SESSION['admin_customer_preview'], $_SESSION['admin_customer_create_nonce'], $_SESSION[CustomerSupportGrants::SESSION_KEY]);

            return null;
        }

        $user['roles'] = $user['role_names'] !== null ? explode(',', (string) $user['role_names']) : [];
        unset($user['role_names']);

        $this->user = $user;

        return $this->user;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Refresh current activation, membership and names for account mutations.
     * @return array<mixed>|null
     */
    public function refreshUser(): ?array
    {
        $this->user = null;
        return $this->user();
    }

    /** @return array<mixed>|null */
    public function refreshRealUser(): ?array
    {
        $this->user = null;
        return $this->realUser();
    }

    public function inCustomerSupport(): bool
    {
        return $this->supportUser !== null;
    }

    /** @param array<mixed> $customer @param callable():\App\Http\Response $operation */
    public function renderInCustomerSupport(array $customer, callable $operation): \App\Http\Response
    {
        if ($this->supportUser !== null || ($customer['roles'] ?? null) !== ['customer']) {
            throw new \LogicException('Invalid support identity.');
        }
        $this->supportUser = $customer;
        try {
            return $operation();
        } finally {
            $this->supportUser = null;
        }
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->user()['roles'] ?? [], true);
    }

    public function attempt(string $email, string $password): bool
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT id, password_hash, is_active, auth_generation FROM users WHERE email = :email LIMIT 1'
        );
        $statement->execute(['email' => strtolower(trim($email))]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$user || !(bool) $user['is_active']) {
            return false;
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            return false;
        }

        unset($_SESSION['admin_customer_preview'], $_SESSION['admin_customer_create_nonce'], $_SESSION[CustomerSupportGrants::SESSION_KEY]);
        $_SESSION['auth_user_id'] = (int) $user['id'];
        $_SESSION['auth_generation'] = (int) $user['auth_generation'];
        $this->user = null;

        return true;
    }

    public function logout(): void
    {
        $userId = (int) ($_SESSION['auth_user_id'] ?? 0);
        try {
            if ($userId > 0) {
                (new \App\SupportDesk\DeviceSessions($this->app->db()->pdo()))->revokeForPlatformLogout($userId);
            }
        } finally {
            unset($_SESSION['auth_user_id'], $_SESSION['auth_generation'], $_SESSION['admin_customer_preview'], $_SESSION['admin_customer_create_nonce'], $_SESSION[CustomerSupportGrants::SESSION_KEY]);
            $this->user = null;
        }
    }

    /**
     * @return array<mixed>
     */
    public function registerCustomer(string $companyName, string $fullName, string $email, string $password): array
    {
        $pdo = $this->app->db()->pdo();

        $check = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $check->execute(['email' => strtolower(trim($email))]);

        if ($check->fetchColumn()) {
            throw new RegistrationConflict();
        }

        $pdo->beginTransaction();

        try {
            $customerStatement = $pdo->prepare(
                'INSERT INTO customers (name, billing_email, status, created_at, updated_at)
                 VALUES (:name, :billing_email, :status, NOW(), NOW())'
            );
            $customerStatement->execute([
                'name' => trim($companyName),
                'billing_email' => strtolower(trim($email)),
                'status' => 'active',
            ]);

            $customerId = (int) $pdo->lastInsertId();

            $userStatement = $pdo->prepare(
                'INSERT INTO users (customer_id, name, email, password_hash, is_active, created_at, updated_at)
                 VALUES (:customer_id, :name, :email, :password_hash, 1, NOW(), NOW())'
            );
            $userStatement->execute([
                'customer_id' => $customerId,
                'name' => trim($fullName),
                'email' => strtolower(trim($email)),
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);

            $userId = (int) $pdo->lastInsertId();

            $roleStatement = $pdo->prepare('SELECT id FROM roles WHERE name = :name LIMIT 1');
            $roleStatement->execute(['name' => 'customer']);
            $customerRoleId = (int) $roleStatement->fetchColumn();

            $assignStatement = $pdo->prepare(
                'INSERT INTO user_roles (user_id, role_id, created_at) VALUES (:user_id, :role_id, NOW())'
            );
            $assignStatement->execute([
                'user_id' => $userId,
                'role_id' => $customerRoleId,
            ]);

            $this->app->audit()->log(
                null,
                'customer.registered',
                'customer',
                $customerId,
                ['user_id' => $userId, 'email' => strtolower(trim($email))]
            );

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }

        unset($_SESSION['admin_customer_preview'], $_SESSION['admin_customer_create_nonce'], $_SESSION[CustomerSupportGrants::SESSION_KEY]);
        $_SESSION['auth_user_id'] = $userId;
        $_SESSION['auth_generation'] = 0;
        $this->user = null;

        return $this->user() ?? [];
    }
}
