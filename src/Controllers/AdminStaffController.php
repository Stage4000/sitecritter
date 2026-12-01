<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\PlatformSuperAdmin;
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

        try {
            $statement = $this->app->db()->pdo()->prepare(
                "SELECT u.id, u.name, u.email, u.is_active FROM users u
                 WHERE u.id > :after AND EXISTS (
                    SELECT 1 FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id
                    WHERE ur.user_id = u.id AND r.name = 'admin'
                 )
                 ORDER BY u.id ASC LIMIT " . (self::PAGE_SIZE + 1)
            );
            if (!$statement instanceof PDOStatement) {
                throw new RuntimeException('Staff directory query unavailable.');
            }
            $statement->bindValue(':after', $after, PDO::PARAM_INT);
            if (!$statement->execute()) {
                throw new RuntimeException('Staff directory query failed.');
            }
            $staff = $statement->fetchAll(PDO::FETCH_ASSOC);
        } catch (RuntimeException) {
            return $this->render([], $after, null, true);
        }

        // Labels are descriptive; only the policy and its fresh checks confer access.
        $ownerId = null;
        $delegatedIds = [];
        try {
            $pdo = $this->app->db()->pdo();
            $ownerId = PlatformSuperAdmin::ownerId($pdo);
            $visible = array_map(static fn (array $row): int => (int) $row['id'], array_slice($staff, 0, self::PAGE_SIZE));
            if ($visible !== []) {
                $placeholders = implode(',', array_fill(0, count($visible), '?'));
                $query = $pdo->prepare("SELECT user_id FROM platform_super_admin_grants WHERE user_id IN ($placeholders)");
                $query->execute($visible);
                $delegatedIds = array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
            }
        } catch (RuntimeException) {
            // Staff listing is usable even before the owner migration is applied.
        }
        foreach ($staff as &$account) {
            $id = (int) $account['id'];
            $account['staff_role'] = $id === $ownerId ? 'Original owner'
                : (in_array($id, $delegatedIds, true) ? 'Super admin' : 'Administrator');
        }
        unset($account);
        $next = count($staff) > self::PAGE_SIZE ? (int) $staff[self::PAGE_SIZE - 1]['id'] : null;
        return $this->render(array_slice($staff, 0, self::PAGE_SIZE), $after, $next);
    }

    /** @param array<mixed> $staff */
    private function render(array $staff, int $after, ?int $next, bool $unavailable = false): Response
    {
        return new Response(
            $this->app->view()->render('admin/staff', compact('staff', 'after', 'next', 'unavailable')),
            $unavailable ? 503 : 200,
            ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store, max-age=0']
        );
    }
}
