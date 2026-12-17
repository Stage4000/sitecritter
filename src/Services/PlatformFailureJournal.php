<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use PDOException;
use Throwable;

/**
 * Best-effort capture of uncaught platform requests, never raw exception logging.
 * The operator must pre-create a local private directory and file.
 */
final class PlatformFailureJournal
{
    public const CATEGORIES = ['application', 'database', 'type'];
    private const JOURNAL_BYTES = 65536;
    private const REGULAR_FILE = 0100000;

    private readonly string $root;

    public function __construct(mixed $root)
    {
        $this->root = is_string($root) ? $root : '';
    }

    public function record(Throwable $failure): ?string
    {
        $handle = null;
        try {
            $directory = $this->privateDirectory();
            if ($directory === null) {
                return null;
            }
            $file = $directory . '/requests.jsonl';
            clearstatcache(true, $file);
            $before = @lstat($file);
            if ($before === false || ($before['mode'] & 0170000) !== self::REGULAR_FILE
                || ($before['mode'] & 0077) !== 0 || $before['nlink'] !== 1) {
                return null;
            }
            // r+b cannot create a file, and the handle is verified before use.
            $handle = @fopen($file, 'r+b');
            if ($handle === false || !@flock($handle, LOCK_EX | LOCK_NB)) {
                return null;
            }
            $open = @fstat($handle);
            if ($open === false || ($open['mode'] & 0170000) !== self::REGULAR_FILE
                || ($open['mode'] & 0077) !== 0 || $open['nlink'] !== 1
                || $open['dev'] !== $before['dev'] || $open['ino'] !== $before['ino']) {
                return null;
            }
            $ref = bin2hex(random_bytes(12));
            $category = match (true) {
                $failure instanceof PDOException => 'database',
                $failure instanceof \TypeError => 'type',
                default => 'application',
            };
            $line = self::line($ref, gmdate('Y-m-d\TH:i:s\Z'), $category);
            $size = $open['size'];
            if ($size < 0 || $size > self::JOURNAL_BYTES - strlen($line)) {
                return null;
            }
            // Do not append to a record interrupted before its line terminator.
            if ($size > 0 && (@fseek($handle, $size - 1) !== 0 || @fread($handle, 1) !== "\n")) {
                return null;
            }
            if (@fseek($handle, $size) !== 0) {
                return null;
            }
            if (@fwrite($handle, $line) !== strlen($line) || !@fflush($handle)) {
                @ftruncate($handle, $size);
                return null;
            }
            // A deliberate rotation may replace the named journal without waiting
            // for this descriptor. Do not advertise a reference to the retired file.
            return $this->currentJournal($handle, $directory, $open, $size + strlen($line)) ? $ref : null;
        } catch (Throwable) {
            return null;
        } finally {
            if (is_resource($handle)) {
                @fclose($handle);
            }
        }
    }

    /** @param 'application'|'database'|'type' $category */
    private static function line(string $reference, string $time, string $category): string
    {
        return json_encode([
            'version' => 1,
            'reference' => $reference,
            'time' => $time,
            'source' => 'platform_request',
            'category' => $category,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * @return array{status:'found'|'missing'|'unavailable'|'invalid',record:array{reference:string,time:string,category:'application'|'database'|'type'}|null}
     */
    public function lookup(string $reference): array
    {
        if (preg_match('/\A[a-f0-9]{24}\z/D', $reference) !== 1) {
            return ['status' => 'invalid', 'record' => null];
        }
        $snapshot = $this->readSnapshot();
        if ($snapshot === null) {
            return ['status' => 'unavailable', 'record' => null];
        }
        $record = $snapshot['records'][$reference] ?? null;
        return ['status' => $record === null ? 'missing' : 'found', 'record' => $record];
    }

    /**
     * Browse only the fixed, redacted fields in the current private journal.
     * File order is used because a bad server clock must not reorder a saved event.
     *
     * @return array{status:'available'|'unavailable'|'invalid'|'stale',records:list<array{reference:string,time:string,category:'application'|'database'|'type'}>,nextBefore:?string}
     */
    public function page(?string $before = null, ?string $category = null, ?string $day = null, ?int $now = null): array
    {
        $empty = ['records' => [], 'nextBefore' => null];
        $asOf = $now ?? time();
        if (($before !== null && preg_match('/\A[a-f0-9]{24}\z/D', $before) !== 1)
            || ($category !== null && !in_array($category, self::CATEGORIES, true))
            || ($day !== null && !self::isSavedUtcDay($day, $asOf))) {
            return ['status' => 'invalid'] + $empty;
        }
        $snapshot = $this->readSnapshot();
        if ($snapshot === null) {
            return ['status' => 'unavailable'] + $empty;
        }
        $records = array_reverse(array_values($snapshot['records']));
        if ($category !== null) {
            $records = array_values(array_filter($records, static fn (array $record): bool => $record['category'] === $category));
        }
        if ($day !== null) {
            $windowEnd = gmdate('Y-m-d\TH:i:s\Z', $asOf);
            // Match the daily counts: saved future times never count as an event on that day.
            $records = array_values(array_filter($records, static fn (array $record): bool =>
                str_starts_with($record['time'], $day . 'T') && strcmp($record['time'], $windowEnd) <= 0));
        }
        $start = 0;
        if ($before !== null) {
            $found = false;
            foreach ($records as $index => $record) {
                if ($record['reference'] === $before) {
                    $start = $index + 1;
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return ['status' => 'stale'] + $empty;
            }
        }
        $page = array_slice($records, $start, 25);
        $more = $start + count($page) < count($records);
        $nextBefore = null;
        if ($more) {
            foreach ($page as $record) {
                $nextBefore = $record['reference'];
            }
        }
        return ['status' => 'available', 'records' => $page,
            'nextBefore' => $nextBefore];
    }

    public static function isSavedUtcDay(string $day, ?int $now = null): bool
    {
        return preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/D', $day) === 1
            && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4))
            && strcmp($day, gmdate('Y-m-d', $now ?? time())) <= 0;
    }

    /**
     * @return array{status:'available'|'unavailable',counts:array{application:int,database:int,type:int},recentCounts:array{application:int,database:int,type:int},dailyCounts:list<array{date:string,application:int,database:int,type:int}>,latest:?string,nearCapacity:bool,capacityState:'unknown'|'room'|'near'|'limited'|'full',futureCount:int}
     */
    public function summary(?int $now = null): array
    {
        $snapshot = $this->readSnapshot();
        $counts = ['application' => 0, 'database' => 0, 'type' => 0];
        $recentCounts = $counts;
        $latest = null;
        $futureCount = 0;
        if ($snapshot === null) {
            return ['status' => 'unavailable', 'counts' => $counts, 'recentCounts' => $recentCounts, 'dailyCounts'=>[], 'latest' => null, 'nearCapacity' => false, 'capacityState' => 'unknown', 'futureCount' => 0];
        }
        $asOf = $now ?? time();
        // The parser has already verified canonical UTC timestamps, so their
        // lexical order is chronological. Keep future timestamps out of the window.
        $windowStart = gmdate('Y-m-d\TH:i:s\Z', $asOf - 86400);
        $windowEnd = gmdate('Y-m-d\TH:i:s\Z', $asOf);
        $daily = [];
        if ($snapshot['records'] !== []) {
            for ($offset = 0; $offset < 7; ++$offset) {
                $date = gmdate('Y-m-d', $asOf - $offset * 86400);
                $daily[$date] = ['date'=>$date,'application'=>0,'database'=>0,'type'=>0];
            }
        }
        foreach ($snapshot['records'] as $record) {
            ++$counts[$record['category']];
            if (strcmp($record['time'], $windowEnd) > 0) {
                ++$futureCount;
                continue;
            }
            $utcDate = substr($record['time'], 0, 10);
            if (isset($daily[$utcDate])) {
                ++$daily[$utcDate][$record['category']];
            }
            if (strcmp($record['time'], $windowStart) >= 0) {
                ++$recentCounts[$record['category']];
            }
            if ($latest === null || strcmp($record['time'], $latest) > 0) {
                $latest = $record['time'];
            }
        }
        // Measure the writer's exact format without promising that a write
        // would also have permission or acquire the journal lock.
        $remaining = self::JOURNAL_BYTES - $snapshot['bytes'];
        $sizes = [];
        foreach (['application', 'database', 'type'] as $category) {
            $sizes[] = strlen(self::line(str_repeat('0', 24), '2000-01-01T00:00:00Z', $category));
        }
        $nearCapacity = $snapshot['bytes'] * 10 >= self::JOURNAL_BYTES * 9;
        $capacityState = match (true) {
            $remaining < min($sizes) => 'full',
            $remaining < max($sizes) => 'limited',
            $nearCapacity => 'near',
            default => 'room',
        };
        return [
            'status' => 'available',
            'counts' => $counts,
            'recentCounts' => $recentCounts,
            'dailyCounts' => $latest === null ? [] : array_values($daily),
            'latest' => $latest,
            'nearCapacity' => $nearCapacity,
            'capacityState' => $capacityState,
            'futureCount' => $futureCount,
        ];
    }

    /**
     * @return array{bytes:int,records:array<string,array{reference:string,time:string,category:'application'|'database'|'type'}>}|null
     */
    private function readSnapshot(): ?array
    {
        $handle = null;
        try {
            $directory = $this->privateDirectory();
            if ($directory === null) {
                return null;
            }
            $file = $directory . '/requests.jsonl';
            clearstatcache(true, $file);
            $before = @lstat($file);
            if ($before === false || ($before['mode'] & 0170000) !== self::REGULAR_FILE
                || ($before['mode'] & 0077) !== 0 || $before['nlink'] !== 1) {
                return null;
            }
            $handle = @fopen($file, 'rb');
            if ($handle === false || !@flock($handle, LOCK_SH | LOCK_NB)) {
                return null;
            }
            $open = @fstat($handle);
            if ($open === false || ($open['mode'] & 0170000) !== self::REGULAR_FILE
                || ($open['mode'] & 0077) !== 0 || $open['nlink'] !== 1
                || $open['dev'] !== $before['dev'] || $open['ino'] !== $before['ino']
                || $open['size'] < 0 || $open['size'] > self::JOURNAL_BYTES) {
                return null;
            }
            $snapshot = @stream_get_contents($handle, self::JOURNAL_BYTES + 1);
            if (!is_string($snapshot) || strlen($snapshot) !== $open['size']
                || ($snapshot !== '' && !str_ends_with($snapshot, "\n"))) {
                return null;
            }
            $records = [];
            foreach (explode("\n", substr($snapshot, 0, -1)) as $line) {
                if ($line === '' && $snapshot === '') {
                    break;
                }
                if (strlen($line) > 384) {
                    return null;
                }
                $row = json_decode($line, true, 4, JSON_THROW_ON_ERROR);
                if (!is_array($row) || count($row) !== 5 || ($row['version'] ?? null) !== 1
                    || ($row['source'] ?? null) !== 'platform_request') {
                    return null;
                }
                $id = $row['reference'] ?? null;
                $time = $row['time'] ?? null;
                $category = $row['category'] ?? null;
                if (!is_string($id) || preg_match('/\A[a-f0-9]{24}\z/D', $id) !== 1
                    || !is_string($time) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/D', $time) !== 1
                    || SavedTimestamp::parse($time) === null
                    || ($category !== 'application' && $category !== 'database' && $category !== 'type')) {
                    return null;
                }
                if (isset($records[$id])) {
                    return null;
                }
                $records[$id] = ['reference' => $id, 'time' => $time, 'category' => $category];
            }
            if (!$this->currentJournal($handle, $directory, $open, $open['size'])) {
                return null;
            }
            return ['bytes' => $open['size'], 'records' => $records];
        } catch (Throwable) {
            return null;
        } finally {
            if (is_resource($handle)) {
                @fclose($handle);
            }
        }
    }

    /**
     * @param resource $handle
     * @param array<mixed> $opened
     */
    private function currentJournal($handle, string $directory, array $opened, int $size): bool
    {
        $file = $directory . '/requests.jsonl';
        clearstatcache(true);
        $entry = $this->privateDirectory() === $directory ? @lstat($file) : false;
        $held = @fstat($handle);
        return $entry !== false && $held !== false
            && ($entry['mode'] & 0170000) === self::REGULAR_FILE
            && ($entry['mode'] & 0077) === 0 && $entry['nlink'] === 1
            && $entry['dev'] === $opened['dev'] && $entry['ino'] === $opened['ino']
            && $held['dev'] === $entry['dev'] && $held['ino'] === $entry['ino']
            && $entry['size'] === $size && $held['size'] === $size;
    }

    private function privateDirectory(): ?string
    {
        if ($this->root === '') {
            return null;
        }
        $storage = $this->root . '/storage';
        $public = realpath($this->root . '/public');
        $candidate = $storage . '/platform-diagnostics';
        $directory = realpath($candidate);
        $parent = realpath($storage);
        if ($public === false || $directory === false || $parent === false
            || $directory !== $parent . '/platform-diagnostics'
            || $directory === $public || str_starts_with($directory, $public . DIRECTORY_SEPARATOR)
            || $public === $parent || str_starts_with($public, $directory . DIRECTORY_SEPARATOR)
            || is_link($candidate) || !is_dir($directory)) {
            return null;
        }
        $permissions = @fileperms($directory);
        return $permissions !== false && ($permissions & 0077) === 0 ? $directory : null;
    }
}
