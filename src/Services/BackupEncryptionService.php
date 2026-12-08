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
        $format = self::format();

        $key = $this->normalizedKey();
        $iv = \random_bytes($format['ivBytes']);
        $tag = '';
        $ciphertext = \openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $format['context'],
            $format['tagBytes']
        );

        if ($ciphertext === false) {
            throw new RuntimeException('Failed to encrypt backup payload.');
        }

        return [
            'version' => $format['version'],
            'algorithm' => self::CIPHER,
            'aad' => \base64_encode($format['context']),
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
        $format = self::format();

        if (count($payload) !== 6 || ($payload['version'] ?? null) !== $format['version']
            || ($payload['algorithm'] ?? null) !== self::CIPHER) {
            throw new RuntimeException('Encrypted backup payload is invalid.');
        }

        $decodeField = static function (mixed $value): string {
            $decoded = is_string($value) ? \base64_decode($value, true) : false;
            if ($decoded === false || \base64_encode($decoded) !== $value) {
                throw new RuntimeException('Encrypted backup payload is invalid.');
            }
            return $decoded;
        };
        $iv = $decodeField($payload['iv'] ?? null);
        $tag = $decodeField($payload['tag'] ?? null);
        $aad = $decodeField($payload['aad'] ?? null);
        $ciphertext = $decodeField($payload['ciphertext'] ?? null);

        if (strlen($iv) !== $format['ivBytes'] || strlen($tag) !== $format['tagBytes'] || $aad !== $format['context']) {
            throw new RuntimeException('Encrypted backup payload is invalid.');
        }

        $plaintext = \openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->normalizedKey(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $format['context']
        );

        if ($plaintext === false) {
            throw new RuntimeException('Failed to decrypt backup payload.');
        }

        return $plaintext;
    }

    /** @return array{version:1,context:string,ivBytes:12,tagBytes:16} */
    private static function format(): array
    {
        return ['version'=>1, 'context'=>'unified-hosting-backup', 'ivBytes'=>12, 'tagBytes'=>16];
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
