<?php

declare(strict_types=1);

namespace App\Services;

final class BusinessEmailAddress
{
    public const MAX_LOCAL_LENGTH = 64;
    public const INVALID_NAME = 'Use letters, numbers, periods, underscores or hyphens, up to 64 characters. Start and end with a letter or number, and avoid consecutive periods.';

    /** Accept harmless display casing and surrounding spaces, never rewrite an invalid address. */
    public static function localPart(mixed $input): ?string
    {
        if (!is_string($input) || strlen($input) > 128 || preg_match('/[\x00-\x1F\x7F]/', $input) === 1) {
            return null;
        }

        $name = strtolower(trim($input, ' '));
        return strlen($name) <= self::MAX_LOCAL_LENGTH
            && !str_contains($name, '..')
            && preg_match('/\A[a-z0-9](?:[a-z0-9._-]*[a-z0-9])?\z/D', $name) === 1
            ? $name : null;
    }

    /** Compare a saved address to its owned domain without rewriting historical local parts. */
    public static function matchesDomain(mixed $address, mixed $domain): bool
    {
        return is_string($address) && is_string($domain) && filter_var($address, FILTER_VALIDATE_EMAIL) !== false
            && str_ends_with(strtolower($address), '@' . strtolower($domain));
    }

    public static function localAddress(string $name, mixed $domain): ?string
    {
        if (self::localPart($name) !== $name || !is_string($domain)
            || $domain !== strtolower($domain) || !str_contains($domain, '.')
            || filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return null;
        }

        $address = $name . '@' . $domain;
        return strlen($address) <= 254 && filter_var($address, FILTER_VALIDATE_EMAIL) !== false ? $address : null;
    }
}
