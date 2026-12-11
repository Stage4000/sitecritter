<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use FilesystemIterator;
use PDO;

/**
 * Compare private import storage with recorded jobs without reading uploads or deleting them.
 *
 * @psalm-api Used by the private operator inventory command.
 */
final class BuilderImportSourceInventory
{
    private const LIMIT = 1000;
    private const FILENAME = '/\A[0-9]{14}-[a-f0-9]{8}\.(?:htm|html|json|zip)\z/';

    /**
     * @return array{result:'review',linked:int,unmatched_files:int,missing_files:int,unusable_records:int,unrecognized_entries:int}
     */
    public static function inspect(PDO $pdo, int $customer, int $service, string $root): array
    {
        if ($customer < 1 || $service < 1 || !str_starts_with($root, '/') || str_contains($root, "\0")) {
            throw new DomainException('Supply an exact customer, service and absolute private import directory.');
        }
        $canonicalRoot = realpath($root);
        if ($canonicalRoot === false || $canonicalRoot === '/' || !is_dir($canonicalRoot)) {
            throw new DomainException('The configured private import directory is unavailable.');
        }
        $identity = ['customer'=>$customer,'service'=>$service];
        if (!self::ownedWebsite($pdo, $identity)) {
            throw new DomainException('The requested website service is not bound to that customer.');
        }
        $dirname = '/service-' . $service;
        $directory = $canonicalRoot . $dirname;
        $lexical = rtrim($root, '/') . $dirname;

        $query = $pdo->prepare("SELECT j.storage_path FROM import_jobs j
            INNER JOIN services s ON s.id=j.service_id
            WHERE s.id=:service AND s.customer_id=:customer AND s.service_type='website_hosting'
            ORDER BY j.id DESC LIMIT " . (self::LIMIT + 1));
        $query->execute($identity);
        /** @var list<mixed> $rows */
        $rows = $query->fetchAll(PDO::FETCH_COLUMN);
        if (count($rows) > self::LIMIT) {
            throw new DomainException('Too many saved import records for this bounded inventory. No conclusion was recorded.');
        }
        $referenced = [];
        $unusable = 0;
        foreach ($rows as $path) {
            if (!is_string($path)) {
                $unusable++;
                continue;
            }
            $name = basename($path);
            if (preg_match(self::FILENAME, $name) !== 1 || ($path !== $directory . '/' . $name && $path !== $lexical . '/' . $name)) {
                $unusable++;
                continue;
            }
            $referenced[$name] = ($referenced[$name] ?? 0) + 1;
        }

        clearstatcache(true);
        if (is_link($directory) || (file_exists($directory) && (!is_dir($directory) || realpath($directory) !== $directory))) {
            throw new DomainException('The website import directory cannot be inspected safely.');
        }
        $files = [];
        $unrecognized = 0;
        if (is_dir($directory)) {
            $count = 0;
            foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $entry) {
                if (++$count > self::LIMIT) {
                    throw new DomainException('Too many saved entries for this bounded inventory. No conclusion was recorded.');
                }
                if (!$entry instanceof \SplFileInfo) {
                    $unrecognized++;
                    continue;
                }
                $name = $entry->getFilename();
                if ($entry->isLink() || !$entry->isFile() || preg_match(self::FILENAME, $name) !== 1) {
                    $unrecognized++;
                    continue;
                }
                $files[$name] = true;
            }
        }
        if (!self::ownedWebsite($pdo, $identity)) {
            throw new DomainException('The website service changed during the inventory. No conclusion was recorded.');
        }

        $linked = $missing = 0;
        foreach ($referenced as $name => $uses) {
            if ($uses !== 1) {
                // Duplicate references are ambiguous, not one legitimate job or an unbound file.
                $unusable += $uses;
                continue;
            }
            if (isset($files[$name])) {
                $linked++;
            } else {
                $missing++;
            }
        }
        return ['result'=>'review', 'linked'=>$linked, 'unmatched_files'=>count(array_diff_key($files, $referenced)),
            'missing_files'=>$missing, 'unusable_records'=>$unusable, 'unrecognized_entries'=>$unrecognized];
    }

    /**
     * @param array{customer:int,service:int} $identity
     * @phpstan-impure The database binding can change between reads.
     */
    private static function ownedWebsite(PDO $pdo, array $identity): bool
    {
        $query = $pdo->prepare("SELECT id FROM services WHERE customer_id=:customer AND id=:service
            AND service_type='website_hosting'");
        $query->execute($identity);
        return $query->fetchColumn() !== false;
    }
}
