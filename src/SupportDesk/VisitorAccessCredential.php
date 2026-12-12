<?php
declare(strict_types=1);

namespace App\SupportDesk;

/** Validates visitor capabilities and serializes site-bound access for the browser. */
final class VisitorAccessCredential
{
    public const MAX_AGE = 86400;

    private const ATTRIBUTES = '; Path=/; Secure; HttpOnly; SameSite=None; Partitioned';

    public static function name(string $site): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $site)) {
            throw new SupportError('Invalid support site.');
        }

        return '__Host-sc-visitor-' . hash('sha256', $site);
    }

    /** @param array<string,mixed> $cookies
     * @return array{creationId:string, capability:string}|null
     */
    public static function read(string $site, array $cookies): ?array
    {
        $value = $cookies[self::name($site)] ?? null;
        if (!is_string($value)
            || preg_match('/^v1\.([A-Za-z0-9_-]{16,64})\.([a-f0-9]{64})$/D', $value, $parts) !== 1) {
            return null;
        }

        return ['creationId' => $parts[1], 'capability' => $parts[2]];
    }

    public static function set(string $site, string $creationId, string $capability, int $remainingSeconds): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $creationId)
            || !self::validCapability($capability)
            || $remainingSeconds < 1 || $remainingSeconds > self::MAX_AGE) {
            throw new SupportError('Invalid visitor access cookie.');
        }

        return self::name($site) . '=v1.' . $creationId . '.' . $capability
            . '; Max-Age=' . $remainingSeconds . self::ATTRIBUTES;
    }

    /** Identifies the validated browser capability without returning the bearer. */
    public static function fingerprint(string $capability): string
    {
        self::assertCapability($capability);
        return hash('sha256', $capability);
    }

    public static function assertCapability(string $capability): void
    {
        if (!self::validCapability($capability)) {
            throw new SupportError('Conversation access required.', 401);
        }
    }

    private static function validCapability(string $value): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }

    public static function clear(string $site): string
    {
        return self::name($site) . '=; Max-Age=0' . self::ATTRIBUTES;
    }
}
