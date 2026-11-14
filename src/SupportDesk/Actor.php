<?php
declare(strict_types=1);
namespace App\SupportDesk;

/** An agent ID must come from the platform's current authenticated session.
 * Visitor capabilities are secrets. Never derive an actor from a typed email. */
final class Actor
{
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
        if (!preg_match('/^[a-f0-9]{64}$/D', $capability)) {
            throw new SupportError('Conversation access required.', 401);
        }
        return new self('visitor', 0, $capability);
    }
}
