<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Replace one legacy Builder HTML output without truncating its currently served file.
 * @psalm-api Entry point for Builder publish and service lifecycle hooks.
 */
final class BuilderPublishedPageFile
{
    public static function writeForSlug(string $siteRoot, string $slug, string $html): void
    {
        $segments = self::pageSegments($slug);
        $root = dirname(self::destination($siteRoot, $siteRoot));
        $identity = self::directoryIdentity($root);
        if ($identity === null || self::directoryIdentity($siteRoot) !== $identity) {
            throw new RuntimeException('Builder site directory is unavailable.');
        }
        $chain = [$root => $identity, $siteRoot => $identity];
        $dir = $root;
        foreach ($segments as $segment) {
            self::requireStableDirectories($chain);
            $child = $dir . '/' . $segment;
            $identity = self::directoryIdentity($child);
            if ($identity === null) {
                @mkdir($child, 0775);
                $identity = self::directoryIdentity($child);
            }
            if ($identity === null || realpath($child) !== $child) {
                throw new RuntimeException('Builder page directory is unavailable.');
            }
            $chain[$child] = $identity;
            $dir = $child;
        }

        self::writeComplete($root, $dir, $html, $chain);
    }

    /** @return list<string> */
    private static function pageSegments(string $slug): array
    {
        if ($slug === '/') {
            return [];
        }
        if (preg_match('~^/(?:[a-z0-9_-]+/)*[a-z0-9_-]+$~D', $slug) !== 1) {
            throw new RuntimeException('Website output requires a canonical Builder page address.');
        }
        $alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789_-';
        $segments = [];
        foreach (explode('/', substr($slug, 1)) as $segment) {
            $canonical = '';
            for ($i = 0, $len = strlen($segment); $i < $len; $i++) {
                $index = strpos($alphabet, $segment[$i]);
                if ($index === false) {
                    throw new RuntimeException('Website output requires a canonical Builder page address.');
                }
                $canonical .= $alphabet[$index];
            }
            $segments[] = $canonical;
        }
        return $segments;
    }

    /** @return array{dev:int,ino:int}|null */
    private static function directoryIdentity(string $path): ?array
    {
        clearstatcache(true);
        $entry = @lstat($path);
        if ($entry === false) {
            return null;
        }
        if (($entry['mode'] & 0170000) !== 0040000) {
            throw new RuntimeException('Builder output requires a real directory.');
        }

        return ['dev' => $entry['dev'], 'ino' => $entry['ino']];
    }

    /** @param array<string,array{dev:int,ino:int}> $chain */
    private static function requireStableDirectories(array $chain): void
    {
        foreach ($chain as $path => $identity) {
            if (self::directoryIdentity($path) !== $identity) {
                throw new RuntimeException('Builder page directory changed during publication.');
            }
        }
    }

    public static function write(string $siteRoot, string $directory, string $html): void
    {
        self::writeComplete($siteRoot, $directory, $html, []);
    }

    /** @param array<string,array{dev:int,ino:int}> $chain */
    private static function writeComplete(string $siteRoot, string $directory, string $html, array $chain): void
    {
        self::requireStableDirectories($chain);
        $path = self::destination($siteRoot, $directory);
        $dir = dirname($path);
        $before = self::snapshot($path);
        $stage = $dir . '/.sitecritter-page-' . bin2hex(random_bytes(16));
        $writer = @fopen($stage, 'x+b');
        if (!is_resource($writer)) {
            throw new RuntimeException('Failed to stage website output.');
        }

        try {
            if (!@chmod($stage, 0600) || @fwrite($writer, $html) !== strlen($html)
                || !@fflush($writer) || !@fsync($writer)) {
                throw new RuntimeException('Failed to write complete website output.');
            }
            $entry = fstat($writer);
            if ($entry === false
                || ($before !== null && $entry['uid'] !== $before['uid'] && !@chown($stage, $before['uid']))
                || ($before !== null && $entry['gid'] !== $before['gid'] && !@chgrp($stage, $before['gid']))) {
                throw new RuntimeException('Failed to preserve website output ownership.');
            }
            $mode = $before === null ? (0666 & ~umask()) : ($before['mode'] & 0666);
            self::requireStableDirectories($chain);
            if (self::destination($siteRoot, $directory) !== $path || self::snapshot($path) !== $before
                || !@chmod($stage, $mode) || !@rename($stage, $path)) {
                throw new RuntimeException('Failed to publish complete website output.');
            }
        } finally {
            fclose($writer);
            if (is_file($stage)) {
                @unlink($stage);
            }
        }
    }

    /**
     * Only use the fixed file name inside an already authorized, canonical local Builder site root.
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private static function destination(string $siteRoot, string $directory): string
    {
        if (!str_starts_with($siteRoot, '/') || !str_starts_with($directory, '/')
            || str_contains($siteRoot . $directory, ':')
            || preg_match('/[\x00-\x1F\x7F]/', $siteRoot . $directory) !== 0) {
            throw new RuntimeException('Website output requires a local Builder directory.');
        }
        clearstatcache(true);
        $root = realpath($siteRoot);
        $dir = realpath($directory);
        if ($root === false || $root === '/' || $dir === false || !is_dir($dir)
            || str_contains($root . $dir, ':') || preg_match('/[\x00-\x1F\x7F]/', $root . $dir) !== 0
            || ($dir !== $root && !str_starts_with($dir, $root . '/'))) {
            throw new RuntimeException('Website output is outside its Builder site directory.');
        }

        return $dir . '/index.html';
    }

    /** @return array{mode:int,uid:int,gid:int,dev:int,ino:int,size:int,mtime:int,ctime:int}|null */
    private static function snapshot(string $path): ?array
    {
        clearstatcache(true, $path);
        $entry = @lstat($path);
        if ($entry === false) {
            return null;
        }
        if (($entry['mode'] & 0170000) !== 0100000 || $entry['nlink'] !== 1) {
            throw new RuntimeException('Website output is not an individually owned regular file.');
        }

        return ['mode'=>$entry['mode'],'uid'=>$entry['uid'],'gid'=>$entry['gid'],'dev'=>$entry['dev'],
            'ino'=>$entry['ino'],'size'=>$entry['size'],'mtime'=>$entry['mtime'],'ctime'=>$entry['ctime']];
    }
}
