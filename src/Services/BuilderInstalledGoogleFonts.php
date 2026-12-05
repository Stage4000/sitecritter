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
        $dir = $root . '/' . $familyId;
        if (is_link($dir) || (file_exists($dir) && (!is_dir($dir) || realpath($dir) !== $dir))) {
            throw new RuntimeException('Unsafe installed font directory.');
        }
        if (!is_dir($dir)) return null;

        $manifest = json_decode(self::read($dir . '/manifest.json', self::MAX_MANIFEST_BYTES), true, 16);
        $transform = is_array($manifest) ? ($manifest['transform'] ?? null) : null;
        if (!is_array($manifest) || ($manifest['version'] ?? null) !== 2
            || ($manifest['family_id'] ?? null) !== $familyId || !self::isDigest($manifest['license_sha256'] ?? null)
            || !is_string($manifest['source_commit'] ?? null) || preg_match('/\A[a-f0-9]{40}\z/D', $manifest['source_commit']) !== 1
            || !is_array($transform) || ($transform['format'] ?? null) !== 'woff2'
            || ($transform['fonttools'] ?? null) !== '4.62.1' || ($transform['brotli'] ?? null) !== '1.2.0'
            || ($transform['subset'] ?? null) !== false
            || !is_array($manifest['faces'] ?? null) || !array_is_list($manifest['faces'])
            || count($manifest['faces']) < 1 || count($manifest['faces']) > self::MAX_FACES
            || !in_array($manifest['license'] ?? null, ['OFL.txt', 'LICENSE.txt', 'LICENCE.txt', 'UFL.txt'], true)) {
            throw new RuntimeException('Unsupported installed font manifest.');
        }
        $noticePath = 'fonts/' . $manifest['license_sha256'] . '.txt';
        $notice = self::read($dir . '/' . $manifest['license'], BuilderReleaseFontFiles::MAX_NOTICE_BYTES);
        if (!BuilderReleaseFontFiles::isValid($noticePath, $notice)) {
            throw new RuntimeException('Installed font notice failed verification.');
        }
        $files = [$noticePath => $notice];
        $bytes = strlen($notice);
        $faces = [];
        foreach ($manifest['faces'] as $face) {
            if (!is_array($face) || ($face['format'] ?? null) !== 'woff2' || !self::isDigest($face['sha256'] ?? null)
                || !self::isDigest($face['source_sha256'] ?? null) || ($face['file'] ?? null) !== $face['sha256'] . '.woff2'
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
            $font = self::read($dir . '/' . $face['file'], $face['bytes']);
            if (strlen($font) !== $face['bytes'] || !BuilderReleaseFontFiles::isValid($path, $font)) {
                throw new RuntimeException('Installed font face failed verification.');
            }
            $bytes += strlen($font);
            $files[$path] = $font;
            $faces[] = ['path' => $path, 'style' => $face['css_style'],
                'weight_min' => $face['weight_min'], 'weight_max' => $face['weight_max']];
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

    private static function read(string $path, int $limit): string
    {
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
            if (!is_array($opened) || $opened['dev'] !== $before['dev'] || $opened['ino'] !== $before['ino']
                || $opened['size'] !== $before['size']) {
                throw new RuntimeException('Installed font file changed during read.');
            }
            $content = stream_get_contents($handle, $limit + 1);
            if (!is_string($content) || strlen($content) !== $before['size']) {
                throw new RuntimeException('Installed font file changed during read.');
            }
            return $content;
        } finally {
            fclose($handle);
        }
    }
}
