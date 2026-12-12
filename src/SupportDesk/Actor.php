<?php
declare(strict_types=1);
namespace App\SupportDesk;

/** An agent ID must come from the platform's current authenticated session.
 * Visitor capabilities are secrets. Never derive an actor from a typed email. */
final class Actor
{
    public const VISITOR_COOKIE_MAX_AGE = 86400;

    private const VISITOR_COOKIE_ATTRIBUTES = '; Path=/; Secure; HttpOnly; SameSite=None; Partitioned';

    private function __construct(
        public readonly string $kind,
        public readonly int $userId,
        public readonly string $token
    ) {}
    public static function agent(int $authenticatedUserId): self
    {
        if ($authenticatedUserId < 1) { throw new SupportError('Authentication required.', 401); }
        return new self('agent', $authenticatedUserId, '');
    }
    public static function visitor(string $capability): self
    {
        self::assertCapability($capability);
        return new self('visitor', 0, $capability);
    }

    public static function visitorCookieName(string $site): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $site)) {
            throw new SupportError('Invalid support site.');
        }

        return '__Host-sc-visitor-' . hash('sha256', $site);
    }

    /** @param array<string,mixed> $cookies
     * @return array{creationId:string, capability:string}|null
     */
    public static function readVisitorCookie(string $site, array $cookies): ?array
    {
        $value = $cookies[self::visitorCookieName($site)] ?? null;
        if (!is_string($value)
            || preg_match('/^v1\.([A-Za-z0-9_-]{16,64})\.([a-f0-9]{64})$/D', $value, $parts) !== 1) {
            return null;
        }

        return ['creationId' => $parts[1], 'capability' => $parts[2]];
    }

    public static function setVisitorCookie(string $site, string $creationId, string $capability, int $remainingSeconds): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $creationId)
            || !self::validCapability($capability)
            || $remainingSeconds < 1 || $remainingSeconds > self::VISITOR_COOKIE_MAX_AGE) {
            throw new SupportError('Invalid visitor access cookie.');
        }

        return self::visitorCookieName($site) . '=v1.' . $creationId . '.' . $capability
            . '; Max-Age=' . $remainingSeconds . self::VISITOR_COOKIE_ATTRIBUTES;
    }

    /** Identifies the validated browser capability without returning the bearer. */
    public static function visitorFingerprint(string $capability): string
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

    public static function clearVisitorCookie(string $site): string
    {
        return self::visitorCookieName($site) . '=; Max-Age=0' . self::VISITOR_COOKIE_ATTRIBUTES;
    }
}
