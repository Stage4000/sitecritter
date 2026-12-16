<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;

final class BuilderPrivateProjectMedia
{
    public function __construct(private readonly Application $app) {}

    public static function route(int $service, string $id): string
    {
        if ($service < 1 || preg_match('/\A[a-f0-9]{32}\z/D',$id) !== 1) { throw new DomainException('Project picture unavailable.'); }
        return '/services/' . $service . '/builder/project-media/' . $id;
    }

    public static function privatePath(string $path): bool
    {
        return preg_match('~\A/services/[0-9]+/builder/project-media(?:/|\z)~D',$path) === 1;
    }

    /**
     * Enumerate private placements without treating arbitrary text as a path.
     * @psalm-api Shared Builder editor and legacy publisher boundary.
     * @param array<mixed> $block
     * @return list<string>
     */
    public static function placements(array $block): array
    {
        $paths = [];
        if (is_string($block['image_url'] ?? null) && self::privatePath($block['image_url'])) {
            $paths[$block['image_url']] = true;
        }
        /** @var mixed $items */
        $items = $block['items'] ?? null;
        if (is_array($items)) {
            /** @var mixed $item */
            foreach ($items as $item) {
                if (($block['type'] ?? null) === 'gallery' && is_string($item) && self::privatePath($item)) {
                    $paths[$item] = true;
                } elseif (($block['type'] ?? null) === 'cards' && is_array($item)
                    && is_string($item['image_url'] ?? null) && self::privatePath($item['image_url'])) {
                    $paths[$item['image_url']] = true;
                }
            }
        }
        return array_keys($paths);
    }

    public static function idAt(string $path, int $service): string
    {
        if (preg_match('~\A/services/' . $service . '/builder/project-media/([a-f0-9]{32})\z~D',$path,$parts) !== 1) {
            throw new DomainException('Project picture unavailable.');
        }
        return $parts[1];
    }

    /**
     * Only the current draft confers permission to reuse private pictures.
     * @param list<array<string,mixed>> $blocks
     * @return list<string>
     */
    public function verifiedPaths(int $website, int $service, array $blocks): array
    {
        $paths = [];
        foreach ($blocks as $block) {
            foreach (self::placements($block) as $path) {
                if (isset($paths[$path])) continue;
                try {
                    $this->read($website, self::idAt($path, $service));
                    $paths[$path] = true;
                } catch (DomainException) {
                    throw new BuilderPageValidationException(['block_stack_json' => 'A saved private project picture could not be verified.']);
                }
            }
        }
        return array_keys($paths);
    }

    /** @return array{bytes:string,mime:string,extension:string,digest:string} */
    public function read(int $website, string $id, bool $lockedCapture = false): array
    {
        if ($website < 1 || preg_match('/\A[a-f0-9]{32}\z/D',$id) !== 1) { throw new DomainException('Project picture unavailable.'); }
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql','sqlite'], true) || ($lockedCapture && !$pdo->inTransaction())) {
            throw new RuntimeException('Project picture storage could not be verified.');
        }
        $length = $driver === 'mysql' ? 'OCTET_LENGTH(body)' : 'length(CAST(body AS BLOB))';
        $query = $pdo->prepare('SELECT mime,sha256,CASE WHEN ' . $length . ' <= ' . BuilderProjectManifest::MAX_ASSET_BYTES
            . ' THEN body ELSE NULL END AS body FROM website_builder_project_media WHERE website_id=? AND id=?'
            . ($lockedCapture && $driver === 'mysql' ? ' FOR UPDATE' : ''));
        $query->execute([$website,$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !is_string($row['body'] ?? null) || !is_string($row['mime'] ?? null) || !is_string($row['sha256'] ?? null)) {
            throw new DomainException('Project picture unavailable.');
        }
        $extension = match ($row['mime']) {
            'image/png'=>'png','image/jpeg'=>'jpg','image/gif'=>'gif','image/webp'=>'webp',
            default=>throw new DomainException('Project picture unavailable.'),
        };
        $bytes = $row['body'];
        if ($bytes === '' || strlen($bytes) > BuilderProjectManifest::MAX_ASSET_BYTES
            || !hash_equals($row['sha256'],hash('sha256',$bytes)) || !BlogReleaseMedia::validImage($bytes,$extension)
            || WebsiteMedia::imageMime($bytes) !== $row['mime']) {
            throw new DomainException('Project picture unavailable.');
        }
        return ['bytes'=>$bytes,'mime'=>$row['mime'],'extension'=>$extension,'digest'=>$row['sha256']];
    }
}
