<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Private durable local SOA reservation. Caller holds the publication lock. */
final class BindZoneSerialLedger
{
    public static function reserve(string $zoneFile): int
    {
        $ledger = $zoneFile . '.serial-attempt';
        $oldZone = self::readPrefix($zoneFile);
        $previous = self::readPrefix($ledger);
        $diskSerial = null;
        $attempted = null;
        if ($oldZone !== null) {
            if (preg_match('/\A\$TTL [0-9]+\n@ IN SOA \S+ \S+ \(\n +([0-9]{1,12}) ; serial\n/D', $oldZone, $matches) !== 1) {
                throw new RuntimeException('The installed managed DNS SOA requires review before replacement.');
            }
            $diskSerial = (int) $matches[1];
        }
        if ($previous !== null) {
            if (preg_match('/\A([0-9]{1,10})\n\z/D', $previous, $matches) !== 1) {
                throw new RuntimeException('The previous managed DNS SOA reservation requires review.');
            }
            $attempted = (int) $matches[1];
        }
        $serial = BindSerialSequence::next($diskSerial, $attempted, time());
        self::save($ledger, $serial);
        return $serial;
    }

    private static function readPrefix(string $path): ?string
    {
        clearstatcache(true, $path);
        $entry = @lstat($path);
        if ($entry === false) {
            return null;
        }
        if (($entry['mode'] & 0170000) !== 0100000 || $entry['nlink'] !== 1) {
            throw new RuntimeException('A managed DNS SOA source is not a trusted local file.');
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('The managed DNS SOA evidence could not be read.');
        }
        try {
            $opened = fstat($handle);
            if ($opened === false || $opened['dev'] !== $entry['dev'] || $opened['ino'] !== $entry['ino']) {
                throw new RuntimeException('The managed DNS SOA evidence changed while opening.');
            }
            $bytes = fread($handle, 1024);
            if ($bytes === false) {
                throw new RuntimeException('The managed DNS SOA evidence could not be read.');
            }
            return $bytes;
        } finally {
            fclose($handle);
        }
    }

    private static function save(string $ledger, int $serial): void
    {
        $directory = dirname($ledger);
        $stage = @tempnam($directory, '.soa-');
        if ($stage === false || dirname($stage) !== $directory) {
            if ($stage !== false) {
                @unlink($stage);
            }
            throw new RuntimeException('The managed DNS SOA reservation could not be staged.');
        }
        try {
            $handle = @fopen($stage, 'r+b');
            if ($handle === false) {
                throw new RuntimeException('The managed DNS SOA reservation could not be opened.');
            }
            try {
                $bytes = $serial . "\n";
                if (!@chmod($stage, 0600) || fwrite($handle, $bytes) !== strlen($bytes)
                    || !fflush($handle) || !@fsync($handle)) {
                    throw new RuntimeException('The managed DNS SOA reservation could not be synchronized.');
                }
            } finally {
                fclose($handle);
            }
            if (!@rename($stage, $ledger)) {
                throw new RuntimeException('The managed DNS SOA reservation could not be activated.');
            }
            $dir = @fopen($directory, 'rb');
            if ($dir === false) {
                throw new RuntimeException('The managed DNS SOA reservation directory could not be opened.');
            }
            try {
                if (!@fsync($dir)) {
                    throw new RuntimeException('The managed DNS SOA reservation directory could not be synchronized.');
                }
            } finally {
                fclose($dir);
            }
        } finally {
            if (is_file($stage)) {
                @unlink($stage);
            }
        }
    }
}
