<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use RuntimeException;

/** Bounded reads from the application-owned upload store. No remote fetches or host writes. */
final class BlogReleaseMedia
{
    private const LIMIT = 2097152;
    private const MAX_UPLOAD_ENTRIES = 16384;

    /** @var array{directory:string,dev:int,ino:int,paths:array<string,string>}|null */
    private ?array $directoryIndex = null;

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
        $bytes = $this->read($service, $name);
        $extension = strtolower($match[1]);
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        if (!self::validImage($bytes, $extension)) {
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

    /** The configured root may be deployment-managed; its service directories and files must remain canonical. */
    private function read(int $service, string $name): string
    {
        $unsafe = 'The article photo could not be read safely.';
        $configured = rtrim(str_replace('\\', '/', (string) $this->app->config('paths.uploads')), '/');
        clearstatcache(true);
        $root = $configured === '' ? false : realpath($configured);
        if ($root === false || $root === DIRECTORY_SEPARATOR) {
            throw new RuntimeException($unsafe);
        }
        $directory = $root . '/service-' . $service;
        $rootStat = @lstat($root);
        $directoryStat = @lstat($directory);
        if ($rootStat === false || $directoryStat === false
            || ($rootStat['mode'] & 0170000) !== 0040000 || ($directoryStat['mode'] & 0170000) !== 0040000
            || realpath($root) !== $root || realpath($directory) !== $directory) {
            throw new RuntimeException($unsafe);
        }
        $disk = $this->ownedDiskEntry($directory, $directoryStat['dev'], $directoryStat['ino'], $name);
        $leafStat = $disk === null ? false : @lstat($disk);
        if ($disk === null || $leafStat === false || ($leafStat['mode'] & 0170000) !== 0100000
            || $leafStat['nlink'] !== 1 || realpath($disk) !== $disk) {
            throw new RuntimeException($unsafe);
        }
        if ($leafStat['size'] < 1 || $leafStat['size'] > self::LIMIT) {
            throw new RuntimeException('The article photo is not a supported image within the size limit.');
        }
        $handle = @fopen($disk, 'rb');
        if ($handle === false) {
            throw new RuntimeException($unsafe);
        }
        try {
            $opened = fstat($handle);
            if ($opened === false || ($opened['mode'] & 0170000) !== 0100000) {
                throw new RuntimeException($unsafe);
            }
            foreach (['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime'] as $field) {
                if ($opened[$field] !== $leafStat[$field]) {
                    throw new RuntimeException($unsafe);
                }
            }
            $bytes = @stream_get_contents($handle, self::LIMIT + 1);
            $finished = fstat($handle);
            clearstatcache(true);
            $rootAfter = @lstat($root);
            $directoryAfter = @lstat($directory);
            $leafAfter = @lstat($disk);
            if (!is_string($bytes) || strlen($bytes) !== $leafStat['size'] || $finished === false
                || $rootAfter === false || $directoryAfter === false || $leafAfter === false
                || realpath($configured) !== $root || realpath($root) !== $root
                || realpath($directory) !== $directory || realpath($disk) !== $disk) {
                throw new RuntimeException($unsafe);
            }
            foreach (['dev', 'ino', 'mode'] as $field) {
                if ($rootAfter[$field] !== $rootStat[$field] || $directoryAfter[$field] !== $directoryStat[$field]) {
                    throw new RuntimeException($unsafe);
                }
            }
            foreach (['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime'] as $field) {
                if ($finished[$field] !== $leafStat[$field] || $leafAfter[$field] !== $leafStat[$field]) {
                    throw new RuntimeException($unsafe);
                }
            }
        } finally {
            fclose($handle);
        }
        return $bytes;
    }

    private function ownedDiskEntry(string $directory, int $device, int $inode, string $name): ?string
    {
        $index = $this->directoryIndex;
        if ($index === null || $index['directory'] !== $directory || $index['dev'] !== $device || $index['ino'] !== $inode) {
            $paths = [];
            $examined = 0;
            try {
                $entries = new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO);
                /** @var \SplFileInfo $entry */
                foreach ($entries as $entry) {
                    if (++$examined > self::MAX_UPLOAD_ENTRIES) {
                        return null;
                    }
                    $entryName = $entry->getFilename();
                    if (preg_match('/\A[A-Za-z0-9_-]+\.(?:png|jpe?g|gif|webp)\z/iD', $entryName) === 1) {
                        $paths[$entryName] = $entry->getPathname();
                    }
                }
            } catch (\UnexpectedValueException) {
                return null;
            }
            $index = ['directory' => $directory, 'dev' => $device, 'ino' => $inode, 'paths' => $paths];
            $this->directoryIndex = $index;
        }

        // The saved basename selects a real entry, never a path for the stream opener.
        return $index['paths'][$name] ?? null;
    }
}
