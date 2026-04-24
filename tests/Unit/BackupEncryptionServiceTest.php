<?php

declare(strict_types=1);

use App\Services\BackupEncryptionService;

return [
    'backup encryption service round-trips plaintext payloads' => static function (): void {
        test_assert_true(class_exists(BackupEncryptionService::class), 'BackupEncryptionService class is missing.');

        $service = new BackupEncryptionService('test-encryption-key');

        if (!BackupEncryptionService::isSupported()) {
            test_assert_throws(
                static fn (): array => $service->encrypt('payload'),
                RuntimeException::class,
                'OpenSSL'
            );

            return;
        }

        $plaintext = json_encode(['name' => 'backup', 'time' => time()], JSON_THROW_ON_ERROR);
        $payload = $service->encrypt($plaintext);
        $decrypted = $service->decrypt($payload);

        test_assert_same($plaintext, $decrypted);
    },
    'backup encryption service rejects malformed payloads' => static function (): void {
        test_assert_true(class_exists(BackupEncryptionService::class), 'BackupEncryptionService class is missing.');

        $service = new BackupEncryptionService('test-encryption-key');

        if (!BackupEncryptionService::isSupported()) {
            test_assert_throws(
                static fn (): string => $service->decrypt(['iv' => 'not-base64']),
                RuntimeException::class,
                'OpenSSL'
            );

            return;
        }

        test_assert_throws(
            static fn (): string => $service->decrypt(['iv' => 'not-base64']),
            RuntimeException::class,
            'invalid'
        );
    },
];
