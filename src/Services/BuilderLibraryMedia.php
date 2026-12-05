<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Closed, integrity-pinned public illustrations; never a general image resolver. */
final class BuilderLibraryMedia
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** @var array<string,array{sha256:string,alternative:string}> */
    private const FILES = [
        '/assets/builder-demos/studio-hero.webp' => [
            'sha256' => '500a08eb2a1ba16568d4d832b7171879088f0420c52548ba8eabd96b4ffaf498',
            'alternative' => 'Illustrated green studio with a curved desk, computer, sofa and large window.',
        ],
        '/assets/builder-demos/studio-detail.webp' => [
            'sha256' => '681ec621417d35bc628d296ba20369f9b5532e2175b2bb1a21e4e08a67ae39dc',
            'alternative' => 'Illustrated desk with fabric swatches, a notebook, color samples and a brass lamp.',
        ],
        '/assets/builder-demos/advisory-hero.webp' => [
            'sha256' => 'c0870f40ae4dd4950b6ee95c27cbc0a9a09571f778c44a2e301772d4be8fc42d',
            'alternative' => 'Illustrated meeting room with an oval table, laptop, chairs and blank cards pinned to a blue wall.',
        ],
        '/assets/builder-demos/advisory-detail.webp' => [
            'sha256' => '14dad57abbd08cec90b92e9fba074a8902fc5899edb289660eeeaef44a3301cd',
            'alternative' => 'Illustrated open notebook and fountain pen beside tiles showing a target, bar chart and chess knight.',
        ],
    ];

    private static ?bool $admission = null;

    /** Exact whitelist membership; an ordinary string can still be unknown. */
    public static function known(mixed $path): bool
    {
        return is_string($path) && isset(self::FILES[$path]);
    }

    public static function supports(mixed $path): bool
    {
        if (!is_string($path) || !self::known($path)) return false;
        try {
            self::read($path);
            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /** Read the exact packaged file through a read-only stream; reject aliases and changed bytes. */
    public static function read(string $path): string
    {
        $absolute = self::canonicalPath($path);
        $stream = @fopen($absolute, 'rb');
        if ($stream === false) throw new RuntimeException('Library illustration cannot be read.');
        try {
            $opened = fstat($stream);
            if ($opened === false || ($opened['mode'] & 0170000) !== 0100000
                || $opened['size'] < 1 || $opened['size'] > self::MAX_BYTES) {
                throw new RuntimeException('Library illustration is not a bounded regular file.');
            }
            $bytes = @stream_get_contents($stream, self::MAX_BYTES + 1);
            if (!is_string($bytes)) throw new RuntimeException('Library illustration cannot be read.');

            // Check the path again after opening: a replaced path must not identify a different file.
            if (self::canonicalPath($path) !== $absolute) throw new RuntimeException('Library illustration path changed.');
            $current = @lstat($absolute);
            if ($current === false || $current['dev'] !== $opened['dev'] || $current['ino'] !== $opened['ino']) {
                throw new RuntimeException('Library illustration file changed.');
            }
            self::assertBytes($path, $bytes);
            return $bytes;
        } finally {
            fclose($stream);
        }
    }

    /** Pure integrity check, allowing corruption tests without touching packaged assets. */
    public static function assertBytes(string $path, string $bytes): void
    {
        if (!self::known($path)) throw new RuntimeException('Library illustration path is not permitted.');
        $length = strlen($bytes);
        if ($length < 12 || $length > self::MAX_BYTES) throw new RuntimeException('Library illustration size is invalid.');
        if (!hash_equals(self::FILES[$path]['sha256'], hash('sha256', $bytes))) {
            throw new RuntimeException('Library illustration fingerprint does not match.');
        }
        $container = unpack('Vsize', substr($bytes, 4, 4));
        if (substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP'
            || !is_array($container) || ($container['size'] ?? null) !== $length - 8) {
            throw new RuntimeException('Library illustration is not a complete WebP container.');
        }
        $image = @getimagesizefromstring($bytes);
        if (!is_array($image) || $image[2] !== IMAGETYPE_WEBP || $image['mime'] !== 'image/webp'
            || $image[0] < 1 || $image[1] < 1) {
            throw new RuntimeException('Library illustration is not a valid WebP image.');
        }
    }

    public static function alternative(string $path): string
    {
        if (!self::known($path)) throw new RuntimeException('Library illustration path is not permitted.');
        return self::FILES[$path]['alternative'];
    }

    /** True only after the ordinary parser admits the exact public library path unchanged. */
    public static function admitted(): bool
    {
        if (self::$admission !== null) return self::$admission;
        self::$admission = false;
        // Stacked is built in: this probe never needs a gallery-source registry lookup.
        $probe = '[{"type":"gallery","heading":"Library media admission check","items":["/assets/builder-demos/studio-hero.webp"],"style":{"layout":"stacked","tone":"light","spacing":"normal"}}]';
        try {
            $parsed = BuilderBlockStack::parse($probe, [], 'https://platform.example.test');
            self::$admission = ($parsed[0]['type'] ?? null) === 'gallery'
                && ($parsed[0]['items'] ?? null) === ['/assets/builder-demos/studio-hero.webp']
                && ($parsed[0]['style']['layout'] ?? null) === 'stacked';
        } catch (BuilderPageValidationException) {
            self::$admission = false;
        }
        return self::$admission;
    }

    private static function canonicalPath(string $path): string
    {
        if (!self::known($path)) throw new RuntimeException('Library illustration path is not permitted.');
        $public = dirname(__DIR__, 2) . '/public';
        $absolute = $public . $path;
        foreach ([$public, $public . '/assets', $public . '/assets/builder-demos', $absolute] as $component) {
            clearstatcache(true, $component);
            if (is_link($component)) throw new RuntimeException('Library illustration cannot use a symbolic link.');
        }
        if (realpath($absolute) !== $absolute || !is_file($absolute)) {
            throw new RuntimeException('Library illustration is missing or noncanonical.');
        }
        return $absolute;
    }
}
