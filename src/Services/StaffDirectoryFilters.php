<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Request;

final class StaffDirectoryFilters
{
    public const ROLES = ['owner' => 'Original owner', 'super' => 'Super admin', 'admin' => 'Administrator'];
    public const STATES = ['active' => 'Active', 'inactive' => 'Inactive'];

    private function __construct(
        public readonly string $query,
        public readonly string $state,
        public readonly string $role,
        public readonly ?int $accountId,
    ) {
    }

    public static function read(Request $request): ?self
    {
        $query = $request->input('q', '');
        $state = $request->input('state', '');
        $role = $request->input('role', '');
        if (!is_string($query) || strlen($query) > 480 || !mb_check_encoding($query, 'UTF-8')
            || !is_string($state) || ($state !== '' && !isset(self::STATES[$state]))
            || !is_string($role) || ($role !== '' && !isset(self::ROLES[$role]))) {
            return null;
        }

        $query = trim($query, " \t\r\n");
        if (mb_strlen($query, 'UTF-8') > 120 || preg_match('/[\x00-\x1F\x7F]/', $query) === 1) {
            return null;
        }
        $accountId = null;
        if (str_starts_with($query, '#')) {
            if (preg_match('/^#([0-9]+)$/D', $query, $matches) !== 1) {
                return null;
            }
            $accountId = filter_var(ltrim($matches[1], '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($accountId === false) {
                return null;
            }
        }
        return new self($query, $state, $role, $accountId);
    }

    /** @psalm-api Used by views/admin/staff.php to distinguish filtered and unfiltered results. */
    public function active(): bool
    {
        return $this->query !== '' || $this->state !== '' || $this->role !== '';
    }

    /** @psalm-api Used by views/admin/staff.php for pagination and individual filter removal. */
    public function url(int $after = 0, string $exclude = ''): string
    {
        $parameters = array_filter([
            'q' => $this->query,
            'state' => $this->state,
            'role' => $this->role,
            'after' => $after,
        ], static fn (string|int $item): bool => $item !== '' && $item !== 0);
        unset($parameters[$exclude]);
        return '/admin/staff' . ($parameters ? '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986) : '');
    }
}
