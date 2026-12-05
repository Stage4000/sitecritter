<?php
declare(strict_types=1);

namespace App\Services;

/** Small, operator-built inventory of packages; no font binaries read on the browse path. */
final class BuilderGoogleFontAvailability
{
    public const FILE = 'installed-fonts-v1.json';
    private const MAX_BYTES = 262144;

    /** @return array<string,true> */
    public static function read(string $root): array
    {
        $dir = rtrim($root, '/');
        if ($dir === '' || realpath($dir) !== $dir || !is_dir($dir)) return [];
        $path = $dir . '/' . self::FILE;
        if (realpath($path) !== $path || !is_file($path)) return [];
        $raw = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_BYTES) return [];
        $data = json_decode($raw, true, 4);
        if (!is_array($data) || ($data['version'] ?? null) !== 1
            || !is_array($data['families'] ?? null) || !array_is_list($data['families'])) return [];
        $ids = [];
        foreach ($data['families'] as $id) {
            if (!is_string($id) || BuilderGoogleFontCatalog::find($id) === null || isset($ids[$id])) return [];
            $ids[$id] = true;
        }
        return $ids;
    }
}
