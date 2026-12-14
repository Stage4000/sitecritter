<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Closed, integrity-pinned public illustrations; never a general image resolver. */
final class BuilderLibraryMedia
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** @var array<string,array{file:string,title:string,sha256:string,alternative:string}> */
    private const FILES = [
        '/assets/builder-demos/studio-hero.webp' => [
            'file' => 'studio-hero.webp',
            'title' => 'Design studio',
            'sha256' => '500a08eb2a1ba16568d4d832b7171879088f0420c52548ba8eabd96b4ffaf498',
            'alternative' => 'Illustrated green studio with a curved desk, computer, sofa and large window.',
        ],
        '/assets/builder-demos/studio-detail.webp' => [
            'file' => 'studio-detail.webp',
            'title' => 'Swatches and sketches',
            'sha256' => '681ec621417d35bc628d296ba20369f9b5532e2175b2bb1a21e4e08a67ae39dc',
            'alternative' => 'Illustrated desk with fabric swatches, a notebook, color samples and a brass lamp.',
        ],
        '/assets/builder-demos/advisory-hero.webp' => [
            'file' => 'advisory-hero.webp',
            'title' => 'Meeting room',
            'sha256' => 'c0870f40ae4dd4950b6ee95c27cbc0a9a09571f778c44a2e301772d4be8fc42d',
            'alternative' => 'Illustrated meeting room with an oval table, laptop, chairs and blank cards pinned to a blue wall.',
        ],
        '/assets/builder-demos/advisory-detail.webp' => [
            'file' => 'advisory-detail.webp',
            'title' => 'Planning desk',
            'sha256' => '14dad57abbd08cec90b92e9fba074a8902fc5899edb289660eeeaef44a3301cd',
            'alternative' => 'Illustrated open notebook and fountain pen beside tiles showing a target, bar chart and chess knight.',
        ],
        '/assets/builder-demos/table-hero.webp' => [
            'file' => 'table-hero.webp',
            'title' => 'Dining room',
            'sha256' => 'e4504d69848e671f1de5b0e803f96fd0c03c2fbe4e801e95d7e76c6ee9f3b318',
            'alternative' => 'Illustrated terracotta restaurant dining room with round tables, upholstered booths, pendant lights and an arched window.',
        ],
        '/assets/builder-demos/table-detail.webp' => [
            'file' => 'table-detail.webp',
            'title' => 'Roasted vegetables',
            'sha256' => 'da5e368aca1def8c06cdbe9139f4c0ac24fb3ab9f97c72fbfba747003c1a117b',
            'alternative' => 'Illustrated plate of roasted vegetables and herbs on a terracotta table with bowls and an oil jug.',
        ],
        '/assets/builder-demos/stay-hero.webp' => [
            'file' => 'stay-hero.webp',
            'title' => 'Forest cabin',
            'sha256' => '24286f805470b053c0134bb5f29a3939404212f1c919ca22b5779cfd3a53016c',
            'alternative' => 'Illustrated timber cabin with a stone terrace, lit windows and a garden beside a misty forest.',
        ],
        '/assets/builder-demos/stay-detail.webp' => [
            'file' => 'stay-detail.webp',
            'title' => 'Cabin retreat',
            'sha256' => '5d4d951f20b69eb4705d4d44f7c6344adfdb9617cadc2023e9a2f149874ca61e',
            'alternative' => 'Illustrated bedroom with a carved wooden bed, green blanket, armchair and garden-facing window.',
        ],
        '/assets/builder-demos/auto-hero.webp' => [
            'file' => 'auto-hero.webp',
            'title' => 'Service garage',
            'sha256' => '1d4d0192da4a2d2e3d527b53102be97b443161fe7ba65735e9fa87aa4ee0e92e',
            'alternative' => 'Illustrated dark blue car in a workshop with a lift, tool wall and wheeled yellow cabinet.',
        ],
        '/assets/builder-demos/auto-detail.webp' => [
            'file' => 'auto-detail.webp',
            'title' => 'Repair bench',
            'sha256' => 'c256ab822898cb717cc089070bd522f57b1bf3c9c2511236fd244c4c2902256f',
            'alternative' => 'Illustrated workbench with a brake disc, torque wrench, sockets and a portable inspection lamp.',
        ],
    ];

    private static ?bool $admission = null;

    /** Exact whitelist membership; an ordinary string can still be unknown. */
    /** @return list<string> */
    public static function paths(): array
    {
        return array_keys(self::FILES);
    }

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
        $before = @lstat($absolute);
        if ($before === false || ($before['mode'] & 0170000) !== 0100000
            || $before['size'] < 1 || $before['size'] > self::MAX_BYTES) {
            throw new RuntimeException('Library illustration is not a bounded regular file.');
        }
        $stream = @fopen($absolute, 'rb');
        if ($stream === false) throw new RuntimeException('Library illustration cannot be read.');
        try {
            $opened = fstat($stream);
            if ($opened === false || !self::sameFile($before, $opened)) {
                throw new RuntimeException('Library illustration file changed.');
            }
            $bytes = @stream_get_contents($stream, self::MAX_BYTES + 1);
            if (!is_string($bytes) || strlen($bytes) !== $before['size']) {
                throw new RuntimeException('Library illustration cannot be read.');
            }

            // Check the path again after opening: a replaced path must not identify a different file.
            if (self::canonicalPath($path) !== $absolute) throw new RuntimeException('Library illustration path changed.');
            $current = @lstat($absolute);
            $finished = fstat($stream);
            if ($current === false || $finished === false
                || !self::sameFile($before, $current) || !self::sameFile($before, $finished)) {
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

    /** @return list<array{path:string,title:string,alt:string}> */
    public static function illustrations(): array
    {
        $choices = [];
        foreach (self::FILES as $path => $file) {
            $choices[] = ['path' => $path, 'title' => $file['title'], 'alt' => $file['alternative']];
        }
        return $choices;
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

    /**
     * @param array<array-key,int> $first
     * @param array<array-key,int> $second
     */
    private static function sameFile(array $first, array $second): bool
    {
        foreach (['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'] as $field) {
            if (!isset($first[$field], $second[$field]) || $first[$field] !== $second[$field]) {
                return false;
            }
        }
        return true;
    }

    private static function canonicalPath(string $path): string
    {
        // The request selects a packaged filename from the registry; it never becomes a filesystem path.
        $filename = self::FILES[$path]['file'] ?? null;
        if ($filename === null) throw new RuntimeException('Library illustration path is not permitted.');
        $public = dirname(__DIR__, 2) . '/public';
        $absolute = $public . '/assets/builder-demos/' . $filename;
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
