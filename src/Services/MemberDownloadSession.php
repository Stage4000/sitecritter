<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class MemberDownloadSession
{
    private const IDENTITY = '_paid_access_download_identity';
    private const CSRF = '_paid_access_download_csrf';

    public function member(string $portal): ?int
    {
        $identity = $_SESSION[self::IDENTITY] ?? null;
        if (!is_array($identity) || ($identity['portal'] ?? null) !== $portal
            || !is_int($identity['member'] ?? null) || !is_int($identity['expires'] ?? null) || $identity['expires'] <= time()) {
            return null;
        }

        return $identity['member'];
    }

    public function signIn(string $portal, int $member): void
    {
        $this->rotate();
        $_SESSION[self::IDENTITY] = ['portal' => $portal, 'member' => $member, 'expires' => time() + 21_600];
        unset($_SESSION[self::CSRF]);
    }

    public function signOut(string $portal): void
    {
        if (($_SESSION[self::IDENTITY]['portal'] ?? null) === $portal) {
            unset($_SESSION[self::IDENTITY], $_SESSION[self::CSRF]);
        }
    }

    public function csrf(string $portal): string
    {
        $state = $_SESSION[self::CSRF] ?? null;
        if (!is_array($state) || ($state['portal'] ?? null) !== $portal || !is_string($state['token'] ?? null)) {
            $state = ['portal' => $portal, 'token' => bin2hex(random_bytes(32))];
            $_SESSION[self::CSRF] = $state;
        }

        return $state['token'];
    }

    public function verify(string $portal, mixed $input): bool
    {
        $state = $_SESSION[self::CSRF] ?? null;
        return is_array($state) && ($state['portal'] ?? null) === $portal && is_string($state['token'] ?? null)
            && is_string($input) && hash_equals($state['token'], $input);
    }

    protected function rotate(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !session_regenerate_id(true)) {
            throw new RuntimeException('Could not start a private member session.');
        }
    }
}
