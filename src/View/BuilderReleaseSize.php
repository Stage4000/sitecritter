<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderReleaseAssets;

/** Count the final file map once, after image reuse and bundled font selection. */
final class BuilderReleaseSize
{
    /**
     * Presentation only. Missing or inconsistent data must not suggest free space.
     *
     * @return array{used:int,remaining:int,images:int,imageBytes:int,largest:int}|null
     */
    public static function measure(mixed $manifestFiles, mixed $files): ?array
    {
        if (!is_array($manifestFiles) || !is_array($files) || !isset($files['index.html'])
            || count($manifestFiles) !== count($files)) {
            return null;
        }

        $used = $images = $imageBytes = $largest = 0;
        foreach ($manifestFiles as $path => $entry) {
            if (!is_string($path) || !is_array($entry) || !is_string($files[$path] ?? null)) {
                return null;
            }
            $bytes = strlen($files[$path]);
            if ($bytes === 0 || ($entry['size'] ?? null) !== $bytes
                || $bytes > BuilderReleaseAssets::SNAPSHOT_LIMIT - $used) {
                return null;
            }
            $used += $bytes;
            if (str_starts_with($path, 'media/')) {
                ++$images;
                $imageBytes += $bytes;
                $largest = max($largest, $bytes);
            }
        }

        return [
            'used' => $used,
            'remaining' => BuilderReleaseAssets::SNAPSHOT_LIMIT - $used,
            'images' => $images,
            'imageBytes' => $imageBytes,
            'largest' => $largest,
        ];
    }

    /** Round down so the summary never promises room for a larger file. */
    public static function remaining(int $bytes): string
    {
        return match (true) {
            $bytes === 0 => 'at the limit',
            $bytes === 1 => '1 byte left',
            $bytes < 1000 => $bytes . ' bytes left',
            default => number_format(intdiv($bytes, 1000)) . ' KB left',
        };
    }
}
