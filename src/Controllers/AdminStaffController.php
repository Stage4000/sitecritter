<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\PlatformSuperAdmin;
use App\Services\StaffDirectoryFilters;
use PDO;
use PDOStatement;
use RuntimeException;

final class AdminStaffController
{
    private const PAGE_SIZE = 50;

    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null) {
            return $this->app->redirect('/login');
        }

        if (!in_array('admin', (array) ($user['roles'] ?? []), true)) {
            return $this->app->redirect('/dashboard');
        }

        $cursor = $request->input('after', '0');
        $after = is_string($cursor) || is_int($cursor)
            ? filter_var($cursor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]])
            : false;
        if ($after === false) {
            return $this->app->redirect('/admin/staff', 303);
        }

        $filters = StaffDirectoryFilters::read($request);
        if ($filters === null) {
            return $this->render([], 0, null, null, 422);
        }

        $rolesAvailable = true;
        try {
            $pdo = $this->app->db()->pdo();
            $owner = null;
            try {
                $owner = PlatformSuperAdmin::ownerId($pdo);
                $staff = $this->accounts($pdo, $filters, $after, $owner, true);
            } catch (RuntimeException $error) {
                // Older installations may lack the owner or delegation tables.
                // Never broaden a requested label to an unfiltered directory.
                if ($filters->role !== '') {
                    throw $error;
                }
                $rolesAvailable = false;
                $staff = $this->accounts($pdo, $filters, $after, $owner, false);
            }
        } catch (RuntimeException) {
            return $this->render([], $after, null, $filters, 503);
        }

        $next = count($staff) > self::PAGE_SIZE ? (int) $staff[self::PAGE_SIZE - 1]['id'] : null;
        return $this->render(array_slice($staff, 0, self::PAGE_SIZE), $after, $next, $filters, 200, $rolesAvailable);
    }

    /** @return list<array<string, mixed>> */
    private function accounts(PDO $pdo, StaffDirectoryFilters $filters, int $after, ?int $owner, bool $withGrants): array
    {
        // The role label is descriptive only. The fresh administrator check
        // and the directory's administrator membership predicate stay separate.
        $delegation = $withGrants
            ? "WHEN EXISTS (SELECT 1 FROM platform_super_admin_grants g WHERE g.user_id = u.id) THEN 'super'"
            : '';
        $conditions = '';
        $values = ['after' => $after, 'owner' => $owner ?? 0];
        if ($filters->accountId !== null) {
            $conditions .= ' AND u.id = :account';
            $values['account'] = $filters->accountId;
        } elseif ($filters->query !== '') {
            $conditions .= " AND (u.name LIKE :name ESCAPE '!' OR u.email LIKE :email ESCAPE '!')";
            $pattern = '%' . strtr($filters->query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $values['name'] = $values['email'] = $pattern;
        }
        if ($filters->state !== '') {
            $conditions .= ' AND u.is_active = :active';
            $values['active'] = $filters->state === 'active' ? 1 : 0;
        }
        $label = '';
        if ($filters->role !== '') {
            $label = 'WHERE role_key = :label';
            $values['label'] = $filters->role;
        }
        $statement = $pdo->prepare(
            "SELECT id, name, email, is_active, role_key
             FROM (
                 SELECT u.id, u.name, u.email, u.is_active,
                        CASE WHEN u.id = :owner THEN 'owner' $delegation ELSE 'admin' END AS role_key
                 FROM users u
                 WHERE u.id > :after AND EXISTS (
                    SELECT 1 FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id
                    WHERE ur.user_id = u.id AND r.name = 'admin'
                 ) $conditions
             ) staff $label
             ORDER BY id ASC LIMIT " . (self::PAGE_SIZE + 1)
        );
        if (!$statement instanceof PDOStatement) {
            throw new RuntimeException('Staff directory query unavailable.');
        }
        foreach ($values as $name => $value) {
            $statement->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        if (!$statement->execute()) {
            throw new RuntimeException('Staff directory query failed.');
        }
        $staff = [];
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            if (!is_string($row['role_key']) || !isset(StaffDirectoryFilters::ROLES[$row['role_key']])) {
                throw new RuntimeException('Invalid staff role label.');
            }
            $row['staff_role'] = StaffDirectoryFilters::ROLES[$row['role_key']];
            $staff[] = $row;
        }
        return $staff;
    }

    /** @param array<mixed> $staff */
    private function render(
        array $staff,
        int $after,
        ?int $next,
        ?StaffDirectoryFilters $staffFilters,
        int $status,
        bool $rolesAvailable = true,
    ): Response {
        $unavailable = $status === 503;
        $invalidFilters = $status === 422;
        return new Response(
            $this->app->view()->render('admin/staff', compact(
                'staff', 'after', 'next', 'unavailable', 'staffFilters', 'invalidFilters', 'rolesAvailable'
            )),
            $status,
            [
                'Content-Type' => 'text/html; charset=utf-8',
                'Cache-Control' => 'private, no-store, max-age=0',
                'Referrer-Policy' => 'no-referrer',
            ]
        );
    }
}
