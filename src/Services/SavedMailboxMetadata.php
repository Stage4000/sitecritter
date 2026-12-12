<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Disk projection of already authorized mailbox settings, not authentication authority. */
final class SavedMailboxMetadata
{
    /** @param array<mixed> $fields */
    public static function publish(string $root, string $directory, array $fields): void
    {
        $dir = self::confirmedDirectory($root, $directory);
        $directory = $dir['path'];
        $destination = $directory . '/mailbox.json';
        $encoded = json_encode($fields, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $temporary = $directory . '/.mailbox-state-' . bin2hex(random_bytes(12));
        $mode = self::replacementMode($destination);
        $writer = @fopen($temporary, 'x+b');
        if ($writer === false) {
            throw new RuntimeException('The mailbox metadata update could not be staged.');
        }
        try {
            // Do not make a partially written metadata file readable at its public name.
            if (!@chmod($temporary, 0600) || @fwrite($writer, $encoded) !== strlen($encoded)
                || !@fflush($writer) || !@fsync($writer)) {
                throw new RuntimeException('The complete mailbox metadata update could not be staged.');
            }
            $namedDirectory = self::confirmedDirectory($root, $directory);
            if ($namedDirectory !== $dir || self::replacementMode($destination) !== $mode
                || !@chmod($temporary, $mode) || !@rename($temporary, $destination)) {
                throw new RuntimeException('The mailbox metadata update could not be published safely.');
            }
        } finally {
            fclose($writer);
            @unlink($temporary);
        }
    }

    /**
     * Return only an existing canonical local descendant of the configured mail root.
     * @return array{path:string,device:int,inode:int}
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private static function confirmedDirectory(string $root, string $directory): array
    {
        $root = rtrim($root, '/');
        if ($root === '' || !str_starts_with($root, '/') || realpath($root) !== $root
            || !str_starts_with($directory, $root . '/')
            || str_contains($directory, ':')
            || preg_match('~[\x00-\x1F\x7F\\\\]~', $directory) !== 0) {
            throw new RuntimeException('The saved mailbox directory is unavailable.');
        }
        clearstatcache(true, $directory);
        $entry = @lstat($directory);
        if ($entry === false || ($entry['mode'] & 0170000) !== 0040000 || realpath($directory) !== $directory) {
            throw new RuntimeException('The saved mailbox directory is unavailable.');
        }
        return ['path'=>$directory,'device'=>$entry['dev'],'inode'=>$entry['ino']];
    }

    private static function replacementMode(string $destination): int
    {
        clearstatcache(true, $destination);
        $entry = @lstat($destination);
        if ($entry === false) { return 0640; }
        if (($entry['mode'] & 0170000) !== 0100000 || $entry['nlink'] !== 1) {
            throw new RuntimeException('The saved mailbox metadata is not a replaceable regular file.');
        }
        // Do not expand old permissions or confer execute/write permissions.
        return $entry['mode'] & 0644;
    }
}
