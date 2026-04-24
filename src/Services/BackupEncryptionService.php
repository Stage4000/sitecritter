<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class BackupEncryptionService
{
    private const CIPHER = 'aes-256-gcm';

    public function __construct(private readonly string $rawKey)
    {
    }

    /**
     * @return array<string, string|int>
     */
    public function encrypt(string $plaintext): array
    {
        self::assertSupported();

        $key = $this->normalizedKey();
        $iv = \random_bytes(12);
        $tag = '';
        $aad = 'unified-hosting-backup';
        $ciphertext = \openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad
        );

        if ($ciphertext === false) {
            throw new RuntimeException('Failed to encrypt backup payload.');
        }

        return [
            'version' => 1,
            'algorithm' => self::CIPHER,
            'aad' => \base64_encode($aad),
            'iv' => \base64_encode($iv),
            'tag' => \base64_encode((string) $tag),
            'ciphertext' => \base64_encode($ciphertext),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function decrypt(array $payload): string
    {
        self::assertSupported();

        $key = $this->normalizedKey();
        $iv = \base64_decode((string) ($payload['iv'] ?? ''), true);
        $tag = \base64_decode((string) ($payload['tag'] ?? ''), true);
        $aad = \base64_decode((string) ($payload['aad'] ?? ''), true);
        $ciphertext = \base64_decode((string) ($payload['ciphertext'] ?? ''), true);

        if (!is_string($iv) || !is_string($tag) || !is_string($aad) || !is_string($ciphertext)) {
            throw new RuntimeException('Encrypted backup payload is invalid.');
        }

        $plaintext = \openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad
        );

        if ($plaintext === false) {
            throw new RuntimeException('Failed to decrypt backup payload.');
        }

        return $plaintext;
    }

    public static function isSupported(): bool
    {
        return \function_exists('openssl_encrypt')
            && \function_exists('openssl_decrypt')
            && \defined('OPENSSL_RAW_DATA');
    }

    private static function assertSupported(): void
    {
        if (!self::isSupported()) {
            throw new RuntimeException('Backup encryption requires the PHP OpenSSL extension.');
        }
    }

    private function normalizedKey(): string
    {
        $key = \trim($this->rawKey);

        if ($key === '') {
            throw new RuntimeException('Backup offsite encryption key is required.');
        }

        if (\preg_match('/^[A-Fa-f0-9]{64}$/', $key) === 1) {
            $decoded = \hex2bin($key);

            if ($decoded !== false) {
                return $decoded;
            }
        }

        $decoded = \base64_decode($key, true);
        if (is_string($decoded) && \strlen($decoded) === 32) {
            return $decoded;
        }

        return \substr(\hash('sha256', $key, true), 0, 32);
    }
}
