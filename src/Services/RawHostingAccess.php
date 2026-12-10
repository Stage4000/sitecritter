<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

final class RawHostingAccess
{
    public function __construct(private readonly Application $app) {}

    public function approved(int $customerId): bool
    {
        $query = $this->app->db()->pdo()->prepare('SELECT 1 FROM customer_raw_hosting_access WHERE customer_id = ?');
        $query->execute([$customerId]);
        return $query->fetchColumn() !== false;
    }

    /** @return array{approved:bool,receipt:string}|null */
    public function review(int $customerId): ?array
    {
        $query = $this->app->db()->pdo()->prepare('SELECT c.status, c.raw_hosting_approval_revision,
            EXISTS(SELECT 1 FROM customer_raw_hosting_access a WHERE a.customer_id = c.id) AS approved
            FROM customers c WHERE c.id = ?');
        $query->execute([$customerId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? [
            'approved' => (int) $row['approved'] === 1,
            'receipt' => self::receipt($customerId, (string) $row['raw_hosting_approval_revision'], (string) $row['status']),
        ] : null;
    }

    private static function receipt(int $customerId, string $version, string $status): string
    {
        // The receipt fences form age; authorization and CSRF are separate checks.
        return hash('sha256', 'raw-hosting-approval:' . $customerId . ':' . $version . ':' . $status);
    }

    /** Eligibility is independent of Builder enrollment and never changes an existing service. */
    public function setApproval(int $customerId, bool $approved, string $receipt): bool
    {
        $actor = $this->app->auth()->refreshUser();
        $actorId = PlatformSuperAdmin::id($actor['id'] ?? null);
        if ($customerId < 1 || $actorId === null || !PlatformSuperAdmin::isDirectSession()
            || !in_array('admin', $actor['roles'] ?? [], true)) {
            throw new RuntimeException('Direct administrator access is required.');
        }
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Raw hosting approval could not be started.');
        }

        try {
            $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
            if ($mysql) {
                $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
                    AND TABLE_NAME IN ('customers', 'customer_raw_hosting_access', 'audit_logs')");
                if (!$engines instanceof \PDOStatement || (int) $engines->fetchColumn() !== 3) {
                    throw new RuntimeException('Raw hosting approval requires transactional approval and audit storage.');
                }
            }
            $lock = $mysql ? ' FOR UPDATE' : '';
            $customer = $pdo->prepare('SELECT status, raw_hosting_approval_revision FROM customers WHERE id = ?' . $lock);
            $customer->execute([$customerId]);
            $row = $customer->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || ($approved && $row['status'] !== 'active')) {
                throw new RuntimeException('Only an active customer can receive raw hosting approval.');
            }
            if (!hash_equals(self::receipt($customerId, (string) $row['raw_hosting_approval_revision'], (string) $row['status']), $receipt)) {
                throw new RuntimeException('Raw hosting approval changed since you opened this page. Review the current status before trying again.');
            }
            $existing = $pdo->prepare('SELECT 1 FROM customer_raw_hosting_access WHERE customer_id = ?' . $lock);
            $existing->execute([$customerId]);
            if (($existing->fetchColumn() !== false) === $approved) {
                $pdo->rollBack();
                return false;
            }
            $change = $approved
                ? $pdo->prepare('INSERT INTO customer_raw_hosting_access (customer_id, approved_by, approved_at) VALUES (?, ?, CURRENT_TIMESTAMP)')
                : $pdo->prepare('DELETE FROM customer_raw_hosting_access WHERE customer_id = ?');
            $change->execute($approved ? [$customerId, $actorId] : [$customerId]);
            if ($change->rowCount() !== 1) {
                throw new RuntimeException('Raw hosting approval changed. Reload and try again.');
            }
            $bump = $pdo->prepare('UPDATE customers SET raw_hosting_approval_revision = raw_hosting_approval_revision + 1
                WHERE id = ? AND raw_hosting_approval_revision = ?');
            $bump->execute([$customerId, $row['raw_hosting_approval_revision']]);
            if ($bump->rowCount() !== 1) {
                throw new RuntimeException('Raw hosting approval changed. Reload and try again.');
            }
            $this->app->audit()->log($actorId, $approved ? 'hosting.raw_access_granted' : 'hosting.raw_access_revoked',
                'customer', $customerId);
            if (!$pdo->commit()) {
                throw new RuntimeException('Raw hosting approval could not be confirmed.');
            }
            return true;
        } catch (\Throwable $error) {
            self::rollbackIfOpen($pdo);
            throw $error;
        }
    }

    private static function rollbackIfOpen(PDO $pdo): void
    {
        // A deadlock can already roll back the transaction before control reaches the catch.
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
