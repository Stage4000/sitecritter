<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;

/** Copies only verified owned raster bytes; public URLs never refer to the mutable upload store. */
final class StoreCatalogPublicationMedia
{
    public const MAX_BYTES = 2097152;
    public const MAX_TOTAL_BYTES = 16777216;

    private const MAX_UPLOAD_ENTRIES = 16384;

    /** @var array{directory:string,dev:int,ino:int,paths:array<string,string>}|null */
    private ?array $directoryIndex = null;

    public function __construct(private readonly Application $app) {}

    /** @return array{sha256:string,extension:string,mime:string,bytes:string} */
    public function snapshot(int $asset, int $website, int $service, string $lock): array
    {
        $unavailable = 'A selected product photo is unavailable. Choose a readable photo or remove it from the saved product before reviewing.';
        if ($asset < 1 || $website < 1 || $service < 1) { throw new StoreCatalogPublicationValidation($unavailable); }
        $query = $this->app->db()->pdo()->prepare('SELECT public_path FROM website_assets WHERE id=:id AND website_id=:website' . $lock);
        $query->execute(['id' => $asset, 'website' => $website]);
        $path = $query->fetchColumn();
        if (!is_string($path) || preg_match('~\A/uploads/service-' . $service . '/([A-Za-z0-9_-]+\.(png|jpe?g|gif|webp))\z~Di', $path, $parts) !== 1) {
            throw new StoreCatalogPublicationValidation($unavailable);
        }
        // The deployment-managed upload root may be a symlink. Everything beneath its resolved root must be canonical.
        $configured = (string) $this->app->config('paths.uploads');
        clearstatcache(true);
        $root = $configured === '' ? false : realpath($configured);
        if ($root === false || $root === DIRECTORY_SEPARATOR) { throw new StoreCatalogPublicationValidation($unavailable); }
        $directory = $root . '/service-' . $service;
        $rootStat = @lstat($root); $directoryStat = @lstat($directory);
        if ($rootStat === false || $directoryStat === false
            || ($rootStat['mode'] & 0170000) !== 0040000 || ($directoryStat['mode'] & 0170000) !== 0040000
            || realpath($root) !== $root || realpath($directory) !== $directory) {
            throw new StoreCatalogPublicationValidation($unavailable);
        }
        $disk = $this->ownedDiskEntry($directory, $directoryStat['dev'], $directoryStat['ino'], $parts[1]);
        $leafStat = $disk === null ? false : @lstat($disk);
        if ($disk === null || $leafStat === false || ($leafStat['mode'] & 0170000) !== 0100000
            || $leafStat['nlink'] !== 1 || realpath($disk) !== $disk
            || $leafStat['size'] < 1 || $leafStat['size'] > self::MAX_BYTES) {
            throw new StoreCatalogPublicationValidation($unavailable);
        }
        $handle = @fopen($disk, 'rb');
        if ($handle === false) { throw new StoreCatalogPublicationValidation($unavailable); }
        try {
            $opened = fstat($handle);
            if ($opened === false || ($opened['mode'] & 0170000) !== 0100000) { throw new StoreCatalogPublicationValidation($unavailable); }
            foreach (['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime'] as $field) {
                if ($opened[$field] !== $leafStat[$field]) { throw new StoreCatalogPublicationValidation($unavailable); }
            }
            $bytes = @stream_get_contents($handle, self::MAX_BYTES + 1);
            $finished = fstat($handle);
            clearstatcache(true);
            $rootAfter = @lstat($root); $directoryAfter = @lstat($directory); $leafAfter = @lstat($disk);
            if (!is_string($bytes) || strlen($bytes) !== $leafStat['size'] || $finished === false
                || $rootAfter === false || $directoryAfter === false || $leafAfter === false
                || realpath($configured) !== $root || realpath($root) !== $root
                || realpath($directory) !== $directory || realpath($disk) !== $disk) {
                throw new StoreCatalogPublicationValidation($unavailable);
            }
            foreach (['dev', 'ino', 'mode'] as $field) {
                if ($rootAfter[$field] !== $rootStat[$field] || $directoryAfter[$field] !== $directoryStat[$field]) {
                    throw new StoreCatalogPublicationValidation($unavailable);
                }
            }
            foreach (['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime'] as $field) {
                if ($finished[$field] !== $leafStat[$field] || $leafAfter[$field] !== $leafStat[$field]) {
                    throw new StoreCatalogPublicationValidation($unavailable);
                }
            }
        } finally { fclose($handle); }
        $extension = strtolower($parts[2]);
        if ($extension === 'jpeg') { $extension = 'jpg'; }
        $mime = self::mime($extension);
        $sha = hash('sha256', $bytes);
        if ($mime === null || !self::valid($bytes, $extension, $sha)) {
            throw new StoreCatalogPublicationValidation('Choose a supported product photo within the size and image-dimension limits.');
        }
        return ['sha256' => $sha, 'extension' => $extension, 'mime' => $mime, 'bytes' => $bytes];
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

        // Saved asset names select existing entries rather than forming paths.
        return $index['paths'][$name] ?? null;
    }

    public static function mime(string $extension): ?string
    {
        return ['png' => 'image/png', 'jpg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'][$extension] ?? null;
    }

    public static function valid(string $bytes, string $extension, string $sha): bool
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $sha) !== 1 || !hash_equals($sha, hash('sha256', $bytes))
            || !BlogReleaseMedia::validImage($bytes, $extension)) { return false; }
        $size = @getimagesizefromstring($bytes);
        return is_array($size) && $size[0] > 0 && $size[1] > 0 && $size[0] <= 8192 && $size[1] <= 8192
            && $size[0] * $size[1] <= 40000000;
    }
}
