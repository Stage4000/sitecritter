<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;
use RuntimeException;

/** Call only after locking the current actor and the same-site plan/website rows. */
final class WebsiteImageStorageAllowance
{
    /** @var int */
    private const GIB = 1073741824;

    public static function assertRoom(PDO $pdo, int $website, mixed $planGigabytes, int $incoming, bool $requiresPrivateStorage = false): void
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $gigabytes = filter_var($planGigabytes, FILTER_VALIDATE_INT, ['options'=>[
            'min_range'=>0, 'max_range'=>intdiv(PHP_INT_MAX, self::GIB),
        ]]);
        if ($website < 1 || $incoming < 0 || !$pdo->inTransaction()
            || !in_array($driver, ['mysql','sqlite'], true) || $gigabytes === false) {
            throw new RuntimeException('Image storage allowance could not be verified.');
        }

        $lock = $driver === 'mysql' ? ' LOCK IN SHARE MODE' : '';
        $public = $pdo->prepare('SELECT COALESCE(SUM(size_bytes),0) FROM website_assets WHERE website_id=?' . $lock);
        $public->execute([$website]);
        $publicBytes = self::bytes($public->fetchColumn());
        $privateBytes = 0;
        $media = self::table($pdo, $driver, 'website_builder_project_media');
        if ($media !== null) {
            if ($driver === 'mysql' && $media !== 'innodb') {
                throw new RuntimeException('Private image storage needs a transactional table.');
            }
            $length = $driver === 'mysql' ? 'OCTET_LENGTH(body)' : 'length(body)';
            $private = $pdo->prepare('SELECT COALESCE(SUM(' . $length . '),0) FROM website_builder_project_media WHERE website_id=?' . $lock);
            $private->execute([$website]);
            $privateBytes = self::bytes($private->fetchColumn());
        } else {
            // Old installs legitimately have no private image table. A site with a
            // saved project receipt or a current private Save must not assume zero.
            if ($requiresPrivateStorage) { throw new RuntimeException('Private image storage could not be verified.'); }
            if (self::table($pdo, $driver, 'website_builder_project_receipts') !== null) {
                $receipt = $pdo->prepare('SELECT 1 FROM website_builder_project_receipts WHERE website_id=?' . $lock);
                $receipt->execute([$website]);
                if ($receipt->fetchColumn() !== false) {
                    throw new RuntimeException('Private image storage could not be verified.');
                }
            }
        }
        $capacity = $gigabytes * self::GIB;
        if ($publicBytes > $capacity || $privateBytes > $capacity - $publicBytes
            || $incoming > $capacity - $publicBytes - $privateBytes) {
            throw new DomainException('This website’s image storage allowance is full. Check your plan before adding more images.');
        }
    }

    private static function table(PDO $pdo, string $driver, string $name): ?string
    {
        $sql = $driver === 'mysql'
            ? 'SELECT COALESCE(ENGINE,\'\') FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?'
            : 'SELECT type FROM sqlite_master WHERE name=?';
        $query = $pdo->prepare($sql);
        $query->execute([$name]);
        $found = $query->fetchColumn();
        if ($found === false) { return null; }
        if (!is_string($found) || $found === '' || ($driver === 'sqlite' && $found !== 'table')) {
            throw new RuntimeException('Image storage schema could not be verified.');
        }
        return strtolower($found);
    }

    private static function bytes(mixed $raw): int
    {
        $bytes = filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if ($bytes === false) { throw new RuntimeException('Image storage usage could not be verified.'); }
        return $bytes;
    }
}
