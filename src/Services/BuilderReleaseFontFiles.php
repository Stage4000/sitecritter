<?php
declare(strict_types=1);

namespace App\Services;

/** Content-addressed, non-executable pieces of a checked Builder release. No network access. */
final class BuilderReleaseFontFiles
{
    public const MAX_FACE_BYTES = 2097152;
    public const MAX_NOTICE_BYTES = 65536;

    public static function contentType(string $path): ?string
    {
        if (preg_match('~\Afonts/[a-f0-9]{64}\.(woff2|txt)\z~D', $path, $match) !== 1) return null;
        return $match[1] === 'woff2' ? 'font/woff2' : 'text/plain; charset=UTF-8';
    }

    public static function isValid(string $path, string $bytes): bool
    {
        $mime = self::contentType($path);
        if ($mime === null || !hash_equals(substr($path, strlen('fonts/'), 64), hash('sha256', $bytes))) return false;
        $length = strlen($bytes);
        if ($mime === 'text/plain; charset=UTF-8') {
            return $length > 0 && $length <= self::MAX_NOTICE_BYTES
                && preg_match('//u', $bytes) === 1 && !str_contains($bytes, "\0") && trim($bytes) !== '';
        }
        // Cheap bounds and corruption checks; not a substitute for decoding with a real font parser before staging.
        if ($length < 50 || $length > self::MAX_FACE_BYTES || !str_starts_with($bytes, 'wOF2')) return false;
        $numbers = unpack('Nlength/ntables/nreserved/Nsfnt/Ncompressed', substr($bytes, 8, 16));
        return is_array($numbers) && $numbers['length'] === $length && $numbers['reserved'] === 0
            && $numbers['tables'] >= 1 && $numbers['tables'] <= 256 && $numbers['compressed'] >= 1
            && $numbers['compressed'] < $length - 48 && $numbers['sfnt'] >= 12 && $numbers['sfnt'] <= 33554432;
    }
}
