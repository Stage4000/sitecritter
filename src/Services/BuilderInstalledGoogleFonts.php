<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Read operator-installed WOFF2 packages locally. Never resolves customer asset URLs. */
final class BuilderInstalledGoogleFonts
{
    private const MAX_MANIFEST_BYTES = 262144;
    private const MAX_PACKAGE_BYTES = 6291456;
    private const MAX_FACES = 32;
    private const MAX_FAMILY_ENTRIES = 16384;
    private const MAX_PACKAGE_ENTRIES = 128;

    public function __construct(private readonly string $packageRoot) {}

    /**
     * @return array{family_id:string,alias:string,faces:list<array{path:string,style:'normal'|'italic',weight_min:int|float,weight_max:int|float}>,files:array<string,string>}|null
     */
    public function load(string $familyId): ?array
    {
        if (preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $familyId) !== 1 || strlen($familyId) > 100) {
            throw new RuntimeException('Invalid installed font family ID.');
        }
        $configuredRoot = rtrim($this->packageRoot, '/');
        clearstatcache(true);
        $root = realpath($configuredRoot);
        if ($root === false || $root !== $configuredRoot || !is_dir($root)) {
            throw new RuntimeException('Installed font root must be a canonical directory.');
        }
        $rootIdentity = self::directoryIdentity($root);
        if ($rootIdentity === null) throw new RuntimeException('Installed font root must be a canonical directory.');
        $dir = self::entries($root, self::MAX_FAMILY_ENTRIES)[$familyId] ?? null;
        if (self::directoryIdentity($root) !== $rootIdentity) {
            throw new RuntimeException('Installed font root changed during lookup.');
        }
        if ($dir === null) return null;
        $directoryIdentity = self::directoryIdentity($dir);
        if ($directoryIdentity === null || dirname($dir) !== $root) {
            throw new RuntimeException('Unsafe installed font directory.');
        }
        $entries = self::entries($dir, self::MAX_PACKAGE_ENTRIES);

        $manifest = json_decode(self::read($entries, 'manifest.json', self::MAX_MANIFEST_BYTES), true, 16);
        $transform = is_array($manifest) ? ($manifest['transform'] ?? null) : null;
        if (!is_array($manifest) || ($manifest['version'] ?? null) !== 2
            || ($manifest['family_id'] ?? null) !== $familyId || !self::isDigest($manifest['license_sha256'] ?? null)
            || !is_string($manifest['source_commit'] ?? null) || preg_match('/\A[a-f0-9]{40}\z/D', $manifest['source_commit']) !== 1
            || !is_array($transform) || ($transform['format'] ?? null) !== 'woff2'
            || ($transform['fonttools'] ?? null) !== '4.62.1' || ($transform['brotli'] ?? null) !== '1.2.0'
            || ($transform['subset'] ?? null) !== false
            || !is_array($manifest['faces'] ?? null) || !array_is_list($manifest['faces'])
            || count($manifest['faces']) < 1 || count($manifest['faces']) > self::MAX_FACES
            || !is_string($manifest['license'] ?? null)
            || !in_array($manifest['license'], ['OFL.txt', 'LICENSE.txt', 'LICENCE.txt', 'UFL.txt'], true)) {
            throw new RuntimeException('Unsupported installed font manifest.');
        }
        $noticePath = 'fonts/' . $manifest['license_sha256'] . '.txt';
        $notice = self::read($entries, $manifest['license'], BuilderReleaseFontFiles::MAX_NOTICE_BYTES);
        if (!BuilderReleaseFontFiles::isValid($noticePath, $notice)) {
            throw new RuntimeException('Installed font notice failed verification.');
        }
        $files = [$noticePath => $notice];
        $bytes = strlen($notice);
        $faces = [];
        foreach ($manifest['faces'] as $face) {
            if (!is_array($face) || ($face['format'] ?? null) !== 'woff2' || !self::isDigest($face['sha256'] ?? null)
                || !self::isDigest($face['source_sha256'] ?? null) || !is_string($face['file'] ?? null)
                || $face['file'] !== $face['sha256'] . '.woff2'
                || !is_int($face['bytes'] ?? null) || $face['bytes'] < 1 || $face['bytes'] > BuilderReleaseFontFiles::MAX_FACE_BYTES
                || !in_array($face['css_style'] ?? null, ['normal', 'italic'], true)
                || !self::validWeight($face['weight_min'] ?? null) || !self::validWeight($face['weight_max'] ?? null)
                || $face['weight_min'] > $face['weight_max']) {
                throw new RuntimeException('Invalid installed font face descriptor.');
            }
            $path = 'fonts/' . $face['file'];
            if (isset($files[$path]) || $bytes + $face['bytes'] > self::MAX_PACKAGE_BYTES) {
                throw new RuntimeException('Duplicate or oversized installed font package.');
            }
            $font = self::read($entries, $face['file'], $face['bytes']);
            if (strlen($font) !== $face['bytes'] || !BuilderReleaseFontFiles::isValid($path, $font)) {
                throw new RuntimeException('Installed font face failed verification.');
            }
            $bytes += strlen($font);
            $files[$path] = $font;
            $faces[] = ['path' => $path, 'style' => $face['css_style'],
                'weight_min' => $face['weight_min'], 'weight_max' => $face['weight_max']];
        }
        if (self::directoryIdentity($root) !== $rootIdentity || self::directoryIdentity($dir) !== $directoryIdentity) {
            throw new RuntimeException('Installed font directory changed during read.');
        }
        return ['family_id' => $familyId, 'alias' => 'sc-gf-' . $familyId, 'faces' => $faces, 'files' => $files];
    }

    private static function isDigest(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/D', $value) === 1;
    }

    private static function validWeight(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value) && $value >= 1 && $value <= 1000;
    }

    /** @return array{dev:int,ino:int}|null */
    private static function directoryIdentity(string $path): ?array
    {
        clearstatcache(true);
        $stat = @lstat($path);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0040000 || realpath($path) !== $path) return null;
        return ['dev' => $stat['dev'], 'ino' => $stat['ino']];
    }

    /** @return array<string,string> */
    private static function entries(string $directory, int $limit): array
    {
        $paths = [];
        $seen = 0;
        try {
            $iterator = new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO);
            /** @var \SplFileInfo $entry */
            foreach ($iterator as $entry) {
                if (++$seen > $limit) throw new RuntimeException('Installed font directory exceeds its entry limit.');
                $paths[$entry->getFilename()] = $entry->getPathname();
            }
        } catch (\UnexpectedValueException) {
            throw new RuntimeException('Installed font directory could not be read.');
        }
        return $paths;
    }

    /** @param array<string,string> $entries */
    private static function read(array $entries, string $name, int $limit): string
    {
        // Manifest values are selectors for existing entries, never filesystem paths.
        $path = $entries[$name] ?? null;
        if ($path === null) throw new RuntimeException('Unsafe or missing installed font file.');
        clearstatcache(true);
        $before = @lstat($path);
        if (!is_array($before) || ($before['mode'] & 0170000) !== 0100000
            || $before['size'] < 1 || $before['size'] > $limit || realpath($path) !== $path) {
            throw new RuntimeException('Unsafe or missing installed font file.');
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) throw new RuntimeException('Cannot read installed font file.');
        try {
            $opened = fstat($handle);
            if ($opened === false || !self::sameFile($before, $opened)) {
                throw new RuntimeException('Installed font file changed during read.');
            }
            $content = stream_get_contents($handle, $limit + 1);
            $finished = fstat($handle);
            clearstatcache(true);
            $saved = @lstat($path);
            if (!is_string($content) || strlen($content) !== $before['size'] || realpath($path) !== $path
                || $saved === false || $finished === false || !self::sameFile($before, $saved) || !self::sameFile($before, $finished)) {
                throw new RuntimeException('Installed font file changed during read.');
            }
            return $content;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array{dev:int,ino:int,mode:int,size:int,mtime:int,ctime:int} $first
     * @param array{dev:int,ino:int,mode:int,size:int,mtime:int,ctime:int} $second
     */
    private static function sameFile(array $first, array $second): bool
    {
        return $first['dev'] === $second['dev'] && $first['ino'] === $second['ino']
            && $first['mode'] === $second['mode'] && $first['size'] === $second['size']
            && $first['mtime'] === $second['mtime'] && $first['ctime'] === $second['ctime'];
    }
}
