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
    'backup encryption accepts only the exact versioned envelope before opening it' => static function (): void {
        if (!BackupEncryptionService::isSupported()) { return; }
        $service = new BackupEncryptionService('synthetic-envelope-key');
        $plaintext = 'disposable fixture bytes';
        $valid = $service->encrypt($plaintext);
        test_assert_same($plaintext, $service->decrypt($valid));
        foreach ([
            ['version' => '1'], ['version' => 2], ['algorithm' => 'other'],
            ['iv' => []], ['iv' => base64_encode(str_repeat('U', 8))],
            ['tag' => base64_encode(str_repeat('T', 12))],
            ['tag' => base64_encode(str_repeat('T', 17))],
            ['aad' => base64_encode('different-context')],
            ['ciphertext' => null], ['ciphertext' => " " . ($valid['ciphertext'] ?? '')],
            ['unexpected' => 'not in the saved format'],
        ] as $patch) {
            test_assert_throws(fn () => $service->decrypt(array_replace($valid, $patch)), RuntimeException::class, 'invalid');
        }
        $missing = $valid;
        unset($missing['tag']);
        test_assert_throws(fn () => $service->decrypt($missing), RuntimeException::class, 'invalid');
        $wrongKey = new BackupEncryptionService('different-synthetic-key');
        test_assert_throws(fn () => $wrongKey->decrypt($valid), RuntimeException::class, 'decrypt');
        test_assert_same('', $service->decrypt($service->encrypt('')));
    },
];
