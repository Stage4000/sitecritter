<?php

declare(strict_types=1);

namespace App\Services;

final class BuilderFormEndpoint
{
    /** @return array{action:string,script:string}|null */
    public static function fromPlatformUrl(mixed $url, mixed $websiteId, mixed $pageId): ?array
    {
        $websiteId = self::positiveId($websiteId);
        $pageId = self::positiveId($pageId);
        if ($websiteId === null || $pageId === null || !is_string($url)
            || str_contains($url, chr(92)) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        $scheme = match (strtolower($parts['scheme'])) {
            'https' => 'https://',
            'http' => 'http://',
            default => null,
        };
        if ($scheme === null) {
            return null;
        }
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $base = $scheme . $parts['host'] . $port . rtrim($parts['path'] ?? '', '/');

        return [
            'action' => $base . '/forms/submit/' . $websiteId . '/' . $pageId,
            'script' => $base . '/assets/builder-form-attempt.js',
        ];
    }

    private static function positiveId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (!is_string($value) || !ctype_digit($value)) {
            return null;
        }
        $id = (int) $value;
        return $id > 0 && (string) $id === $value ? $id : null;
    }
}
