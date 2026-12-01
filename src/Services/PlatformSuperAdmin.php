<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

final class PlatformSuperAdmin
{
    public const OWNER = 'owner';
    public const DELEGATE = 'delegate';

    public function __construct(private readonly Application $app)
    {
    }

    /** @phpstan-impure Reads the current session, which can change during a request. */
    public static function isDirectSession(): bool
    {
        return !isset($_SESSION['customer_support_session']) && !isset($_SESSION['admin_customer_preview']);
    }

    /** @phpstan-impure Refreshes authentication and reads mutable authority records. */
    public function currentAccess(): ?string
    {
        if (!self::isDirectSession()) {
            return null;
        }
        try {
            return $this->accessFor($this->app->auth()->refreshUser());
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * @param array<mixed>|null $user
     * @phpstan-impure Reads current database grants and session state.
     */
    public function accessFor(?array $user): ?string
    {
        $id = self::id($user['id'] ?? null);
        if ($id === null || !self::isDirectSession()) {
            return null;
        }
        try {
            $pdo = $this->app->db()->pdo();
            $owner = self::ownerId($pdo);
            if ($owner === null) {
                return null;
            }
            $query = $pdo->prepare('SELECT is_active FROM users WHERE id = ?');
            $query->execute([$id]);
            if (!(bool) $query->fetchColumn()) {
                return null;
            }
            if ($owner === $id) {
                return self::OWNER;
            }
            if (!in_array('admin', (array) ($user['roles'] ?? []), true) || !self::isAdmin($pdo, $id)) {
                return null;
            }
            $query = $pdo->prepare('SELECT 1 FROM platform_super_admin_grants WHERE user_id = ?');
            $query->execute([$id]);
            return $query->fetchColumn() ? self::DELEGATE : null;
        } catch (RuntimeException) {
            return null;
        }
    }

    public static function id(mixed $raw): ?int
    {
        if (!is_string($raw) && !is_int($raw)) {
            return null;
        }
        $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    public static function ownerId(PDO $pdo, bool $lock = false): ?int
    {
        $suffix = $lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        return self::id(self::requiredQuery($pdo, 'SELECT user_id FROM platform_owner WHERE singleton = 1' . $suffix)->fetchColumn());
    }

    /** @return array{first_user_id:?int,active:bool,admin:bool,binding:string} */
    public static function firstAccountStatus(PDO $pdo): array
    {
        $row = self::requiredQuery($pdo, "SELECT u.id, u.is_active, EXISTS (
            SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id
            WHERE ur.user_id = u.id AND r.name = 'admin'
        ) AS is_admin FROM users u ORDER BY u.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $firstId = is_array($row) ? self::id($row['id']) : null;
        try {
            $ownerId = self::ownerId($pdo);
            $binding = $ownerId === null ? 'unbound' : ($ownerId === $firstId ? 'bound-to-first' : 'mismatch');
        } catch (RuntimeException) {
            $binding = 'unavailable';
        }
        return [
            'first_user_id' => $firstId,
            'active' => is_array($row) && (bool) $row['is_active'],
            'admin' => is_array($row) && (bool) $row['is_admin'],
            'binding' => $binding,
        ];
    }

    /** Called only in the private installation transaction or confirmed CLI adoption. */
    public static function bindFirstActiveAdmin(PDO $pdo, int $expectedId, string $expectedEmail, bool $apply): void
    {
        if (!$pdo->inTransaction() || $expectedId < 1 || $expectedEmail === '') {
            throw new RuntimeException('Owner binding requires a verified account and owned transaction.');
        }
        // Require the singleton migration and serialize any competing adoptions.
        $row = self::requiredQuery($pdo, 'SELECT singleton, user_id FROM platform_owner WHERE singleton = 1'
            . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''))->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RuntimeException('Apply the owner-binding migration first.');
        }
        $first = self::requiredQuery($pdo, 'SELECT id, email, is_active FROM users ORDER BY id LIMIT 1'
            . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''))->fetch(PDO::FETCH_ASSOC);
        if (!is_array($first) || (int) $first['id'] !== $expectedId || !(bool) $first['is_active']
            || strcasecmp((string) $first['email'], $expectedEmail) !== 0 || !self::isAdmin($pdo, $expectedId)) {
            throw new RuntimeException('The expected account is not the first active administrator; no binding changed.');
        }
        if ($row['user_id'] !== null) {
            if ((int) $row['user_id'] !== $expectedId) {
                throw new RuntimeException('An existing owner binding is immutable.');
            }
            return;
        }
        if ($apply) {
            $update = $pdo->prepare('UPDATE platform_owner SET user_id = ?, bound_at = CURRENT_TIMESTAMP WHERE singleton = 1 AND user_id IS NULL');
            $update->execute([$expectedId]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Owner binding was not confirmed.');
            }
        }
    }

    private static function requiredQuery(PDO $db, string $sql): PDOStatement
    {
        $statement = $db->query($sql);
        if (!$statement instanceof PDOStatement) {
            throw new RuntimeException('Platform settings query could not be confirmed.');
        }
        return $statement;
    }

    private static function rollbackIfOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    private static function isAdmin(PDO $pdo, int $userId): bool
    {
        $query = $pdo->prepare("SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? AND r.name = 'admin'");
        $query->execute([$userId]);
        return (bool) $query->fetchColumn();
    }

    public function configuredDisplayName(): ?string
    {
        if (!is_array($this->app->config('db'))) {
            return null;
        }
        try {
            $value = self::requiredQuery($this->app->db()->pdo(), 
                'SELECT display_name FROM platform_public_settings WHERE singleton = 1'
            )->fetchColumn();
            return is_string($value) && self::validDisplayName($value) ? $value : null;
        } catch (RuntimeException) {
            return null;
        }
    }

    public function configuredNameSiloMarkup(): ?int
    {
        try {
            $value = self::requiredQuery($this->app->db()->pdo(), 
                'SELECT namesilo_markup_bps FROM platform_public_settings WHERE singleton = 1'
            )->fetchColumn();
        } catch (\PDOException $error) {
            if (in_array($error->getCode(), ['42S02', '42S22'], true)) {
                // Older deployments may run the disabled-by-default sync before this migration.
                return null;
            }
            throw $error;
        }
        if ($value === null || $value === false) { return null; }
        $points = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10_000]]);
        if ($points === false) { throw new RuntimeException('Stored domain markup is invalid.'); }
        return $points;
    }

    public function changeNameSiloMarkup(string $markup, string $password): void
    {
        $points = NameSiloPricingCache::markupBasisPoints($markup);
        $this->changePublicSetting('namesilo_markup_bps', $points, $password);
    }

    public function changeDisplayName(string $name, string $password): void
    {
        $name = trim($name);
        if (!self::validDisplayName($name)) {
            throw new RuntimeException('Valid platform branding is required.');
        }
        $this->changePublicSetting('display_name', $name, $password);
    }

    /** @param 'display_name'|'namesilo_markup_bps' $field */
    private function changePublicSetting(string $field, string|int $value, string $password): void
    {
        $event = match ($field) {
            'display_name' => 'platform.display_name_changed',
            'namesilo_markup_bps' => 'platform.namesilo_markup_changed',
        };
        if ($password === '' || strlen($password) > 1024 || !self::isDirectSession()) {
            throw new RuntimeException('A direct Super admin session and current password are required.');
        }
        $id = self::id($this->app->auth()->refreshUser()['id'] ?? null);
        if ($id === null) {
            throw new RuntimeException('Super admin access required.');
        }
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Platform settings transaction could not start.');
        }
        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $engines = self::requiredQuery($pdo, "SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
                    AND TABLE_NAME IN ('platform_owner','platform_super_admin_grants','platform_public_settings',
                        'users','roles','user_roles','audit_logs')");
                if ((int) $engines->fetchColumn() !== 7) {
                    throw new RuntimeException('Platform settings require transactional storage.');
                }
            }
            // Both delegates' grant changes and settings writes serialize on this row.
            $owner = self::ownerId($pdo, true);
            if ($owner === null) {
                throw new RuntimeException('Super admin access required.');
            }
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $credential = $pdo->prepare('SELECT is_active, password_hash FROM users WHERE id = ?' . $lock);
            $credential->execute([$id]);
            $actor = $credential->fetch(PDO::FETCH_ASSOC);
            if (!is_array($actor) || !(bool) $actor['is_active'] || !password_verify($password, (string) $actor['password_hash'])) {
                throw new RuntimeException('Current Super admin password was not accepted.');
            }
            if ($owner !== $id) {
                $grant = $pdo->prepare('SELECT 1 FROM platform_super_admin_grants WHERE user_id = ?' . $lock);
                $grant->execute([$id]);
                if (!(bool) $grant->fetchColumn() || !self::isAdmin($pdo, $id)) {
                    throw new RuntimeException('Super admin access required.');
                }
            }
            $row = self::requiredQuery($pdo, "SELECT singleton, {$field} AS value FROM platform_public_settings WHERE singleton = 1" . $lock)->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new RuntimeException('Platform settings need their migration first.');
            }
            if ($row['value'] === null || (string) $row['value'] !== (string) $value) {
                $update = $pdo->prepare("UPDATE platform_public_settings SET {$field} = ?, updated_at = CURRENT_TIMESTAMP WHERE singleton = 1");
                $update->execute([$value]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('Platform setting update could not be confirmed.');
                }
                $this->app->audit()->log($id, $event, 'platform_settings', 1, ['setting' => $field]);
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('Platform settings commit could not be confirmed.');
            }
        } catch (Throwable $error) {
            self::rollbackIfOpen($pdo);
            throw $error;
        }
    }

    public static function validDisplayName(string $name): bool
    {
        return preg_match('/\A[^\p{C}]{1,80}\z/uD', $name) === 1 && preg_match('/\S/u', $name) === 1;
    }

    public function changeGrant(int $target, bool $enable, string $password): void
    {
        if (!self::isDirectSession() || strlen($password) > 1024 || $password === '') {
            throw new RuntimeException('A direct owner session and current password are required.');
        }
        $admin = self::id($this->app->auth()->refreshUser()['id'] ?? null);
        if ($admin === null || $target < 1 || $target === $admin) {
            throw new RuntimeException('The original owner cannot be changed.');
        }
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Role change could not start safely.');
        }
        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $engines = self::requiredQuery($pdo, "SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
                    AND TABLE_NAME IN ('platform_owner','platform_super_admin_grants','users','roles','user_roles','audit_logs')");
                if ((int) $engines->fetchColumn() !== 6) {
                    throw new RuntimeException('Role change requires transactional storage.');
                }
            }
            if (self::ownerId($pdo, true) !== $admin) {
                throw new RuntimeException('Only the original owner can manage Super admins.');
            }
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $query = $pdo->prepare('SELECT is_active, password_hash FROM users WHERE id = ?' . $lock);
            $query->execute([$admin]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || !(bool) $row['is_active'] || !password_verify($password, (string) $row['password_hash'])) {
                throw new RuntimeException('Current owner password was not accepted.');
            }
            if ($enable) {
                $query = $pdo->prepare('SELECT is_active FROM users WHERE id = ?' . $lock);
                $query->execute([$target]);
                if (!(bool) $query->fetchColumn() || !self::isAdmin($pdo, $target)) {
                    throw new RuntimeException('Only an active administrator can receive Super admin access.');
                }
            }
            $query = $pdo->prepare('SELECT 1 FROM platform_super_admin_grants WHERE user_id = ?' . $lock);
            $query->execute([$target]);
            $exists = (bool) $query->fetchColumn();
            if ($exists !== $enable) {
                $statement = $pdo->prepare($enable
                    ? 'INSERT INTO platform_super_admin_grants (user_id, granted_at) VALUES (?, CURRENT_TIMESTAMP)'
                    : 'DELETE FROM platform_super_admin_grants WHERE user_id = ?');
                $statement->execute([$target]);
                if ($statement->rowCount() !== 1) {
                    throw new RuntimeException('Role change could not be confirmed.');
                }
                $this->app->audit()->log($admin, $enable ? 'platform.super_admin_granted' : 'platform.super_admin_revoked', 'user', $target);
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('Role change commit could not be confirmed.');
            }
        } catch (Throwable $error) {
            self::rollbackIfOpen($pdo);
            throw $error;
        }
    }
}
