<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

final class PaidAccessWebsite
{
    public const PORTAL_JOINS = ' FROM paid_access_member_portals portal
        INNER JOIN websites w ON w.id = portal.website_id AND w.service_id = portal.service_id
        INNER JOIN services s ON s.id = portal.service_id AND s.customer_id = portal.customer_id
        INNER JOIN plans plan ON plan.id = s.plan_id';
    public const ELIGIBLE = "s.status = 'active' AND s.service_type = 'website_hosting' AND s.parent_hold_service_id IS NULL
        AND plan.builder_enabled <> 0 AND w.builder_enrolled = 1";
    public const MEMBER_JOINS = self::PORTAL_JOINS . ' INNER JOIN paid_access_members m ON m.website_id = w.id';
    public const CURRENT_MEMBER = self::ELIGIBLE . ' AND portal.portal_key = :portal AND m.id = :member AND m.revoked_at IS NULL';

    private const AUTHORITY_TABLES = ['websites', 'services', 'plans', 'paid_access_member_portals', 'paid_access_members'];
    private const OPERATOR_TABLES = ['users', 'user_roles', 'roles', 'audit_logs'];

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array<mixed> */
    public function ownedSite(int $customer, int $service, string $lock = ''): array
    {
        $row = $this->query('SELECT w.id, w.name FROM websites w INNER JOIN services s ON s.id = w.service_id
            INNER JOIN plans plan ON plan.id = s.plan_id WHERE s.id = :service AND s.customer_id = :customer AND ' . self::ELIGIBLE . $lock,
            ['service' => $service, 'customer' => $customer])->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException('Private access is unavailable for this website.', 404);
        }

        return $row;
    }

    /** @return array<mixed>|null */
    public function ownedPortal(int $website, int $customer, int $service, string $lock = ''): ?array
    {
        $row = $this->query('SELECT service_id, customer_id, portal_key FROM paid_access_member_portals WHERE website_id = :website' . $lock,
            ['website' => $website])->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        if ((int) $row['service_id'] !== $service || (int) $row['customer_id'] !== $customer) {
            throw new DomainException('Private access is unavailable for this website.', 404);
        }

        return $row;
    }

    /**
     * @template T
     * @param list<string> $tables
     * @param callable(int, bool): T $write
     * @return T
     */
    public function ownerWrite(int $customer, int $service, int $actor, array $tables, callable $write): mixed
    {
        return $this->transaction([...self::OPERATOR_TABLES, ...$tables], function (string $lock) use ($customer, $service, $actor, $write): mixed {
            PaidAccessActor::requireCurrent($this->app->db()->pdo(), $actor, $customer, $lock);
            $site = $this->ownedSite($customer, $service, $lock);
            $website = (int) $site['id'];
            $portal = $this->ownedPortal($website, $customer, $service, $lock);

            return $write($website, $portal !== null);
        });
    }

    /**
     * @template T
     * @param list<string> $tables
     * @param callable(string): T $write
     * @return T
     */
    public function transaction(array $tables, callable $write): mixed
    {
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Paid access writes require a supported transactional connection.');
        }
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Could not start a paid access transaction.');
        }
        try {
            if ($driver === 'mysql') {
                $this->requireTransactionalTables($pdo, [...self::AUTHORITY_TABLES, ...$tables]);
            }
            $result = $write($driver === 'mysql' ? ' FOR UPDATE' : '');
            if (!$pdo->commit()) {
                throw new RuntimeException('Could not confirm the paid access write.');
            }

            return $result;
        } catch (Throwable $error) {
            $this->rollBack($pdo, $error);
            throw $error;
        }
    }

    /** @param list<string> $tables */
    private function requireTransactionalTables(PDO $pdo, array $tables): void
    {
        // Guard identifier interpolation and keep metadata locks through commit.
        foreach ($tables as $table) {
            if (preg_match('/\A[a-z_]+\z/D', $table) !== 1) {
                throw new RuntimeException('Invalid paid access table binding.');
            }
        }
        $this->app->db()->query('SELECT 1 FROM ' . implode(', ', $tables) . ' LIMIT 0')->closeCursor();
        $names = "'" . implode("','", $tables) . "'";
        $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
            AND ENGINE = 'InnoDB' AND TABLE_NAME IN ($names)");
        if ($engines === false || (int) $engines->fetchColumn() !== count($tables)) {
            throw new RuntimeException('Paid access writes require InnoDB tables.');
        }
    }

    private function rollBack(PDO $pdo, Throwable $error): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) {
            throw new RuntimeException('Could not confirm the paid access rollback.', 0, $error);
        }
    }

    /** @param array<string, int|string|null> $parameters */
    public function query(string $sql, array $parameters): PDOStatement
    {
        $query = $this->app->db()->pdo()->prepare($sql);
        foreach ($parameters as $key => $value) {
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_int($value) => PDO::PARAM_INT,
                $key === 'content' => PDO::PARAM_LOB,
                default => PDO::PARAM_STR,
            };
            $query->bindValue($key, $value, $type);
        }
        $query->execute();

        return $query;
    }
}
