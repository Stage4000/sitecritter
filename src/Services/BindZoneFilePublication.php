<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Throwable;

/** Maintain a complete reload candidate and retain the last disk snapshot on a failed reload. */
final class BindZoneFilePublication
{
    private const MAX_BYTES = 4194304;

    /** @template T
     * @param callable(): T $reload
     * @return T
     */
    public static function publish(string $destination, string $candidate, callable $reload): mixed
    {
        if ($candidate === '' || strlen($candidate) > self::MAX_BYTES) {
            throw new RuntimeException('The authoritative DNS candidate has an unsupported size.');
        }
        $destination = self::localZoneFile($destination);
        $lockPath = $destination . '.lock';
        clearstatcache(true, $lockPath);
        $existingLock = @lstat($lockPath);
        if ($existingLock !== false && (($existingLock['mode'] & 0170000) !== 0100000 || $existingLock['nlink'] !== 1)) {
            throw new RuntimeException('The authoritative DNS file is busy or unavailable.');
        }
        $lock = @fopen($lockPath, 'c+b');
        if ($lock === false) {
            throw new RuntimeException('The authoritative DNS file could not be locked.');
        }
        try {
            clearstatcache(true, $lockPath);
            $record = @lstat($lockPath);
            $descriptor = fstat($lock);
            if ($record === false || $descriptor === false || ($record['mode'] & 0170000) !== 0100000
                || $record['nlink'] !== 1 || $record['ino'] !== $descriptor['ino']
                || $record['dev'] !== $descriptor['dev'] || !flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('The authoritative DNS file is busy or unavailable.');
            }
            $before = self::snapshot($destination);
            self::replace($destination, $candidate, $before['mode'] ?? 0644, $before['uid'] ?? null, $before['gid'] ?? null);
            try {
                return $reload();
            } catch (Throwable $cause) {
                try {
                    $current = self::snapshot($destination);
                    if ($current === null || !hash_equals(hash('sha256', $candidate), hash('sha256', $current['bytes']))) {
                        throw new RuntimeException('The staged zone no longer matches the reload result.');
                    }
                    if ($before === null) {
                        if (!@unlink($destination)) {
                            throw new RuntimeException('The unconfirmed first zone file could not be retired.');
                        }
                    } else {
                        self::replace($destination, $before['bytes'], $before['mode'], $before['uid'], $before['gid']);
                    }
                } catch (Throwable $recovery) {
                    throw new RuntimeException('DNS reload failed and local zone recovery could not be confirmed.', 0, $recovery);
                }
                throw new RuntimeException('DNS reload failed. The prior disk state was restored; the live zone is unverified.', 0, $cause);
            }
        } finally {
            fclose($lock);
        }
    }

    /**
     * Accept only a named zone in an existing local directory. The filesystem
     * operations below all derive their paths from this canonical destination.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private static function localZoneFile(string $destination): string
    {
        $leaf = basename($destination);
        if (!str_starts_with($destination, '/') || preg_match('~[\\\\:\x00-\x1F\x7F]|(?:^|/)\.\.?(/|$)~', $destination) !== 0
            || preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9.-]{0,252}\.zone\z/D', $leaf) !== 1) {
            throw new RuntimeException('The authoritative DNS file is not a valid local zone path.');
        }
        $parent = realpath(dirname($destination));
        if ($parent === false || $parent === '/' || !is_dir($parent) || preg_match('~[\\\\:\x00-\x1F\x7F]~', $parent) !== 0) {
            throw new RuntimeException('The authoritative DNS directory is not a valid local directory.');
        }
        return $parent . '/' . $leaf;
    }

    /** @return array{bytes:string,mode:int,uid:int,gid:int}|null */
    private static function snapshot(string $destination): ?array
    {
        clearstatcache(true, $destination);
        $entry = @lstat($destination);
        if ($entry === false) {
            return null;
        }
        if (($entry['mode'] & 0170000) !== 0100000 || $entry['nlink'] !== 1 || $entry['size'] > self::MAX_BYTES) {
            throw new RuntimeException('The existing authoritative DNS file cannot be preserved safely.');
        }
        $stream = @fopen($destination, 'rb');
        if ($stream === false) {
            throw new RuntimeException('The existing authoritative DNS file cannot be read.');
        }
        try {
            $opened = fstat($stream);
            if ($opened === false || $opened['ino'] !== $entry['ino'] || $opened['dev'] !== $entry['dev']) {
                throw new RuntimeException('The existing authoritative DNS file changed before it could be read.');
            }
            $bytes = stream_get_contents($stream, self::MAX_BYTES + 1);
            $after = fstat($stream);
            if (!is_string($bytes) || strlen($bytes) !== $entry['size'] || $after === false
                || $after['size'] !== $entry['size'] || $after['mtime'] !== $entry['mtime'] || $after['ctime'] !== $entry['ctime']) {
                throw new RuntimeException('The existing authoritative DNS file changed while it was being read.');
            }
            return ['bytes'=>$bytes,'mode'=>$entry['mode'] & 0666,'uid'=>$entry['uid'],'gid'=>$entry['gid']];
        } finally {
            fclose($stream);
        }
    }

    private static function replace(string $destination, string $bytes, int $mode, ?int $uid, ?int $gid): void
    {
        $stage = dirname($destination) . '/.zone-stage-' . bin2hex(random_bytes(12));
        $writer = @fopen($stage, 'x+b');
        if ($writer === false) {
            throw new RuntimeException('The authoritative DNS file could not be staged.');
        }
        try {
            $file = fstat($writer);
            if ($file === false || !@chmod($stage, 0600) || @fwrite($writer, $bytes) !== strlen($bytes)
                || !@fflush($writer) || !@fsync($writer)
                || ($uid !== null && $uid !== $file['uid'] && !@chown($stage, $uid))
                || ($gid !== null && $gid !== $file['gid'] && !@chgrp($stage, $gid))
                || !@chmod($stage, $mode) || !@rename($stage, $destination)) {
                throw new RuntimeException('The authoritative DNS file could not be published safely.');
            }
        } finally {
            fclose($writer);
            if (is_file($stage)) { @unlink($stage); }
        }
    }
}
