<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use RuntimeException;

/** Bounded reads from the application-owned upload store. No remote fetches or host writes. */
final class BlogReleaseMedia
{
    private const LIMIT = 2097152;

    public function __construct(private readonly Application $app) {}

    /** @return array{binding:array{asset_id:int,website_id:int,service_id:int,path:string,sha256:string},bytes:string} */
    public function snapshot(int $asset, int $site, int $service, string $lock): array
    {
        $query = $this->app->db()->pdo()->prepare('SELECT public_path FROM website_assets WHERE id=:id AND website_id=:site' . $lock);
        $query->execute(['id' => $asset, 'site' => $site]);
        $path = $query->fetchColumn();
        $prefix = '/uploads/service-' . $service . '/';
        if (!is_string($path) || !str_starts_with($path, $prefix)) {
            throw new RuntimeException('The article photo is unavailable on this website.');
        }
        $name = substr($path, strlen($prefix));
        if (!preg_match('/^[A-Za-z0-9_-]+\.(png|jpe?g|gif|webp)$/Di', $name, $match)) {
            throw new RuntimeException('The article photo path cannot be verified.');
        }
        $uploads = rtrim(str_replace('\\', '/', (string) $this->app->config('paths.uploads')), '/');
        $base = $uploads . '/service-' . $service;
        $disk = $base . '/' . $name;
        if ($uploads === '' || !self::canonical($base) || !self::canonical($disk) || !is_file($disk)) {
            throw new RuntimeException('The article photo could not be read safely.');
        }
        $bytes = @file_get_contents($disk, false, null, 0, self::LIMIT + 1);
        $extension = strtolower($match[1]);
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        if (!is_string($bytes) || !self::validImage($bytes, $extension) || !self::canonical($disk)) {
            throw new RuntimeException('The article photo is not a supported image within the size limit.');
        }
        $hash = hash('sha256', $bytes);
        return ['binding' => ['asset_id' => $asset, 'website_id' => $site, 'service_id' => $service,
            'path' => '/blog/media/' . $hash . '.' . $extension, 'sha256' => $hash], 'bytes' => $bytes];
    }

    public static function validImage(string $bytes, string $extension): bool
    {
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'][$extension] ?? null;
        if ($bytes === '' || strlen($bytes) > self::LIMIT || $mime === null) {
            return false;
        }
        $info = @getimagesizefromstring($bytes);
        return is_array($info) && $info['mime'] === $mime;
    }

    /** @phpstan-impure Files may change between checks. */
    private static function canonical(string $path): bool
    {
        clearstatcache(true, $path);
        $resolved = realpath($path);
        return is_string($resolved) && str_replace('\\', '/', $resolved) === $path && !is_link($path);
    }
}
