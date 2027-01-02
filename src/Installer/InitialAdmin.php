<?php

declare(strict_types=1);
namespace App\Installer;

use App\Services\PlatformSuperAdmin;
use PDO;
use RuntimeException;

/** Initial identity only: never resets an existing account or seeds demo users. */
final class InitialAdmin
{
    public static function email(string $value): string
    {
        $value = strtolower(trim($value));
        if (strlen($value) > 254 || !filter_var($value, FILTER_VALIDATE_EMAIL)
            || preg_match('/[\x00-\x20\x7f]/', $value)) {
            throw new RuntimeException('Enter a valid admin email (your sign-in name).');
        }
        return $value;
    }

    public static function hash(string $password): string
    {
        // bcrypt truncates at72 bytes: fail instead of silently weakening a long password.
        if (strlen($password) < 14 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new RuntimeException('Use a password of14–72 bytes without NUL characters.');
        }
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /** @return array{email:string, password_hash:string} */
    public static function identity(string $json): array
    {
        $data = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_string($data['email'] ?? null) || !is_string($data['password_hash'] ?? null)
            || count($data) !== 2 || !preg_match('/^\$2y\$12\$[.\/A-Za-z0-9]{53}$/D', $data['password_hash'])) {
            throw new RuntimeException('Invalid private bootstrap identity.');
        }
        return ['email' => self::email($data['email']), 'password_hash' => $data['password_hash']];
    }

    /** Confirm the committed installation in one read. Never adopt an unbound account. */
    public static function verify(PDO $pdo, string $expectedEmail): void
    {
        $expectedEmail = self::email($expectedEmail);
        // Match AuthService::hasRole byte for byte even on a case-insensitive database.
        $owner = $pdo->query("SELECT u.email
            FROM platform_owner o
            JOIN users u ON u.id = o.user_id
            JOIN user_roles ur ON ur.user_id = u.id
            JOIN roles r ON r.id = ur.role_id
            WHERE o.singleton = 1 AND u.id = (SELECT MIN(id) FROM users)
              AND u.is_active = 1 AND HEX(r.name) = HEX('admin')");
        if ($owner === false || $owner->fetchColumn() !== $expectedEmail) {
            throw new RuntimeException('The initial platform owner could not be confirmed.');
        }
    }

    /** @param array{email:string,password_hash:string} $identity */
    public static function create(PDO $pdo, array $identity): void
    {
        $identity = self::identity(json_encode($identity, JSON_THROW_ON_ERROR));
        // Fresh install only; restart must never silently reset/promote an existing user.
        $existing = $pdo->query('SELECT COUNT(*) FROM users');
        if ($existing === false) { throw new RuntimeException('Cannot verify an empty user table.'); }
        if ((int)$existing->fetchColumn() !== 0) {
            throw new RuntimeException('Users already exist; bootstrap refuses to change accounts.');
        }
        $pdo->beginTransaction();
        try {
            $pdo->exec("INSERT IGNORE INTO roles (name) VALUES ('customer'), ('staff'), ('admin')");
            $q = $pdo->prepare('INSERT INTO customers (name,billing_email,status,created_at,updated_at) VALUES (?, ?, ?, NOW(), NOW())');
            $q->execute(['SiteCritter Administrator', $identity['email'], 'active']);
            $customerId = (int)$pdo->lastInsertId();
            $q = $pdo->prepare('INSERT INTO users (customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())');
            $q->execute([$customerId, 'SiteCritter Administrator', $identity['email'], $identity['password_hash']]);
            $userId = (int)$pdo->lastInsertId();
            $q = $pdo->prepare("INSERT INTO user_roles (user_id,role_id,created_at)
                SELECT ?, id, NOW() FROM roles WHERE HEX(name) IN (HEX('admin'), HEX('staff'))");
            $q->execute([$userId]);
            if ($q->rowCount() !== 2) { throw new RuntimeException('Initial administrator role assignment failed.'); }
            PlatformSuperAdmin::bindFirstActiveAdmin($pdo, $userId, $identity['email'], true);
            if (!$pdo->commit()) { throw new RuntimeException('Initial account commit not confirmed.'); }
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }
}
