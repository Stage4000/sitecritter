<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Visitor destinations come from application configuration, never a posted Host or return URL. */
final class ForumPublicationUrls
{
    public static function path(string $key, string $kind = 'index', ?int $id = null): string
    {
        if (preg_match('/\A[a-f0-9]{32}\z/D', $key) !== 1) {
            throw new InvalidArgumentException('The reading area address is unavailable.');
        }
        $base = '/community/' . $key;
        if ($kind === 'index' && $id === null) { return $base; }
        if ($id === null || $id < 1) { throw new InvalidArgumentException('The reading area page is unavailable.'); }
        return match ($kind) {
            'category' => $base . '/categories/' . $id,
            'thread' => $base . '/threads/' . $id,
            default => throw new InvalidArgumentException('The reading area page is unavailable.'),
        };
    }

    public static function publicUrl(mixed $configuredUrl, string $key): string
    {
        if (!is_string($configuredUrl) || strlen($configuredUrl) > 2048
            || preg_match('/[\x00-\x20\x7f]/', $configuredUrl) === 1) {
            throw new InvalidArgumentException('The public platform address could not be verified.');
        }
        $parts = parse_url($configuredUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new InvalidArgumentException('The public platform address could not be verified.');
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if ($scheme !== 'https' && !($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true))) {
            throw new InvalidArgumentException('Use a verified HTTPS platform address for public reading.');
        }
        $ipv6 = str_starts_with($host, '[') && str_ends_with($host, ']')
            && filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (!$ipv6 && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw new InvalidArgumentException('The public platform address could not be verified.');
        }
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        return $scheme . '://' . $host . $port . self::path($key);
    }
}
