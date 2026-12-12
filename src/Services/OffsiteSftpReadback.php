<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Operator read-back of one exact encrypted receipt. No file, DB, or remote write.
 * @psalm-api
 */
final class OffsiteSftpReadback
{
    /**
     * @param callable(string,callable(string):int):bool $fetch Verified SFTP GET transport.
     * @return 'verified'|'receipt_unavailable'|'receipt_changed'|'transfer_unverified'|'size_mismatch'|'checksum_mismatch'
     */
    public static function verify(PDO $pdo, int $service, int $backup, int $replication, string $root, callable $fetch): string
    {
        $receipt = OffsiteBackupCopyProof::savedReceipt($pdo, $service, $backup, $replication);
        if ($receipt === null) { return 'receipt_unavailable'; }
        $result = self::verifyReceipt($receipt, $root, $service, $fetch);
        if ($result !== 'verified') { return $result; }

        // Never hold a database lock during transport. A matching stream only
        // proves the original snapshot until its exact receipt is read again.
        // A status transition between eligible states is not byte identity drift.
        $current = OffsiteBackupCopyProof::savedReceipt($pdo, $service, $backup, $replication);
        return $current === $receipt ? 'verified' : 'receipt_changed';
    }

    /**
     * Verify the exact committed worker receipt, without relaxing the operator
     * query to expose in-progress jobs or holding any database locks.
     * @param array{name:string,destination:string,size:int,checksum:string} $receipt
     * @param callable(string,callable(string):int):bool $fetch
     * @return 'verified'|'receipt_unavailable'|'transfer_unverified'|'size_mismatch'|'checksum_mismatch'
     */
    public static function verifyReceipt(array $receipt, string $root, int $service, callable $fetch): string
    {
        if (!self::canVerifyReceipt($receipt, $root, $service)) { return 'receipt_unavailable'; }

        $size = $receipt['size'];
        $read = 0;
        $oversized = false;
        $hash = hash_init('sha256');
        $consume = static function (string $chunk) use ($hash, $size, &$read, &$oversized): int {
            $bytes = strlen($chunk);
            if ($oversized || $bytes > $size - $read) {
                $oversized = true;
                return 0;
            }
            hash_update($hash, $chunk);
            $read += $bytes;
            return $bytes;
        };

        try {
            $completed = $fetch($receipt['destination'], $consume);
        } catch (Throwable) {
            return $oversized ? 'size_mismatch' : 'transfer_unverified';
        }
        if ($oversized) { return 'size_mismatch'; }
        if (!$completed) { return 'transfer_unverified'; }
        if ($read !== $size) { return 'size_mismatch'; }
        return hash_equals($receipt['checksum'], hash_final($hash)) ? 'verified' : 'checksum_mismatch';
    }

    /** @param array{name:string,destination:string,size:int,checksum:string} $receipt */
    public static function canVerifyReceipt(array $receipt, string $root, int $service): bool
    {
        return $service > 0 && $receipt['size'] > 0 && $receipt['size'] <= 64 * 1024 * 1024
            && preg_match('/\\Abackup-[1-9][0-9]*-replication-[1-9][0-9]*\\.enc\\.json\\z/D', $receipt['name']) === 1
            && preg_match('/\\A[a-f0-9]{64}\\z/D', $receipt['checksum']) === 1
            && self::inConfiguredStorage($receipt['destination'], $root, $service, $receipt['name']);
    }

    private static function inConfiguredStorage(string $destination, string $root, int $service, string $name): bool
    {
        $root = '/' . trim(trim($root), '/');
        if (strlen($root) > 320 || preg_match('~\A(?:/[A-Za-z0-9._-]+)+\z~D', $root) !== 1) {
            return false;
        }
        foreach (explode('/', $root) as $part) {
            if ($part === '.' || $part === '..') { return false; }
        }

        return preg_match('~\A' . preg_quote($root . '/service-' . $service . '/', '~')
            . '([0-9]{4})/([0-9]{2})/([0-9]{2})/' . preg_quote($name, '~') . '\z~D', $destination, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /** @param array{host:string,port:int,user:string,password:string,known_hosts:string} $trust
     * @return callable(string,callable(string):int):bool
     */
    public static function transport(array $trust): callable
    {
        return static function (string $path, callable $consume) use ($trust): bool {
            if (!extension_loaded('curl') || !defined('CURLOPT_SSH_KNOWNHOSTS') || !defined('CURLPROTO_SFTP')) {
                throw new RuntimeException('Verified SFTP transport is unavailable.');
            }
            $runtime = curl_version();
            $backend = $runtime['libssh_version'] ?? null;
            if (!is_string($backend) || (!str_starts_with($backend, 'libssh/') && !str_starts_with($backend, 'libssh2/'))) {
                throw new RuntimeException('Verified SFTP requires a supported SSH backend.');
            }
            $curl = curl_init(sprintf('sftp://%s:%d%s', $trust['host'], $trust['port'], $path));
            if ($curl === false) { return false; }

            try {
                $options = [
                    CURLOPT_SSH_KNOWNHOSTS => $trust['known_hosts'],
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_FRESH_CONNECT => true,
                    CURLOPT_PROXY => '',
                    CURLOPT_RETURNTRANSFER => false,
                    CURLOPT_UPLOAD => false,
                    CURLOPT_USERNAME => $trust['user'],
                    CURLOPT_PASSWORD => $trust['password'],
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_TIMEOUT => 45,
                    CURLOPT_WRITEFUNCTION => static fn (\CurlHandle $handle, string $bytes): int => $consume($bytes),
                ];
                if (defined('CURLOPT_PROTOCOLS_STR')) {
                    $options[constant('CURLOPT_PROTOCOLS_STR')] = 'sftp';
                } else {
                    $options[CURLOPT_PROTOCOLS] = CURLPROTO_SFTP;
                }
                return curl_setopt_array($curl, $options) && curl_exec($curl) === true;
            } finally {
                unset($curl);
            }
        };
    }
}
