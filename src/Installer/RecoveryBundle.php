<?php
declare(strict_types=1);

namespace App\Installer;

use RuntimeException;

/** Offline upgrade material only. No service, database or restore commands run here. */
class RecoveryBundle
{
    public const FILES = ['database.sql', 'shared-state.tar', 'host-configuration.tar', 'installer-configuration.env', 'release.tar'];

    /** Stable CLI error classification; no PHP 8.3-only syntax in recovery. */
    public static function destinationSpaceErrorCode(): int { return 71; }

    /** @return array<string, mixed> */
    public function create(string $staging, string $destination, string $fromVersion, string $targetVersion): array
    {
        $this->version($fromVersion);
        $this->version($targetVersion);
        if ($fromVersion === $targetVersion) { throw new RuntimeException('Recovery source and target versions must differ.'); }
        $staging = $this->directory($staging);
        $this->privateDirectory($staging);
        $parent = $this->directory(dirname($destination));
        $name = basename($destination);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', $name)) { throw new RuntimeException('Use a new simple bundle directory name.'); }
        $destination = $parent . '/' . $name;
        if (file_exists($destination) || is_link($destination)) {
            throw new RuntimeException('Bundle destination must be a new private directory; existing material is never overwritten.');
        }
        $required = 1048576; // Space for the manifest and filesystem metadata.
        foreach (self::FILES as $file) {
            $size = $this->regular($staging . '/' . $file);
            if ($size > PHP_INT_MAX - $required) {
                throw new RuntimeException('Recovery bundle size cannot be represented.', self::destinationSpaceErrorCode());
            }
            $required += $size;
        }
        $available = $this->destinationFreeBytes($parent);
        if ($available === false || !is_finite($available) || $available < $required) {
            throw new RuntimeException('Recovery destination does not have enough verified free space.', self::destinationSpaceErrorCode());
        }
        if (!@mkdir($destination, 0700)) {
            throw new RuntimeException('Bundle destination must be a new private directory; existing material is never overwritten.');
        }
        // Incomplete directories are deliberately retained. Only a final complete
        // manifest makes a bundle verifiable. Nothing is automatically deleted.
        $files = [];
        foreach (self::FILES as $file) {
            $files[$file] = $this->copy($staging . '/' . $file, $destination . '/' . $file);
        }
        $manifest = ['schema_version' => 1, 'scope' => 'offline_upgrade_material',
            'from_version' => $fromVersion, 'target_version' => $targetVersion, 'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'restoration' => 'not_demonstrated', 'files' => $files];
        $bytes = json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        $pending = $destination . '/manifest.pending';
        $handle = @fopen($pending, 'x+b');
        if ($handle === false) { throw new RuntimeException('Cannot finalize recovery manifest. Retain the incomplete bundle for inspection.'); }
        try {
            $this->privateFile($pending);
            $this->write($handle, $bytes);
            if (!fflush($handle) || !$this->sync($handle)) {
                throw new RuntimeException('Cannot sync recovery manifest. Retain the incomplete bundle for inspection.');
            }
        } finally { fclose($handle); }
        if (!rename($pending, $destination . '/manifest.json')) {
            throw new RuntimeException('Cannot publish recovery manifest. Retain the incomplete bundle for inspection.');
        }
        // The manifest, artifact names, and bundle directory entry all have to
        // reach storage before releasing a digest to the operator.
        $this->syncDirectory($destination);
        $this->syncDirectory($parent);
        return $this->verify($destination, hash('sha256', $bytes), $fromVersion, $targetVersion);
    }

    /** Expected digest must come from the create result or a separately trusted record.
     * @return array<string, mixed>
     */
    public function verify(string $directory, string $expectedDigest, string $fromVersion, string $targetVersion): array
    {
        $this->version($fromVersion); $this->version($targetVersion);
        if (!preg_match('/^[a-f0-9]{64}$/D', $expectedDigest)) { throw new RuntimeException('A trusted manifest SHA256 is required.'); }
        $directory = $this->directory($directory);
        $this->privateDirectory($directory);
        $manifestPath = $directory . '/manifest.json';
        $this->regular($manifestPath);
        $stat = stat($manifestPath);
        if ($stat === false || $stat['size'] > 16384) { throw new RuntimeException('Recovery manifest is too large.'); }
        $bytes = file_get_contents($manifestPath);
        if ($bytes === false || !hash_equals($expectedDigest, hash('sha256', $bytes))) { throw new RuntimeException('Recovery manifest digest does not match the trusted record.'); }
        try { $manifest = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new RuntimeException('Recovery manifest is invalid.'); }
        if (!is_array($manifest) || ($manifest['schema_version'] ?? null) !== 1
            || ($manifest['scope'] ?? '') !== 'offline_upgrade_material'
            || ($manifest['restoration'] ?? '') !== 'not_demonstrated'
            || ($manifest['from_version'] ?? '') !== $fromVersion || ($manifest['target_version'] ?? '') !== $targetVersion
            || !is_array($manifest['files'] ?? null) || array_keys($manifest['files']) !== self::FILES) {
            throw new RuntimeException('Recovery manifest scope, versions or inventory do not match this operation.');
        }
        $entries = scandir($directory);
        if ($entries === false) { throw new RuntimeException('Cannot inspect recovery inventory.'); }
        $expected = array_merge(['.', '..', 'manifest.json'], self::FILES); sort($expected); sort($entries);
        if ($entries !== $expected) { throw new RuntimeException('Recovery bundle has missing or unexpected entries.'); }
        foreach (self::FILES as $file) {
            $record = $manifest['files'][$file];
            if (!is_array($record) || !is_int($record['size_bytes'] ?? null) || $record['size_bytes'] < 1
                || !is_string($record['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $record['sha256'])) {
                throw new RuntimeException('Recovery artifact metadata is invalid.');
            }
            $path = $directory . '/' . $file;
            $this->regular($path);
            $size = filesize($path); $digest = hash_file('sha256', $path);
            if ($size !== $record['size_bytes'] || !is_string($digest) || !hash_equals($record['sha256'], $digest)) {
                throw new RuntimeException('Recovery artifact integrity check failed.');
            }
        }
        // Only allowlisted metadata leaves this boundary, never artifact contents.
        return ['state' => 'integrity_verified', 'scope' => 'offline_upgrade_material',
            'from_version' => $fromVersion, 'target_version' => $targetVersion, 'manifest_sha256' => $expectedDigest,
            'artifact_count' => count(self::FILES), 'restoration' => 'not_demonstrated',
            'database_rollback' => 'not_demonstrated', 'code_rollback' => 'not_demonstrated', 'updates_enabled' => false];
    }

    private function version(string $value): void
    {
        if (!preg_match('/^[a-f0-9]{40}$/D', $value)) { throw new RuntimeException('Recovery versions must be immutable lowercase 40-character commits.'); }
    }

    private function directory(string $path): string
    {
        $real = realpath($path);
        if ($real === false || !is_dir($real) || is_link($path)
            || rtrim(str_replace('\\', '/', $path), '/') !== rtrim(str_replace('\\', '/', $real), '/')) {
            throw new RuntimeException('Recovery paths must be canonical existing directories.');
        }
        return rtrim(str_replace('\\', '/', $real), '/');
    }

    private function regular(string $path): int
    {
        clearstatcache(true, $path); $stat = @lstat($path);
        if ($stat === false || is_link($path) || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1 || $stat['size'] < 1) {
            throw new RuntimeException('Recovery artifacts must be nonempty regular files without links.');
        }
        if (PHP_OS_FAMILY !== 'Windows' && ($stat['mode'] & 0077) !== 0) {
            throw new RuntimeException('Recovery artifacts must not be accessible to group or other users.');
        }
        return $stat['size'];
    }

    protected function destinationFreeBytes(string $parent): float|false
    {
        try {
            return disk_free_space($parent);
        } catch (\Throwable) {
            return false;
        }
    }

    private function privateDirectory(string $path): void
    {
        if (PHP_OS_FAMILY !== 'Windows' && ((int) fileperms($path) & 0077) !== 0) {
            throw new RuntimeException('Recovery directories must be private to their owner.');
        }
    }

    private function privateFile(string $path): void
    {
        if (!chmod($path, 0600)) { throw new RuntimeException('Cannot protect recovery artifact permissions.'); }
    }

    /** @return array{sha256:string,size_bytes:int} */
    private function copy(string $source, string $destination): array
    {
        $this->regular($source);
        $sourceStat = lstat($source);
        $input = @fopen($source, 'rb');
        if ($input === false) { throw new RuntimeException('Cannot open staged recovery artifact.'); }
        $output = @fopen($destination, 'x+b');
        if ($output === false) { fclose($input); throw new RuntimeException('Cannot create private recovery artifact.'); }
        try {
            $this->privateFile($destination);
            if (!flock($input, LOCK_SH)) { throw new RuntimeException('Cannot lock staged recovery artifact.'); }
            $before = fstat($input); $context = hash_init('sha256'); $size = 0;
            if (!is_array($sourceStat) || !is_array($before) || $sourceStat['ino'] !== $before['ino'] || $sourceStat['dev'] !== $before['dev']
                || ($before['mode'] & 0170000) !== 0100000 || $before['nlink'] !== 1) {
                throw new RuntimeException('Staged recovery artifact identity changed.');
            }
            while (!feof($input)) {
                $chunk = fread($input, 1048576);
                if ($chunk === false || ($chunk === '' && !feof($input))) { throw new RuntimeException('Cannot read complete staged recovery artifact.'); }
                $this->write($output, $chunk); hash_update($context, $chunk); $size += strlen($chunk);
            }
            $after = fstat($input);
            if (!is_array($after) || $before['size'] !== $size || $before['size'] !== $after['size']
                || $before['mtime'] !== $after['mtime'] || $before['ctime'] !== $after['ctime'] || !fflush($output)) {
                throw new RuntimeException('Staged recovery artifact changed or copying failed.');
            }
            if (!$this->sync($output)) { throw new RuntimeException('Cannot sync recovery artifact.'); }
            return ['sha256' => hash_final($context), 'size_bytes' => $size];
        } finally { fclose($input); fclose($output); }
    }

    private function syncDirectory(string $path): void
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) { throw new RuntimeException('Cannot open recovery directory for sync.'); }
        try {
            if (!$this->sync($handle)) { throw new RuntimeException('Cannot sync recovery directory.'); }
        } finally { fclose($handle); }
    }

    /** @param resource $handle */
    protected function sync($handle): bool
    {
        return fsync($handle);
    }

    /** @param resource $handle */
    protected function write($handle, string $bytes): void
    {
        for ($offset = 0; $offset < strlen($bytes); $offset += $written) {
            $written = fwrite($handle, substr($bytes, $offset));
            if ($written === false || $written === 0) { throw new RuntimeException('Incomplete recovery artifact write.'); }
        }
    }
}
