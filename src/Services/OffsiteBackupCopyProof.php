<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;

/** Verify detached ciphertext locally; no decrypt, provider, retry or write path.
 * @psalm-api Used by the private operator CLI.
 */
final class OffsiteBackupCopyProof
{
    private const MAX_BYTES = 64 * 1024 * 1024;

    /** @return 'verified'|'receipt_unavailable'|'receipt_changed'|'missing_local_copy'|'unreadable_copy'|'size_mismatch'|'checksum_mismatch' */
    public static function inspect(PDO $pdo, int $service, int $backup, int $replication, string $staging): string
    {
        if ($service < 1 || $backup < 1 || $replication < 1 || !str_starts_with($staging, '/') || str_contains($staging, "\0")) {
            throw new DomainException('Supply exact positive receipt identifiers and a dedicated absolute staging directory.');
        }
        $root = realpath($staging);
        if ($root === false || $root === '/' || !is_dir($root)) {
            throw new DomainException('The dedicated staging directory is unavailable.');
        }

        // An ambient transaction can pin a stale database snapshot across
        // both reads. The operator proof requires two fresh observations.
        if ($pdo->inTransaction()) { return 'receipt_unavailable'; }
        $receipt = self::savedReceipt($pdo, $service, $backup, $replication);
        if ($receipt === null) { return 'receipt_unavailable'; }
        ['name'=>$name, 'size'=>$size, 'checksum'=>$checksum] = $receipt;

        // The database destination is evidence only, never used as an I/O path.
        $file = $root . '/' . $name;
        clearstatcache(true, $file);
        $entry = @lstat($file);
        if ($entry === false) {
            return 'missing_local_copy';
        }
        if (($entry['mode'] & 0170000) !== 0100000) {
            return 'unreadable_copy';
        }
        $copy = @fopen($file, 'rb');
        if ($copy === false) {
            return 'unreadable_copy';
        }
        try {
            $opened = fstat($copy);
            if ($opened === false || ($opened['mode'] & 0170000) !== 0100000
                || $opened['ino'] !== $entry['ino'] || $opened['dev'] !== $entry['dev']) {
                return 'unreadable_copy';
            }
            if ($opened['size'] !== $size) {
                return 'size_mismatch';
            }
            $hash = hash_init('sha256');
            // Read at most one byte beyond the expected size. A file that grows
            // during verification must not cause an unbounded read.
            $read = hash_update_stream($hash, $copy, $size + 1);
            if (!self::isCurrentCopy($copy, $file, $opened)) {
                return 'unreadable_copy';
            }
            if ($read !== $size || !feof($copy)) {
                return 'size_mismatch';
            }
            if (!hash_equals($checksum, hash_final($hash))) {
                return 'checksum_mismatch';
            }
            // Refresh the receipt while this handle is still open. A copy
            // replaced during the database read is not the copy we checked.
            if (self::savedReceipt($pdo, $service, $backup, $replication) !== $receipt) {
                return 'receipt_changed';
            }
            return self::isCurrentCopy($copy, $file, $opened) ? 'verified' : 'unreadable_copy';
        } finally {
            fclose($copy);
        }
    }

    /**
     * @param resource $copy
     * @param array<int|string,int> $opened
     */
    private static function isCurrentCopy($copy, string $file, array $opened): bool
    {
        $current = fstat($copy);
        clearstatcache(true, $file);
        $named = @lstat($file);
        if ($current === false || $named === false) {
            return false;
        }
        foreach (['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'] as $field) {
            if ($current[$field] !== $opened[$field] || $named[$field] !== $current[$field]) {
                return false;
            }
        }
        return true;
    }

    /**
     * The exact saved identity of encrypted bytes; never proves storage or recovery by itself.
     * @return array{name:string,destination:string,size:int,checksum:string}|null
     */
    public static function savedReceipt(PDO $pdo, int $service, int $backup, int $replication): ?array
    {
        if ($service < 1 || $backup < 1 || $replication < 1) { return null; }
        $query = $pdo->prepare("SELECT r.destination_path, r.size_bytes, r.checksum_sha256
            FROM backup_offsite_replications r
            INNER JOIN backups b ON b.id = r.backup_id AND b.service_id = r.service_id
            WHERE r.id = :replication AND r.service_id = :service AND r.backup_id = :backup
              AND r.provider = 'sftp' AND r.encrypted = 1 AND r.status IN ('completed', 'needs_review')");
        $query->bindValue('replication', $replication, PDO::PARAM_INT);
        $query->bindValue('service', $service, PDO::PARAM_INT);
        $query->bindValue('backup', $backup, PDO::PARAM_INT);
        $query->execute();
        /** @var array{destination_path:?string,size_bytes:int|string|null,checksum_sha256:?string}|false $record */
        $record = $query->fetch(PDO::FETCH_ASSOC);
        $name = 'backup-' . $backup . '-replication-' . $replication . '.enc.json';
        $destination = is_array($record) ? $record['destination_path'] : null;
        $size = is_array($record) ? filter_var($record['size_bytes'], FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1, 'max_range'=>self::MAX_BYTES]]) : false;
        $checksum = is_array($record) ? $record['checksum_sha256'] : null;
        if (!is_string($destination) || !str_starts_with($destination, '/') || $size === false
            || !is_string($checksum) || preg_match('/\A[a-f0-9]{64}\z/D', $checksum) !== 1
            || preg_match('~/service-' . $service
                . '/([0-9]{4})/([0-9]{2})/([0-9]{2})/' . preg_quote($name, '~') . '\z~D', $destination, $date) !== 1
            || !checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            return null;
        }

        return ['name'=>$name, 'destination'=>$destination, 'size'=>$size, 'checksum'=>$checksum];
    }

}
