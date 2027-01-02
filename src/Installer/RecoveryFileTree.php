<?php
declare(strict_types=1);

namespace App\Installer;

use RuntimeException;

/** Offline, quiesced file material only: never executes files or restores a database. */
class RecoveryFileTree
{
    private const METADATA_BYTES = 1048576;
    private const ENTRY_ALLOWANCE = 4096;

    /** Stable CLI classification distinct from a five-artifact bundle failure. */
    public static function destinationSpaceErrorCode(): int { return 72; }

    public function __construct(private readonly int $maxEntries = 10000, private readonly int $maxBytes = 536870912, private readonly int $maxDepth = 32)
    {
        if ($maxEntries < 1 || $maxEntries > 10000 || $maxBytes < 1 || $maxBytes > 536870912 || $maxDepth < 1 || $maxDepth > 32) {
            throw new RuntimeException('Invalid file recovery bounds.');
        }
    }

    /**
     * Check an already captured archive against a separately trusted receipt.
     * This uses the restore preflight without reserving any destination.
     * @psalm-api Invoked by the standalone installer recovery CLI.
     * @return array{status: string, manifest_sha256: string, entry_count: int, restoration: string, updates_enabled: false}
     */
    public function inspect(string $archiveDirectory, string $expectedManifestSha): array
    {
        $entries = $this->verify($this->directory($archiveDirectory), $expectedManifestSha);
        return [
            'status' => 'archive_integrity_verified',
            'manifest_sha256' => $expectedManifestSha,
            'entry_count' => count($entries),
            'restoration' => 'not_performed',
            'updates_enabled' => false,
        ];
    }

    /** Read one declared file from an offline fixture using the recovery path rules. */
    public function readDeclaredFile(string $root, string $relativePath, int $limit): ?string
    {
        if ($limit < 1 || $limit > $this->maxBytes) {
            throw new RuntimeException('Invalid declared file limit.');
        }
        $this->path($relativePath);
        if (is_link($root)) {
            throw new RuntimeException('Declared file roots must be local directories.');
        }
        $directory = $this->directory($root);
        $parts = explode('/', $relativePath);
        $name = array_pop($parts);
        foreach ($parts as $part) {
            $directory .= '/' . $part;
            if (is_link($directory)) {
                throw new RuntimeException('Declared file directories cannot be links.');
            }
            if (!file_exists($directory)) {
                return null;
            }
            $this->directory($directory);
        }
        $path = $directory . '/' . $name;
        if (is_link($path)) {
            throw new RuntimeException('Declared files cannot be links.');
        }
        if (!file_exists($path)) {
            return null;
        }
        $before = $this->regular($path);
        if ($before['size'] > $limit) {
            throw new RuntimeException('Declared file exceeds its size limit.');
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Cannot open declared file.');
        }
        try {
            $identity = array_flip(['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime']);
            $expected = array_intersect_key($before, $identity);
            $opened = fstat($handle);
            if ($opened === false || array_intersect_key($opened, $identity) !== $expected) {
                throw new RuntimeException('Declared file identity changed.');
            }
            $bytes = stream_get_contents($handle, $limit + 1);
            $after = fstat($handle);
            if ($bytes === false || strlen($bytes) !== $before['size'] || $after === false
                || array_intersect_key($after, $identity) !== $expected
                || array_intersect_key($this->regular($path), $identity) !== $expected) {
                throw new RuntimeException('Declared file changed during inspection.');
            }
            return $bytes;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array<string, mixed>
     * @psalm-api Operator entry point in the standalone recovery CLI.
     */
    public function capture(
        string $sourceDirectory,
        string $newPrivateArchiveDirectory,
        int $keepFreeBytes = 0,
        bool $planOnly = false,
    ): array {
        $source = $this->directory($sourceDirectory);
        $archive = $this->newPath($newPrivateArchiveDirectory);
        $this->separate($source, $archive);
        $entries = $this->scan($source);
        $manifestEntries = [];
        $files = [];
        foreach ($entries as $entry) {
            if ($entry['type'] === 'directory') {
                $manifestEntries[] = $entry;
                continue;
            }
            $blob = sprintf('%08d.bin', count($files));
            $files[$blob] = $entry;
            $manifestEntries[] = [
                'path' => $entry['path'],
                'type' => 'file',
                'blob' => $blob,
                'size_bytes' => $entry['size_bytes'],
                'sha256' => $entry['sha256'],
            ];
        }
        $bytes = json_encode(['schema_version'=>1, 'scope'=>'offline_file_tree', 'entries'=>$manifestEntries], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        if (strlen($bytes) > 16777216) { throw new RuntimeException('File recovery manifest is too large.'); }
        $plan = $this->destinationPlan($archive, $entries, strlen($bytes), $keepFreeBytes);
        if ($planOnly) {
            return $plan;
        }
        $this->requireSpace($plan);
        $this->createDirectory($archive);
        $this->createDirectory($archive . '/blobs');
        foreach ($files as $blob => $entry) {
            $this->copyFile($source . '/' . $entry['path'], $archive . '/blobs/' . $blob, $entry);
        }
        if ($entries !== $this->scan($source)) { throw new RuntimeException('Source tree changed during capture.'); }
        // Blob directory entries must be persistent before publishing the manifest.
        $this->syncDirectory($archive . '/blobs');
        $pending = $archive . '/manifest.pending';
        $handle = @fopen($pending, 'x+b');
        if ($handle === false) { throw new RuntimeException('Cannot finalize file recovery manifest.'); }
        try {
            $this->protectFile($pending);
            $this->write($handle, $bytes);
            if (!fflush($handle) || !$this->sync($handle)) { throw new RuntimeException('Cannot sync file recovery manifest.'); }
        } finally { fclose($handle); }
        if (!@rename($pending, $archive . '/manifest.json')) { throw new RuntimeException('Cannot publish file recovery manifest.'); }
        $this->syncDirectory($archive);
        $this->syncDirectory(dirname($archive));
        $digest = hash('sha256', $bytes);
        $this->verify($archive, $digest);
        return $this->report('captured_private_tree', $digest, count($entries));
    }

    /**
     * @return array<string, mixed>
     * @psalm-api Operator entry point in the standalone recovery CLI.
     */
    public function restore(
        string $archiveDirectory,
        string $expectedManifestSha,
        string $newPrivateDestination,
        int $keepFreeBytes = 0,
        bool $planOnly = false,
    ): array {
        $archive = $this->directory($archiveDirectory);
        $destination = $this->newPath($newPrivateDestination);
        $this->separate($archive, $destination);
        // All names, inventory and hashes are verified before destination creation.
        $entries = $this->verify($archive, $expectedManifestSha);
        $plan = $this->destinationPlan($destination, $entries, null, $keepFreeBytes);
        if ($planOnly) {
            return $plan;
        }
        $this->requireSpace($plan);
        $this->createDirectory($destination);
        $expected = [];
        foreach ($entries as $entry) {
            $relative = $entry['path'];
            if (!is_string($relative)) { throw new RuntimeException('Invalid restored entry path.'); }
            $path = $destination . '/' . $relative;
            if ($entry['type'] === 'directory') {
                $this->createDirectory($path);
                $expected[] = $entry;
            } else {
                $this->copyFile($archive . '/blobs/' . $entry['blob'], $path, $entry);
                $expected[] = ['path'=>$entry['path'], 'type'=>'file', 'size_bytes'=>$entry['size_bytes'], 'sha256'=>$entry['sha256']];
            }
        }
        if ($expected !== $this->scan($destination)) { throw new RuntimeException('Restored file inventory does not match.'); }
        foreach (array_reverse($expected) as $entry) {
            if ($entry['type'] === 'directory') {
                $this->syncDirectory($destination . '/' . $entry['path']);
            }
        }
        $this->syncDirectory($destination);
        $this->syncDirectory(dirname($destination));
        // No marker is inserted into customer content. Only this successful return
        // accepts the new destination; interrupted output is never adopted/reused.
        return $this->report('restored_private_tree', $expectedManifestSha, count($entries));
    }

    /**
     * The input inventory is already bounded. A restore creates each directory
     * again, while capture encodes the names in one manifest alongside flat blobs.
     * Neither phase makes a second copy of its own output.
     *
     * @param list<array<string, mixed>> $entries
     * @return array<string, int|string|bool>
     */
    private function destinationPlan(string $destination, array $entries, ?int $manifestBytes, int $keepFreeBytes): array
    {
        $fileBytes = 0;
        $files = 0;
        foreach ($entries as $entry) {
            if ($entry['type'] === 'file') {
                $fileBytes += (int) $entry['size_bytes'];
                ++$files;
            }
        }
        // Capture creates the root, blobs directory and manifest. The final rename reuses its inode.
        $newEntries = $manifestBytes === null ? 1 + count($entries) : 3 + $files;
        $allowance = self::METADATA_BYTES + self::ENTRY_ALLOWANCE * $newEntries;
        $estimate = $fileBytes + ($manifestBytes ?? 0) + $allowance;
        if ($keepFreeBytes < 0 || $keepFreeBytes > PHP_INT_MAX - $estimate) {
            throw new RuntimeException('Invalid recovery reserve.', self::destinationSpaceErrorCode());
        }
        $required = $estimate + $keepFreeBytes;
        $available = $this->destinationFreeBytes(dirname($destination));
        if ($available === false || !is_finite($available) || $available < 0 || $available >= PHP_INT_MAX) {
            throw new RuntimeException('Unknown recovery destination space.', self::destinationSpaceErrorCode());
        }
        $free = (int) $available;
        return [
            'status' => $free < $required ? 'insufficient_space' : 'byte_budget_met',
            'operation' => $manifestBytes === null ? 'restore-tree' : 'capture-tree',
            'file_bytes' => $fileBytes,
            'manifest_bytes' => $manifestBytes ?? 0,
            'new_entries' => $newEntries,
            'allowance_bytes' => $allowance,
            'keep_free_bytes' => $keepFreeBytes,
            'required_free_bytes' => $required,
            'available_bytes' => $free,
            'shortfall_bytes' => max(0, $required - $free),
            'updates_enabled' => false,
        ];
    }

    /** @param array<string, int|string|bool> $plan */
    private function requireSpace(array $plan): void
    {
        if ($plan['shortfall_bytes'] !== 0) {
            throw new RuntimeException('Insufficient recovery destination space.', self::destinationSpaceErrorCode());
        }
    }

    protected function destinationFreeBytes(string $parent): float|false
    {
        try {
            return disk_free_space($parent);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return list<array<string, mixed>> */
    private function verify(string $archive, string $digest): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $digest)) { throw new RuntimeException('A trusted manifest digest is required.'); }
        $this->privateMode($archive);
        $manifest = $archive . '/manifest.json'; $stat = $this->regular($manifest); $this->privateMode($manifest);
        if ($stat['size'] > 16777216) { throw new RuntimeException('File recovery manifest is too large.'); }
        $bytes = file_get_contents($manifest);
        if ($bytes === false || !hash_equals($digest, hash('sha256', $bytes))) { throw new RuntimeException('Manifest integrity check failed.'); }
        try { $decoded = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new RuntimeException('Invalid file recovery manifest.'); }
        if (!is_array($decoded) || array_keys($decoded) !== ['schema_version','scope','entries'] || $decoded['schema_version'] !== 1
            || $decoded['scope'] !== 'offline_file_tree' || !is_array($decoded['entries']) || !array_is_list($decoded['entries'])) {
            throw new RuntimeException('Invalid file recovery manifest schema.');
        }
        $entries = $decoded['entries'];
        $this->bounds(count($entries), 0);
        $this->inventory($archive, ['blobs','manifest.json']);
        $blobs = $this->directory($archive . '/blobs'); $this->privateMode($blobs);
        $seen = []; $directories = []; $previous = ''; $size = 0; $number = 0; $blobNames = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || !is_string($entry['path'] ?? null)) { throw new RuntimeException('Invalid recovery entry.'); }
            $path = $entry['path']; $this->path($path);
            $key = strtolower($path);
            if (isset($seen[$key]) || strcmp($path, $previous) <= 0) { throw new RuntimeException('Duplicate or unordered recovery path.'); }
            $seen[$key] = true; $previous = $path;
            $parent = dirname($path);
            if ($parent !== '.' && !isset($directories[$parent])) { throw new RuntimeException('Missing recovery parent directory.'); }
            if (($entry['type'] ?? '') === 'directory' && array_keys($entry) === ['path','type']) {
                $directories[$path] = true;
            } elseif (($entry['type'] ?? '') === 'file' && array_keys($entry) === ['path','type','blob','size_bytes','sha256']) {
                $blob = sprintf('%08d.bin', $number++);
                if ($entry['blob'] !== $blob || !is_int($entry['size_bytes']) || $entry['size_bytes'] < 0
                    || !is_string($entry['sha256']) || !preg_match('/^[a-f0-9]{64}$/D', $entry['sha256'])) {
                    throw new RuntimeException('Invalid recovery blob metadata.');
                }
                if ($entry['size_bytes'] > $this->maxBytes - $size) { throw new RuntimeException('File recovery inventory exceeds bounds.'); }
                $size += $entry['size_bytes']; $this->bounds(count($seen), $size);
                $file = $blobs . '/' . $blob; $fileStat = $this->regular($file); $this->privateMode($file);
                if ($fileStat['size'] !== $entry['size_bytes'] || !hash_equals($entry['sha256'], (string) hash_file('sha256', $file))) {
                    throw new RuntimeException('Recovery blob integrity check failed.');
                }
                $blobNames[] = $blob;
            } else { throw new RuntimeException('Invalid recovery entry type.'); }
            $this->bounds(count($seen), $size);
        }
        $this->inventory($blobs, $blobNames);
        return $entries;
    }

    /** @return list<array{path:string,type:'directory'}|array{path:string,type:'file',size_bytes:int,sha256:string}> */
    private function scan(string $root): array
    {
        $entries = []; $seen = []; $size = 0;
        $walk = function(string $relative) use (&$walk, &$entries, &$seen, &$size, $root): void {
            $iterator = new \FilesystemIterator($root . ($relative === '' ? '' : '/' . $relative), \FilesystemIterator::SKIP_DOTS);
            foreach ($iterator as $item) {
                if (!$item instanceof \SplFileInfo) { throw new RuntimeException('Unexpected recovery directory entry.'); }
                $name = $item->getFilename();
                $path = $relative === '' ? $name : $relative . '/' . $name; $this->path($path);
                if (isset($seen[strtolower($path)])) { throw new RuntimeException('Ambiguous recovery path.'); }
                $seen[strtolower($path)] = true;
                $full = $root . '/' . $path; clearstatcache(true, $full); $stat = lstat($full);
                if ($stat === false || is_link($full)) { throw new RuntimeException('Recovery source contains a link or unreadable entry.'); }
                if (($stat['mode'] & 0170000) === 0040000) {
                    $entries[] = ['path'=>$path, 'type'=>'directory'];
                    $this->bounds(count($seen), $size); $walk($path);
                } else {
                    $stat = $this->regular($full);
                    if (!is_int($stat['size']) || $stat['size'] < 0 || $stat['size'] > $this->maxBytes - $size) {
                        throw new RuntimeException('Invalid or excessive recovery file size.');
                    }
                    $size += $stat['size'];
                    $this->bounds(count($seen), $size);
                    $digest = hash_file('sha256', $full);
                    if (!is_string($digest)) { throw new RuntimeException('Cannot hash recovery source.'); }
                    $entries[] = ['path'=>$path, 'type'=>'file', 'size_bytes'=>$stat['size'], 'sha256'=>$digest];
                }
            }
        };
        $walk(''); usort($entries, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        return $entries;
    }

    private function path(string $path): void
    {
        $parts = explode('/', $path);
        if (strlen($path) > 1024 || count($parts) > $this->maxDepth) { throw new RuntimeException('Recovery path exceeds bounds.'); }
        foreach ($parts as $part) {
            if (!preg_match('/^[A-Za-z0-9_. -]{1,128}$/D', $part) || $part === '.' || $part === '..'
                || trim($part, " .") === '' || rtrim($part, " .") !== $part || $part[0] === ' '
                || preg_match('/^(CON|PRN|AUX|NUL|COM[0-9]|LPT[0-9])(?:\.|$)/iD', $part)) {
                throw new RuntimeException('Recovery requires unambiguous portable relative paths.');
            }
        }
    }

    private function directory(string $path): string
    {
        $real = realpath($path); $normal = str_replace('\\', '/', rtrim($path, '/\\'));
        if ($real === false || !is_dir($real) || is_link($path) || $normal !== str_replace('\\', '/', rtrim($real, '/\\'))) {
            throw new RuntimeException('Recovery roots must be canonical existing directories.');
        }
        return str_replace('\\', '/', rtrim($real, '/\\'));
    }

    private function newPath(string $path): string
    {
        $parent = $this->directory(dirname($path)); $name = basename($path); $this->path($name);
        if (str_contains($name, '/') || str_contains($name, '\\')) { throw new RuntimeException('Invalid new recovery directory.'); }
        $result = $parent . '/' . $name;
        if (file_exists($result) || is_link($result)) { throw new RuntimeException('Recovery destination already exists.'); }
        return $result;
    }

    private function separate(string $a, string $b): void
    {
        $a = strtolower($a); $b = strtolower($b);
        if ($a === $b || str_starts_with($a . '/', $b . '/') || str_starts_with($b . '/', $a . '/')) {
            throw new RuntimeException('Recovery roots must not overlap.');
        }
    }

    /** @return array<mixed> */
    private function regular(string $path): array
    {
        clearstatcache(true, $path); $stat = @lstat($path);
        if ($stat === false || is_link($path) || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1) {
            throw new RuntimeException('Recovery accepts only regular files without links.');
        }
        return $stat;
    }

    private function createDirectory(string $path): void
    {
        if (file_exists($path) || is_link($path) || !@mkdir($path, 0700)) { throw new RuntimeException('Cannot exclusively create recovery directory.'); }
        if (!chmod($path, 0700)) { throw new RuntimeException('Cannot protect recovery directory.'); }
    }
    private function protectFile(string $path): void { if (!chmod($path, 0600)) { throw new RuntimeException('Cannot protect recovery file.'); } }
    private function privateMode(string $path): void
    {
        if (PHP_OS_FAMILY !== 'Windows' && ((int) fileperms($path) & 0077) !== 0) { throw new RuntimeException('Recovery material must be owner-private.'); }
    }
    private function bounds(int $entries, int $bytes): void
    {
        if ($entries > $this->maxEntries || $bytes > $this->maxBytes) { throw new RuntimeException('File recovery inventory exceeds bounds.'); }
    }
    /** @param list<string> $expected */
    private function inventory(string $directory, array $expected): void
    {
        $actual = [];
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $item) {
            if (!$item instanceof \SplFileInfo) { throw new RuntimeException('Unexpected recovery inventory entry.'); }
            $actual[] = $item->getFilename();
            if (count($actual) > $this->maxEntries + 2) { throw new RuntimeException('Recovery inventory exceeds bounds.'); }
        }
        sort($actual); sort($expected);
        if ($actual !== $expected) { throw new RuntimeException('Unexpected recovery inventory.'); }
    }
    /** @param array<string, mixed> $entry */
    private function copyFile(string $source, string $destination, array $entry): void
    {
        $original = $this->regular($source); $input = @fopen($source, 'rb');
        if ($input === false) { throw new RuntimeException('Cannot open recovery input.'); }
        $output = @fopen($destination, 'x+b');
        if ($output === false) { fclose($input); throw new RuntimeException('Cannot exclusively create recovery output.'); }
        try {
            $this->protectFile($destination); $before = fstat($input);
            if (!is_array($before) || ($before['mode'] & 0170000) !== 0100000 || $before['nlink'] !== 1
                || $before['ino'] !== $original['ino'] || $before['dev'] !== $original['dev'] || !flock($input, LOCK_SH)) {
                throw new RuntimeException('Recovery input identity changed.');
            }
            $hash = hash_init('sha256'); $size = 0;
            while (!feof($input)) {
                $chunk = fread($input, 1048576);
                if ($chunk === false || ($chunk === '' && !feof($input))) { throw new RuntimeException('Incomplete recovery read.'); }
                $size += strlen($chunk); if ($size > $entry['size_bytes']) { throw new RuntimeException('Recovery input size changed.'); }
                $this->write($output, $chunk); hash_update($hash, $chunk);
            }
            $after = fstat($input); $current = $this->regular($source);
            if (!is_array($after) || $after['nlink'] !== 1 || $after['size'] !== $size || $size !== $entry['size_bytes'] || $before['mtime'] !== $after['mtime']
                || $before['ctime'] !== $after['ctime'] || $current['ino'] !== $before['ino'] || $current['dev'] !== $before['dev']
                || !hash_equals($entry['sha256'], hash_final($hash)) || !fflush($output)) { throw new RuntimeException('Recovery input changed or copying failed.'); }
            if (!$this->sync($output)) { throw new RuntimeException('Cannot sync recovery output.'); }
        } finally { fclose($input); fclose($output); }
    }

    private function syncDirectory(string $path): void
    {
        // Portable Windows rehearsal can sync files but PHP cannot open directories for fsync there.
        if (PHP_OS_FAMILY === 'Windows') { return; }
        $handle = @fopen($path, 'rb');
        if ($handle === false) { throw new RuntimeException('Cannot open recovery directory for sync.'); }
        try {
            if (!$this->sync($handle)) { throw new RuntimeException('Cannot sync recovery directory.'); }
        } finally { fclose($handle); }
    }

    /** @param resource $handle */
    protected function sync($handle): bool { return fsync($handle); }

    /** @param resource $handle */
    protected function write($handle, string $bytes): void
    {
        $offset = 0;
        while ($offset < strlen($bytes)) {
            $written = fwrite($handle, substr($bytes, $offset));
            if ($written === false || $written < 1) { throw new RuntimeException('Incomplete recovery write.'); }
            $offset += $written;
        }
    }
    /** @return array<string, mixed> */
    private function report(string $status, string $digest, int $count): array
    {
        return ['status'=>$status, 'manifest_sha256'=>$digest, 'entry_count'=>$count, 'restoration_scope'=>'files_only', 'updates_enabled'=>false];
    }
}
