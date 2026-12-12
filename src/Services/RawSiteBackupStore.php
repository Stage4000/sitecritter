<?php
declare(strict_types=1);

namespace App\Services;

use JsonException;
use RuntimeException;

/**
 * Private append-only store for a verified encrypted raw-site capture.
 * The protected worker, not this class, authorizes the current attempt and
 * atomically records the returned receipt in its independent ledger.
 *
 * @psalm-api Public entry point for the independently composed raw recovery worker.
 */
final class RawSiteBackupStore
{
    private const LIMIT = 29360128;
    private const RECEIPT_LIMIT = 2048;
    private const SCOPE = 'native-raw-site-backup-store-v1';
    private const FORMAT = 'native-raw-site-recovery-v1';
    private const PAYLOAD = 'sealed.json';
    private const PENDING = 'receipt.pending';
    private const RECEIPT = 'receipt.json';

    /**
     * The configured root must be dedicated to the worker, outside all
     * webroots, and already canonical and owned by the effective worker UID.
     */
    public function __construct(private readonly string $root)
    {
        if (!function_exists('posix_geteuid') || !function_exists('fsync')) {
            self::refuse();
        }
        $this->directory($root);
    }

    /**
     * @param array<mixed> $binding An independently authorized attempt
     * @return array{receipt_sha256:string,payload_sha256:string,size_bytes:int}
     */
    public function commit(array $binding, string $encrypted, string $trustedSha): array
    {
        $ids = self::binding($binding);
        $size = strlen($encrypted);
        if ($size < 1 || $size > self::LIMIT || !self::pin($trustedSha)
            || !hash_equals($trustedSha, hash('sha256', $encrypted))) {
            self::refuse();
        }
        self::encryptedShape($encrypted);
        $parent = $this->directory($this->root);
        $path = $this->path($ids);
        if (!@mkdir($path, 0700)) {
            throw new RuntimeException('Raw backup attempt is already reserved or cannot be reserved.');
        }
        // Keep any failed attempt private and reserved. Never replay or clean
        // it up automatically, even if only part of the payload was written.
        $directory = $this->directory($path);
        if ($directory[0] !== $parent[0]) { self::refuse(); }
        $this->syncDirectory($this->root, $parent);
        $this->writeExclusive($path . '/' . self::PAYLOAD, $encrypted);
        $this->verifyPayload($path . '/' . self::PAYLOAD, $size, $trustedSha, false);
        $this->syncDirectory($path, $directory);
        $receipt = self::encode([
            'version'=>1,'scope'=>self::SCOPE,'binding'=>$ids,
            'payload_sha256'=>$trustedSha,'size_bytes'=>$size,
        ]);
        $pending = $path.'/'.self::PENDING;
        $marker = $path.'/'.self::RECEIPT;
        $this->writeExclusive($pending, $receipt);
        // Same-device atomic publication that cannot replace another marker.
        if (!@link($pending, $marker) || !@unlink($pending)) { self::refuse(); }
        $this->syncDirectory($path, $directory);
        $this->syncDirectory($this->root, $parent);
        $saved = $this->savedReceipt($path, $ids, hash('sha256', $receipt));
        if ($saved['sha256'] !== $trustedSha || $saved['size'] !== $size) { self::refuse(); }
        return ['receipt_sha256'=>hash('sha256', $receipt),'payload_sha256'=>$trustedSha,'size_bytes'=>$size];
    }

    /**
     * Only trusted worker code may read ciphertext using a verified ledger
     * receipt. This does not decrypt or authorize a restore.
     *
     * @param array<mixed> $expected
     */
    public function read(array $expected, string $ledgerReceiptSha): string
    {
        $bytes = $this->readCommitted($expected, $ledgerReceiptSha, true)['bytes'];
        self::encryptedShape($bytes);
        return $bytes;
    }

    /**
     * Hash the exact stored ciphertext, but do not return, buffer or decrypt it.
     * Trusted callers must supply the independent ledger receipt digest.
     * @param array<mixed> $expected
     * @return array{receipt_sha256:string,payload_sha256:string,size_bytes:int}
     */
    public function verifyStored(array $expected, string $ledgerReceiptSha): array
    {
        $record = $this->readCommitted($expected, $ledgerReceiptSha, false);
        return ['receipt_sha256'=>$ledgerReceiptSha,'payload_sha256'=>$record['sha256'],'size_bytes'=>$record['size']];
    }

    /**
     * @param array<mixed> $expected
     * @return array{size:int,sha256:string,bytes:string}
     */
    private function readCommitted(array $expected, string $ledgerReceiptSha, bool $keepBytes): array
    {
        $ids = self::binding($expected);
        $parent = $this->directory($this->root);
        $path = $this->path($ids);
        $directory = $this->directory($path);
        if ($directory[0] !== $parent[0]) { self::refuse(); }
        $record = $this->savedReceipt($path, $ids, $ledgerReceiptSha);
        $bytes = $this->verifyPayload($path . '/' . self::PAYLOAD, $record['size'], $record['sha256'], $keepBytes);
        if ($this->savedReceipt($path, $ids, $ledgerReceiptSha) !== $record
            || $this->directory($path) !== $directory || $this->directory($this->root) !== $parent) {
            self::refuse();
        }
        return $record + ['bytes'=>$bytes];
    }

    /** @param array<string,int> $ids */
    private function path(array $ids): string
    {
        return $this->root . '/customer-' . $ids['customer_id'] . '-service-' . $ids['service_id']
            . '-job-' . $ids['job_id'] . '-attempt-' . $ids['attempt_id'];
    }

    /**
     * @param array<string,int> $ids
     * @return array{size:int,sha256:string}
     */
    private function savedReceipt(string $path, array $ids, string $trusted): array
    {
        if (!self::pin($trusted)) { self::refuse(); }
        $this->assertCommittedInventory($path);
        $handle = $this->openPrivate($path . '/' . self::RECEIPT, self::RECEIPT_LIMIT);
        try {
            $bytes = stream_get_contents($handle, self::RECEIPT_LIMIT + 1);
            if (!is_string($bytes) || !hash_equals($trusted, hash('sha256', $bytes))) { self::refuse(); }
        } finally {
            fclose($handle);
        }
        $receipt = self::decode($bytes);
        if (array_keys($receipt) !== ['version','scope','binding','payload_sha256','size_bytes']
            || $receipt['version'] !== 1 || $receipt['scope'] !== self::SCOPE
            || $receipt['binding'] !== $ids || !is_string($receipt['payload_sha256']) || !self::pin($receipt['payload_sha256'])
            || !is_int($receipt['size_bytes']) || $receipt['size_bytes'] < 1 || $receipt['size_bytes'] > self::LIMIT) {
            self::refuse();
        }
        return ['size'=>$receipt['size_bytes'],'sha256'=>$receipt['payload_sha256']];
    }

    private function assertCommittedInventory(string $path): void
    {
        $handle = @opendir($path);
        if ($handle === false) { self::refuse(); }
        try {
            $seen = [];
            while (($name = readdir($handle)) !== false) {
                if ($name === '.' || $name === '..') { continue; }
                if (!in_array($name, [self::RECEIPT,self::PAYLOAD], true) || isset($seen[$name])) { self::refuse(); }
                $seen[$name] = true;
            }
            if (count($seen) !== 2) { self::refuse(); }
        } finally {
            closedir($handle);
        }
    }

    private function verifyPayload(string $path, int $size, string $expected, bool $returnContents): string
    {
        $handle = $this->openPrivate($path, $size);
        try {
            $before = fstat($handle);
            if ($before === false) { self::refuse(); }
            $digest = hash_init('sha256');
            $seen = 0;
            $bytes = '';
            while (!feof($handle)) {
                $remaining = $size - $seen;
                if ($remaining < 0) { self::refuse(); }
                $part = fread($handle, min(65536, $remaining + 1));
                if (!is_string($part) || ($part === '' && !feof($handle))) { self::refuse(); }
                $seen += strlen($part);
                if ($seen > $size) { self::refuse(); }
                hash_update($digest, $part);
                if ($returnContents) { $bytes .= $part; }
            }
            if ($seen !== $size || !hash_equals($expected, hash_final($digest))) { self::refuse(); }
            clearstatcache(true, $path);
            $openAfter = fstat($handle);
            $pathAfter = @lstat($path);
            if ($openAfter === false || $pathAfter === false) { self::refuse(); }
            foreach (['dev','ino','mode','uid','nlink','size','mtime','ctime'] as $field) {
                if ($openAfter[$field] !== $before[$field] || $pathAfter[$field] !== $before[$field]) { self::refuse(); }
            }
            return $bytes;
        } finally {
            fclose($handle);
        }
    }

    /** @return resource */
    private function openPrivate(string $path, int $max)
    {
        clearstatcache(true, $path);
        $info = @lstat($path);
        if ($info === false || realpath($path) !== $path || ($info['mode'] & 0177777) !== 0100600
            || $info['uid'] !== posix_geteuid() || $info['nlink'] !== 1
            || $info['size'] < 1 || $info['size'] > $max) {
            self::refuse();
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) { self::refuse(); }
        $opened = fstat($handle);
        if ($opened === false || $opened['dev'] !== $info['dev'] || $opened['ino'] !== $info['ino']
            || $opened['uid'] !== $info['uid'] || $opened['mode'] !== $info['mode']
            || $opened['nlink'] !== 1 || $opened['size'] !== $info['size']) {
            fclose($handle);
            self::refuse();
        }
        return $handle;
    }

    private function writeExclusive(string $path, string $bytes): void
    {
        $handle = @fopen($path, 'x+b');
        if ($handle === false) { self::refuse(); }
        try {
            if (!@chmod($path, 0600)) { self::refuse(); }
            for ($offset = 0, $length = strlen($bytes); $offset < $length;) {
                $written = fwrite($handle, substr($bytes, $offset, 65536));
                if ($written === false || $written < 1) { self::refuse(); }
                $offset += $written;
            }
            if (!fflush($handle) || !fsync($handle)) { self::refuse(); }
        } finally {
            fclose($handle);
        }
    }

    /** @return array{int,int} */
    private function directory(string $path): array
    {
        clearstatcache(true, $path);
        $info = @lstat($path);
        if ($path === '' || $path === '/' || $info === false || realpath($path) !== $path
            || ($info['mode'] & 0177777) !== 0040700 || $info['uid'] !== posix_geteuid()) {
            self::refuse();
        }
        return [$info['dev'], $info['ino']];
    }

    /** @param array{int,int} $identity */
    private function syncDirectory(string $path, array $identity): void
    {
        if ($this->directory($path) !== $identity) { self::refuse(); }
        $handle = @fopen($path, 'rb');
        if ($handle === false) { self::refuse(); }
        try {
            $actual = fstat($handle);
            if ($actual === false || [$actual['dev'], $actual['ino']] !== $identity || !fsync($handle)
                || $this->directory($path) !== $identity) {
                self::refuse();
            }
        } finally {
            fclose($handle);
        }
    }

    private static function encryptedShape(string $bytes): void
    {
        $value = self::decode($bytes);
        if (array_keys($value) !== ['format','nonce','files','database'] || $value['format'] !== self::FORMAT
            || !is_string($value['nonce']) || preg_match('/\A[a-f0-9]{32}\z/D', $value['nonce']) !== 1) {
            self::refuse();
        }
        foreach (['files','database'] as $field) {
            $part = $value[$field];
            if (!is_array($part) || array_keys($part) !== ['version','algorithm','aad','iv','tag','ciphertext']
                || $part['version'] !== 1 || $part['algorithm'] !== 'aes-256-gcm'
                || $part['aad'] !== base64_encode('unified-hosting-backup')
                || !self::encodedLength($part['iv'], 12) || !self::encodedLength($part['tag'], 16)
                || !self::encodedCiphertext($part['ciphertext'])) {
                self::refuse();
            }
        }
        // The trusted caller verifies AEAD and scope; this check only protects
        // the store from accidentally writing a plaintext-shaped payload.
    }

    private static function encodedCiphertext(mixed $value): bool
    {
        if (!is_string($value) || $value === '' || strlen($value) % 4 !== 0) { return false; }
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';
        $body = rtrim($value, '=');
        $length = strlen($body);
        $padding = strlen($value) - $length;
        if ($length < 2 || $padding > 2 || strspn($body, $alphabet) !== $length) { return false; }
        $last = strpos($alphabet, $body[$length - 1]);
        if ($last === false) { return false; }
        return $padding === 0 || ($last & ($padding === 1 ? 3 : 15)) === 0;
    }

    private static function encodedLength(mixed $value, int $size): bool
    {
        $decoded = is_string($value) ? base64_decode($value, true) : false;
        return is_string($decoded) && strlen($decoded) === $size && base64_encode($decoded) === $value;
    }

    /**
     * @param array<mixed> $value
     * @return array{customer_id:int,service_id:int,job_id:int,attempt_id:int}
     */
    private static function binding(array $value): array
    {
        if (count($value) !== 4) { self::refuse(); }
        return ['customer_id'=>self::id($value['customer_id']??null),'service_id'=>self::id($value['service_id']??null),
            'job_id'=>self::id($value['job_id']??null),'attempt_id'=>self::id($value['attempt_id']??null)];
    }

    private static function id(mixed $value): int
    {
        if (!is_int($value) || $value < 1) { self::refuse(); }
        return $value;
    }

    private static function pin(string $digest): bool { return preg_match('/\A[a-f0-9]{64}\z/D', $digest) === 1; }

    /** @param array<mixed> $v */
    private static function encode(array $v): string
    {
        try { return json_encode($v, JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR); }
        catch (JsonException) { self::refuse(); }
    }

    /** @return array<mixed> */
    private static function decode(string $bytes): array
    {
        try { $value = json_decode($bytes, true, 12, JSON_THROW_ON_ERROR); }
        catch (JsonException) { self::refuse(); }
        if (!is_array($value)) { self::refuse(); }
        return $value;
    }

    private static function refuse(): never
    {
        throw new RuntimeException('Private raw backup storage could not be verified.');
    }
}
