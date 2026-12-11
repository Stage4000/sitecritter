<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Bound actual source bytes separately from the parser's expanded ZIP limits. */
final class BuilderImportInputLimit
{
    public const TOO_LARGE = 'Use a file of up to 1 MB for HTML, 4 MB for JSON, or 32 MB for ZIP.';
    public const TOO_MANY_PAGES = 'A Builder import can contain up to 100 pages.';

    private const HTML_BYTES = 1_048_576;
    private const JSON_BYTES = 4_194_304;
    private const ZIP_BYTES = 33_554_432;

    public static function assertLocalSize(string $path, string $extension): void
    {
        clearstatcache(true, $path);
        $size = str_starts_with($path, '/') ? @filesize($path) : false;
        if ($size === false || !is_file($path) || is_link($path)) {
            throw new RuntimeException('Stored import source file is missing.');
        }
        if ($size > self::bytes($extension)) {
            throw new RuntimeException(self::TOO_LARGE);
        }
    }

    public static function readText(string $path, string $extension): string
    {
        self::assertLocalSize($path, $extension);
        $limit = self::bytes($extension);
        // The extra byte detects growth after the stat without reading an unbounded file.
        $text = @file_get_contents($path, false, null, 0, $limit + 1);
        if (!is_string($text)) {
            throw new RuntimeException($extension === 'json' ? 'Unable to read import source JSON.' : 'Unable to read import source HTML.');
        }
        if (strlen($text) > $limit) {
            throw new RuntimeException(self::TOO_LARGE);
        }

        return $text;
    }

    /** @return int<1, 33554432> */
    private static function bytes(string $extension): int
    {
        return match ($extension) {
            'html', 'htm' => self::HTML_BYTES,
            'json' => self::JSON_BYTES,
            'zip' => self::ZIP_BYTES,
            default => throw new RuntimeException('Unsupported import source format.'),
        };
    }
}
