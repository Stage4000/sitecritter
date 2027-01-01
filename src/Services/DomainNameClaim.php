<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;

/** A validated, normalized DNS name may have been saved with a DNS root dot. */
final class DomainNameClaim
{
    /**
     * A legacy spelling can block a new registration. It cannot identify a row to update.
     * @return array<mixed>|null
     */
    public static function existing(PDO $pdo, string $name, bool $lock = false): ?array
    {
        $matches = self::matching($pdo, $name, $lock);
        $row = $matches->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        if ($row['domain_name'] !== $name || $matches->fetchColumn() !== false) {
            throw new RuntimeException('That domain is already attached in this system.');
        }
        return $row;
    }

    public static function taken(PDO $pdo, string $name, bool $lock = false): bool
    {
        return self::matching($pdo, $name, $lock)->fetchColumn() !== false;
    }

    /**
     * Look up both spellings with the existing case-insensitive name index. Do not
     * select a winner when an imported name has more than one possible owner.
     */
    private static function matching(PDO $pdo, string $name, bool $lock): PDOStatement
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $column = $driver === 'sqlite' ? 'domain_name COLLATE NOCASE' : 'domain_name';
        $suffix = $lock && $driver === 'mysql' ? ' FOR UPDATE' : '';
        $query = $pdo->prepare("SELECT * FROM domains WHERE $column IN (?, ?) LIMIT 2" . $suffix);
        $query->execute([$name, $name . '.']);
        return $query;
    }
}
