<?php
declare(strict_types=1);

namespace App\Services;

use JsonException;
use RuntimeException;

/**
 * Authenticated private envelope for two already authorized native captures.
 * Not a worker, key reader, repository, public download or restore effect.
 *
 * @psalm-api Public entry point for the independently composed raw recovery worker.
 */
final class RawSiteBackupEnvelope
{
    private const FORMAT = 'native-raw-site-recovery-v1';
    private const FILE_LIMIT = 12582912;
    private const SQL_LIMIT = 8388608;
    private const ENVELOPE_LIMIT = 29360128;
    private readonly BackupEncryptionService $crypto;

    /** The owning worker supplies an independently provisioned 32-byte key. */
    public function __construct(string $dedicatedKey)
    {
        if (strlen($dedicatedKey) !== 32 || $dedicatedKey === str_repeat("\0", 32)) {
            throw new RuntimeException('A dedicated raw recovery key is required.');
        }
        $this->crypto = new BackupEncryptionService(hash_hmac('sha256', self::FORMAT, $dedicatedKey));
    }

    /**
     * @param array<mixed> $binding Independently authorized customer/service and current job/attempt
     * @param array<mixed> $databaseReceipt Trusted native capture result for the same source
     * @return array{bytes:string,sha256:string}
     */
    public function seal(array $binding, string $files, string $fileSha, string $database, array $databaseReceipt): array
    {
        $ids = self::binding($binding);
        self::fileReceipt($ids, $files, $fileSha);
        self::databaseReceipt($ids, $database, $databaseReceipt);
        $nonce = bin2hex(random_bytes(16));
        $whole = self::encode([
            'format' => self::FORMAT,
            'nonce' => $nonce,
            'files' => $this->part('files', $ids, $nonce, ['sha256'=>$fileSha], $files),
            'database' => $this->part('database', $ids, $nonce, $databaseReceipt, $database),
        ]);
        if (strlen($whole) > self::ENVELOPE_LIMIT) { self::refuse(); }
        return ['bytes'=>$whole,'sha256'=>hash('sha256', $whole)];
    }

    /**
     * @param array<mixed> $expected Trusted binding, not read from the encrypted object
     * @return array{files:string,database:string,database_receipt:array<mixed>}
     */
    public function inspect(array $expected, string $envelope, string $trustedSha): array
    {
        $ids = self::binding($expected);
        if (strlen($envelope) > self::ENVELOPE_LIMIT || !self::pin($trustedSha)
            || !hash_equals($trustedSha, hash('sha256', $envelope))) {
            self::refuse();
        }
        $saved = self::decode($envelope);
        if (!self::keys($saved, ['format','nonce','files','database']) || $saved['format'] !== self::FORMAT
            || !is_string($saved['nonce']) || preg_match('/\A[0-9a-f]{32}\z/D', $saved['nonce']) !== 1
            || !is_array($saved['files']) || !is_array($saved['database'])) {
            self::refuse();
        }
        $nonce = $saved['nonce'];
        [$files, $fileReceipt] = $this->readPart('files', $ids, $nonce, $saved['files'], self::FILE_LIMIT);
        [$db, $dbReceipt] = $this->readPart('database', $ids, $nonce, $saved['database'], self::SQL_LIMIT);
        if (!self::keys($fileReceipt, ['sha256']) || !is_string($fileReceipt['sha256'])) { self::refuse(); }
        self::fileReceipt($ids, $files, $fileReceipt['sha256']);
        self::databaseReceipt($ids, $db, $dbReceipt);
        return ['files'=>$files,'database'=>$db,'database_receipt'=>$dbReceipt];
    }

    /**
     * @param array<string,int> $ids
     * @param array<mixed> $receipt
     * @return array<string,int|string>
     */
    private function part(string $kind, array $ids, string $nonce, array $receipt, string $body): array
    {
        return $this->crypto->encrypt(self::encode([
            'format'=>self::FORMAT,'kind'=>$kind,'nonce'=>$nonce,'binding'=>$ids,'receipt'=>$receipt,
        ]) . "\n" . $body);
    }

    /**
     * @param array<string,int> $ids
     * @param array<array-key,mixed> $encrypted
     * @return array{string,array<mixed>}
     */
    private function readPart(string $kind, array $ids, string $nonce, array $encrypted, int $limit): array
    {
        foreach (array_keys($encrypted) as $key) { if (!is_string($key)) { self::refuse(); } }
        try {
            /** @var array<string,mixed> $encrypted */
            $plain = $this->crypto->decrypt($encrypted);
        } catch (RuntimeException) {
            self::refuse();
        }
        $newline = strpos($plain, "\n");
        if ($newline === false || $newline > 2048 || strlen($plain) - $newline - 1 > $limit) { self::refuse(); }
        $header = self::decode(substr($plain, 0, $newline));
        if (!self::keys($header, ['format','kind','nonce','binding','receipt']) || $header['format'] !== self::FORMAT
            || $header['kind'] !== $kind || $header['nonce'] !== $nonce || !is_array($header['binding'])
            || self::binding($header['binding']) !== $ids || !is_array($header['receipt'])) {
            self::refuse();
        }
        return [substr($plain, $newline + 1), $header['receipt']];
    }

    /**
     * @param array<mixed> $binding
     * @return array{customer_id:int,service_id:int,job_id:int,attempt_id:int}
     */
    private static function binding(array $binding): array
    {
        $fields = ['customer_id','service_id','job_id','attempt_id'];
        if (!self::keys($binding, $fields)) { self::refuse(); }
        $customer = self::id($binding['customer_id'] ?? null);
        $service = self::id($binding['service_id'] ?? null);
        $job = self::id($binding['job_id'] ?? null);
        $attempt = self::id($binding['attempt_id'] ?? null);
        return ['customer_id'=>$customer,'service_id'=>$service,'job_id'=>$job,'attempt_id'=>$attempt];
    }

    private static function id(mixed $value): int
    {
        if (!is_int($value) || $value < 1) { self::refuse(); }
        return $value;
    }

    /** @param array{customer_id:int,service_id:int,job_id:int,attempt_id:int} $ids */
    private static function fileReceipt(array $ids, string $bytes, string $sha): void
    {
        if (strlen($bytes) > self::FILE_LIMIT || !self::pin($sha) || !hash_equals($sha, hash('sha256', $bytes))) {
            self::refuse();
        }
        $file = self::decode($bytes);
        if (!self::keys($file, ['version','scope','service_id','customer_id','entries'])
            || $file['version'] !== 1 || $file['scope'] !== 'raw_site_public_files_only'
            || $file['service_id'] !== $ids['service_id'] || $file['customer_id'] !== $ids['customer_id']
            || !is_array($file['entries']) || !array_is_list($file['entries']) || count($file['entries']) > 1024) {
            self::refuse();
        }
        // This stage checks the verified capture's binding and hash, not a
        // second parser or authorize/apply routine for raw file entries.
    }

    /**
     * @param array{customer_id:int,service_id:int,job_id:int,attempt_id:int} $ids
     * @param array<mixed> $metadata
     */
    private static function databaseReceipt(array $ids, string $bytes, array $metadata): void
    {
        if (!self::keys($metadata, ['scope','service_id','customer_id','tables','bytes','sha256'])
            || $metadata['scope'] !== 'raw_site_mariadb_base_tables' || $metadata['service_id'] !== $ids['service_id']
            || $metadata['customer_id'] !== $ids['customer_id'] || !is_int($metadata['tables'])
            || $metadata['tables'] < 1 || $metadata['tables'] > 128 || strlen($bytes) < 1 || strlen($bytes) > self::SQL_LIMIT
            || $metadata['bytes'] !== strlen($bytes) || !is_string($metadata['sha256']) || !self::pin($metadata['sha256'])
            || !hash_equals($metadata['sha256'], hash('sha256', $bytes))) {
            self::refuse();
        }
    }

    /**
     * @param array<mixed> $values
     * @param list<string> $expected
     */
    private static function keys(array $values, array $expected): bool
    {
        $keys = array_keys($values);
        sort($keys, SORT_STRING);
        sort($expected, SORT_STRING);
        return $keys === $expected;
    }

    private static function pin(string $value): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/D', $value) === 1;
    }

    /** @return array<mixed> */
    private static function decode(string $json): array
    {
        try {
            $result = json_decode($json, true, 12, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            self::refuse();
        }
        if (!is_array($result)) { self::refuse(); }
        return $result;
    }

    /** @param array<mixed> $data */
    private static function encode(array $data): string
    {
        try {
            return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            self::refuse();
        }
    }

    private static function refuse(): never
    {
        throw new RuntimeException('Raw backup evidence is invalid or does not match this attempt.');
    }
}
