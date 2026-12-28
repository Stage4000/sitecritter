<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

final class CustomerSupportGrants
{
    public const SESSION_KEY = 'customer_support_session';
    public const CONTROL_END = '/admin/customer-support/end';
    private const GRANT_SECONDS = 900;
    private const SESSION_SECONDS = 600;

    public function __construct(private readonly Application $app)
    {
    }

    /** @return list<array<mixed>> */
    public function switchTargets(int $customer): array
    {
        return $this->rows(
            "SELECT u.id, u.name FROM users u JOIN customers c ON c.id = u.customer_id
             WHERE c.id = :customer AND c.status = 'active' AND u.is_active = 1
               AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id AND r.name = 'customer')
               AND NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id AND r.name = 'admin')
             ORDER BY u.id LIMIT 100",
            ['customer' => $customer]
        );
    }

    /** @return array{grant_id:int, admin_id:int, customer_id:int} */
    public function startAdminSwitch(int $admin, int $customer, ?int $target): array
    {
        $session = [];
        $this->transaction(function (PDO $pdo) use ($admin, $customer, $target, &$session): void {
            if ($admin === $target || $this->identity($admin, 'admin', forUpdate: true) === null
                || ($target === null ? $this->workspaceIdentity($customer, true) : $this->identity($target, 'customer', $customer, true)) === null) {
                throw new DomainException('The customer account is unavailable.');
            }
            $now = time();
            $this->write($pdo,
                "INSERT INTO customer_support_grants
                   (customer_id, customer_user_id, admin_user_id, granted_at, expires_at, opened_at, session_expires_at, access_mode)
                 VALUES (:customer, :target, :admin, :started, :expires, :opened, :session_expires, 'admin_switch')",
                ['customer' => $customer, 'target' => $target, 'admin' => $admin, 'started' => $now,
                    'expires' => $now + self::SESSION_SECONDS, 'opened' => $now, 'session_expires' => $now + self::SESSION_SECONDS]
            );
            $id = self::id($pdo->lastInsertId());
            if ($id === null) {
                throw new RuntimeException('The support session could not be recorded.');
            }
            $this->audit($admin, 'customer.support_switch_started', $id, $customer, $target, $admin, 'bounded_site_management');
            $session = ['grant_id' => $id, 'admin_id' => $admin, 'customer_id' => $customer];
        });
        /** @var array{grant_id:int, admin_id:int, customer_id:int} $session */
        return $session;
    }

    /** @return list<array<mixed>> */
    public function forCustomerUser(int $user, int $customer): array
    {
        return $this->rows(
            'SELECT g.id, u.name AS admin_name, g.expires_at, g.opened_at, g.revoked_at, g.ended_at
             FROM customer_support_grants g JOIN users u ON u.id = g.admin_user_id
             WHERE g.customer_user_id = :user AND g.customer_id = :customer ORDER BY g.id DESC LIMIT 12',
            ['user' => $user, 'customer' => $customer]
        );
    }

    /** @return list<array<mixed>> */
    public function readyForAdmin(int $admin, int $customer): array
    {
        return $this->rows(
            'SELECT g.id, u.name AS customer_user_name, g.expires_at
             FROM customer_support_grants g JOIN users u ON u.id = g.customer_user_id
             WHERE g.admin_user_id = :admin AND g.customer_id = :customer AND g.expires_at > :now
               AND g.revoked_at IS NULL AND g.ended_at IS NULL AND g.opened_at IS NULL
             ORDER BY g.id DESC LIMIT 12',
            ['admin' => $admin, 'customer' => $customer, 'now' => time()]
        );
    }

    public function issueCode(int $admin, int $customer): string
    {
        $code = bin2hex(random_bytes(20));
        $this->transaction(function (PDO $pdo) use ($admin, $customer, $code): void {
            $target = $this->rows("SELECT id FROM customers WHERE id = :id AND status = 'active'", ['id' => $customer]);
            if ($target === [] || $this->identity($admin, 'admin') === null) {
                throw new DomainException('The account was not verified.');
            }
            $this->write($pdo,
                'INSERT INTO customer_support_codes (digest, customer_id, admin_user_id, expires_at)
                 VALUES (:digest, :customer, :admin, :expires)',
                ['digest' => hash('sha256', $code), 'customer' => $customer, 'admin' => $admin, 'expires' => time() + self::GRANT_SECONDS]
            );
            $this->app->audit()->log($admin, 'customer.support_code_issued', 'customer', $customer, [
                'scope' => 'read_only_dashboard_and_service_overview',
            ]);
        });
        return $code;
    }

    public function grant(int $customerUser, int $customer, string $code): void
    {
        $this->transaction(function (PDO $pdo) use ($customerUser, $customer, $code): void {
            $now = time();
            $digest = hash('sha256', $code);
            $rows = $this->rows(
                'SELECT admin_user_id FROM customer_support_codes WHERE digest = :digest AND customer_id = :customer
                    AND expires_at > :now AND used_at IS NULL',
                ['digest' => $digest, 'customer' => $customer, 'now' => $now]
            );
            $admin = (int) ($rows[0]['admin_user_id'] ?? 0);
            if ($admin < 1 || $admin === $customerUser || $this->identity($customerUser, 'customer', $customer) === null
                || $this->identity($admin, 'admin') === null) {
                throw new DomainException('This support code is unavailable for this account.');
            }
            $count = $this->write($pdo,
                'UPDATE customer_support_codes SET used_at = :now WHERE digest = :digest AND customer_id = :customer
                    AND expires_at > :check_time AND used_at IS NULL',
                ['digest' => $digest, 'customer' => $customer, 'now' => $now, 'check_time' => $now]
            );
            if ($count !== 1) {
                throw new DomainException('This support code is unavailable for this account.');
            }
            $this->write($pdo,
                'INSERT INTO customer_support_grants
                    (customer_id, customer_user_id, admin_user_id, granted_at, expires_at)
                 VALUES (:customer, :user, :admin, :now, :expires)',
                ['customer' => $customer, 'user' => $customerUser, 'admin' => $admin, 'now' => $now, 'expires' => $now + self::GRANT_SECONDS]
            );
            $this->audit($customerUser, 'customer.support_granted', (int) $pdo->lastInsertId(), $customer, $customerUser, $admin);
        });
    }

    public function revoke(int $grant, int $customerUser, int $customer): void
    {
        $this->transaction(function (PDO $pdo) use ($grant, $customerUser, $customer): void {
            if ($this->identity($customerUser, 'customer', $customer) === null) {
                throw new DomainException('The customer account was not verified.');
            }
            $row = $this->grantRow($grant, $customer, 'customer_user_id', $customerUser);
            if ($row === null || $row['ended_at'] !== null) {
                throw new DomainException('This support grant is unavailable.');
            }
            $count = $this->write($pdo,
                'UPDATE customer_support_grants SET revoked_at = :now WHERE id = :id AND revoked_at IS NULL AND ended_at IS NULL',
                ['id' => $grant, 'now' => time()]
            );
            if ($count === 1) {
                $this->audit($customerUser, 'customer.support_revoked', $grant, $customer, $customerUser, (int) $row['admin_user_id']);
            }
        });
    }

    /** @return array{grant_id:int, admin_id:int, customer_id:int} */
    public function start(int $grant, int $admin, int $customer): array
    {
        $this->transaction(function (PDO $pdo) use ($grant, $admin, $customer): void {
            $row = $this->grantRow($grant, $customer, 'admin_user_id', $admin);
            if ($row === null || $this->identity($admin, 'admin') === null
                || $this->identity((int) $row['customer_user_id'], 'customer', $customer) === null) {
                throw new DomainException('No valid customer grant is available.');
            }
            $now = time();
            $count = $this->write($pdo,
                'UPDATE customer_support_grants SET opened_at = :now, session_expires_at = :session_expiry
                 WHERE id = :id AND admin_user_id = :admin AND customer_id = :customer AND expires_at > :check_time
                   AND revoked_at IS NULL AND ended_at IS NULL AND opened_at IS NULL',
                ['id' => $grant, 'admin' => $admin, 'customer' => $customer, 'now' => $now, 'check_time' => $now,
                    'session_expiry' => min((int) $row['expires_at'], $now + self::SESSION_SECONDS)]
            );
            if ($count !== 1) {
                throw new DomainException('This support grant has expired, was used, or was revoked.');
            }
            $this->audit($admin, 'customer.support_started', $grant, $customer, (int) $row['customer_user_id'], $admin);
        });
        return ['grant_id' => $grant, 'admin_id' => $admin, 'customer_id' => $customer];
    }

    /** @param array{grant_id:int, admin_id:int, customer_id:int} $session
     *  @return array<mixed>|null
     */
    public function admit(array $session, int $admin, bool $forUpdate = false): ?array
    {
        if ($session['admin_id'] !== $admin) {
            return null;
        }
        $row = $this->grantRow($session['grant_id'], $session['customer_id'], 'admin_user_id', $admin, $forUpdate);
        $now = time();
        if ($row === null || $row['revoked_at'] !== null || $row['ended_at'] !== null || $row['opened_at'] === null
            || (int) $row['expires_at'] <= $now || (int) $row['session_expires_at'] <= $now) {
            return null;
        }
        if ($this->identity($admin, 'admin', forUpdate: $forUpdate) === null) {
            return null;
        }
        $mode = $row['access_mode'] ?? 'consent';
        if (!in_array($mode, ['consent', 'admin_switch'], true)) {
            return null;
        }
        if ($row['customer_user_id'] === null) {
            // A workspace grant is a scoped rendering identity, never a platform login.
            $target = $mode === 'admin_switch' ? $this->workspaceIdentity($session['customer_id'], $forUpdate) : null;
        } else {
            $target = $this->identity((int) $row['customer_user_id'], 'customer', $session['customer_id'], $forUpdate);
        }
        return $target !== null ? $target + [
            'support_mode' => $mode,
            'support_ends_at' => min((int) $row['expires_at'], (int) $row['session_expires_at']),
        ] : null;
    }

    /** @param array{grant_id:int, admin_id:int, customer_id:int} $session */
    public function end(array $session, int $admin): void
    {
        if ($session['admin_id'] !== $admin) {
            throw new DomainException('The support session belongs to a different admin.');
        }
        $this->transaction(function (PDO $pdo) use ($session, $admin): void {
            $row = $this->grantRow($session['grant_id'], $session['customer_id'], 'admin_user_id', $admin);
            if ($row === null || $this->identity($admin, 'admin') === null) {
                throw new DomainException('The support session could not be verified.');
            }
            $count = $this->write($pdo,
                'UPDATE customer_support_grants SET ended_at = :now WHERE id = :id AND opened_at IS NOT NULL AND ended_at IS NULL',
                ['id' => $session['grant_id'], 'now' => time()]
            );
            if ($count === 1) {
                $switch = ($row['access_mode'] ?? 'consent') === 'admin_switch';
                $this->audit($admin, $switch ? 'customer.support_switch_ended' : 'customer.support_ended',
                    $session['grant_id'], $session['customer_id'], self::id($row['customer_user_id']), $admin,
                    $switch ? 'bounded_site_management' : 'read_only_dashboard_and_service_overview');
            }
        });
    }

    /** @return array{grant_id:int, admin_id:int, customer_id:int}|null */
    public static function session(): ?array
    {
        $raw = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($raw)) {
            return null;
        }
        $grant = self::id($raw['grant_id'] ?? null);
        $admin = self::id($raw['admin_id'] ?? null);
        $customer = self::id($raw['customer_id'] ?? null);
        return $grant !== null && $admin !== null && $customer !== null ? ['grant_id' => $grant, 'admin_id' => $admin, 'customer_id' => $customer] : null;
    }

    public static function id(mixed $raw): ?int
    {
        if ((!is_string($raw) && !is_int($raw)) || strlen((string) $raw) > strlen((string) PHP_INT_MAX)
            || preg_match('/\A[1-9][0-9]*\z/', (string) $raw) !== 1) {
            return null;
        }
        $result = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $result === false ? null : $result;
    }

    /** @return array<mixed>|null */
    private function identity(int $id, string $role, ?int $customer = null, bool $forUpdate = false): ?array
    {
        $bindings = ['user_id' => $id, 'role' => $role];
        $scope = '';
        $lock = $forUpdate && $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        if ($lock !== '') {
            // Pin existing role assignments and this user's role-key range during a draft write.
            $this->rows('SELECT role_id FROM user_roles WHERE user_id = :id FOR UPDATE', ['id' => $id]);
        }
        if ($customer !== null) {
            $bindings['customer'] = $customer;
            $scope = " AND u.customer_id = :customer AND c.status = 'active'
                AND NOT EXISTS (SELECT 1 FROM user_roles ur2 JOIN roles r2 ON r2.id = ur2.role_id
                    WHERE ur2.user_id = u.id AND r2.name = 'admin')";
        }
        $rows = $this->rows(
            'SELECT u.id, u.customer_id, u.name, c.name AS customer_name
             FROM users u LEFT JOIN customers c ON c.id = u.customer_id
             WHERE u.id = :user_id AND u.is_active = 1
               AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                           WHERE ur.user_id = u.id AND r.name = :role)' . $scope . $lock,
            $bindings
        );
        return isset($rows[0]) ? $rows[0] + ['roles' => [$role]] : null;
    }

    /** @return array{id:null,customer_id:mixed,name:mixed,customer_name:mixed,roles:list<string>}|null */
    private function workspaceIdentity(int $customer, bool $forUpdate): ?array
    {
        $lock = $forUpdate && $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $row = $this->rows(
            "SELECT id AS customer_id, name, name AS customer_name FROM customers WHERE id = :customer AND status = 'active'" . $lock,
            ['customer' => $customer]
        )[0] ?? null;
        return $row === null ? null : [
            'id' => null, 'customer_id' => $row['customer_id'], 'name' => $row['name'],
            'customer_name' => $row['customer_name'], 'roles' => ['customer'],
        ];
    }

    /**
     * @param 'customer_user_id'|'admin_user_id' $actorColumn
     * @return array<mixed>|null
     */
    private function grantRow(int $grant, int $customer, string $actorColumn, int $actor, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate && $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        return $this->rows(
            "SELECT * FROM customer_support_grants WHERE id = :id AND customer_id = :customer AND {$actorColumn} = :actor" . $lock,
            ['id' => $grant, 'customer' => $customer, 'actor' => $actor]
        )[0] ?? null;
    }

    private function audit(int $actor, string $action, int $grant, int $customer, ?int $customerUser, int $admin, string $scope = 'read_only_dashboard_and_service_overview'): void
    {
        $this->app->audit()->log($actor, $action, 'customer_support_grant', $grant, [
            'customer_id' => $customer, 'customer_user_id' => $customerUser, 'admin_user_id' => $admin,
            'scope' => $scope,
        ]);
    }

    /**
     * @param array<string,int|string> $values
     * @return list<array<mixed>>
     */
    private function rows(string $sql, array $values): array
    {
        $statement = $this->app->db()->prepare($sql);
        $statement->execute($values);
        return array_values($statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array<string,int|string|null> $values */
    private function write(PDO $pdo, string $sql, array $values): int
    {
        $statement = $pdo->prepare($sql);
        if (!$statement || !$statement->execute($values)) {
            throw new RuntimeException('Support consent could not be saved.');
        }
        return $statement->rowCount();
    }

    /** @param callable(PDO):void $callback */
    private function transaction(callable $callback): void
    {
        $pdo = $this->app->db()->pdo();
        if (!$pdo->beginTransaction()) {
            throw new RuntimeException('Support consent transaction could not start.');
        }
        try {
            $callback($pdo);
            if (!$pdo->commit()) {
                throw new RuntimeException('Support consent transaction could not be confirmed.');
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
