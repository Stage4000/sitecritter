<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Approved visitor paths and a configured platform origin; request hosts never choose publication destinations. */
final class StoreCatalogUrls
{
    public static function path(string $key, string $kind = 'index', ?int $id = null): string
    {
        if (preg_match('/\A[a-f0-9]{32}\z/D', $key) !== 1) {
            throw new InvalidArgumentException('The public catalog address is unavailable.');
        }
        $base = '/store/' . $key;
        if ($kind === 'index' && $id === null) { return $base; }
        if ($kind === 'shopping-list' && $id === null) { return $base . '/list'; }
        if ($kind === 'product' && $id !== null && $id > 0) { return $base . '/products/' . $id; }
        throw new InvalidArgumentException('The catalog page is unavailable.');
    }

    public static function mediaPath(string $key, string $sha256, string $extension): string
    {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $sha256) !== 1 || !in_array($extension, ['png', 'jpg', 'gif', 'webp'], true)) {
            throw new InvalidArgumentException('The catalog photo address is unavailable.');
        }
        return self::path($key) . '/media/' . $sha256 . '.' . $extension;
    }

    /** @return array{sha256:string,extension:string} */
    public static function mediaParts(mixed $filename): array
    {
        if (!is_string($filename) || preg_match('/\A([a-f0-9]{64})\.(png|jpg|gif|webp)\z/D', $filename, $parts) !== 1) {
            throw new InvalidArgumentException('The catalog photo address is unavailable.');
        }
        return ['sha256' => $parts[1], 'extension' => $parts[2]];
    }

    public static function publicUrl(mixed $configuredUrl, string $key): string
    {
        if (!is_string($configuredUrl) || strlen($configuredUrl) > 2048 || preg_match('/[\x00-\x20\x7f]/', $configuredUrl) === 1) {
            throw new InvalidArgumentException('The public platform address could not be verified.');
        }
        $parts = parse_url($configuredUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new InvalidArgumentException('The public platform address could not be verified.');
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if ($scheme !== 'https' && !($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true))) {
            throw new InvalidArgumentException('Use a verified HTTPS platform address for the catalog.');
        }
        $ipv6 = str_starts_with($host, '[') && str_ends_with($host, ']')
            && filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (!$ipv6 && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw new InvalidArgumentException('The public platform address could not be verified.');
        }
        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '') . self::path($key);
    }
}
