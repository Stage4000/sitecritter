<?php

declare(strict_types=1);

use App\Services\SavedMailboxMetadata;

return [
    'Metadata projection publishes a complete new snapshot without changing what an active reader sees' => static function (): void {
        $directory = sys_get_temp_dir().'/sc-mailbox-meta-'.bin2hex(random_bytes(10));
        mkdir($directory, 0700);
        $path = $directory.'/mailbox.json';
        $reader = null;
        try {
            SavedMailboxMetadata::publish(sys_get_temp_dir(), $directory, ['status'=>'suspended','display_name'=>'Existing inbox']);
            test_assert_same(0640, fileperms($path) & 0777);
            chmod($path, 0600);
            $reader = fopen($path, 'rb');
            test_assert_true(is_resource($reader));
            SavedMailboxMetadata::publish(sys_get_temp_dir(), $directory, ['status'=>'active','display_name'=>'Routed inbox','quota_mb'=>1024]);
            test_assert_same(['status'=>'suspended','display_name'=>'Existing inbox'],
                json_decode(stream_get_contents($reader), true, 8, JSON_THROW_ON_ERROR));
            test_assert_same(['status'=>'active','display_name'=>'Routed inbox','quota_mb'=>1024],
                json_decode(file_get_contents($path), true, 8, JSON_THROW_ON_ERROR));
            clearstatcache(true, $path);
            test_assert_same(0600, fileperms($path) & 0777);
            test_assert_same([], glob($directory.'/.mailbox-state-*'));
        } finally {
            if (is_resource($reader)) { fclose($reader); }
            if (is_file($path)) { unlink($path); }
            rmdir($directory);
        }
    },
    'An unstageable update preserves the last valid metadata bytes' => static function (): void {
        $directory = sys_get_temp_dir().'/sc-mailbox-meta-'.bin2hex(random_bytes(10));
        mkdir($directory, 0700);
        $path = $directory.'/mailbox.json';
        try {
            SavedMailboxMetadata::publish(sys_get_temp_dir(), $directory, ['status'=>'suspended']);
            $old = file_get_contents($path);
            test_assert_throws(static fn () => SavedMailboxMetadata::publish(sys_get_temp_dir(), $directory, ['display_name'=>"\xff"]), JsonException::class);
            test_assert_same($old, file_get_contents($path));
            test_assert_same([], glob($directory.'/.mailbox-state-*'));
        } finally {
            if (is_file($path)) { unlink($path); }
            rmdir($directory);
        }
    },
    'Metadata publication rejects a sibling with a matching root prefix' => static function (): void {
        $root = sys_get_temp_dir().'/sc-mail-root-'.bin2hex(random_bytes(10));
        $sibling = $root.'-sibling';
        mkdir($root, 0700);
        mkdir($sibling, 0700);
        try {
            test_assert_throws(static fn () => SavedMailboxMetadata::publish($root, $sibling, ['status'=>'active']),
                RuntimeException::class, 'unavailable');
            test_assert_same([], glob($sibling.'/*'));
        } finally {
            rmdir($sibling);
            rmdir($root);
        }
    },
    'Metadata publication rejects colon-bearing local path components before staging' => static function (): void {
        $root = sys_get_temp_dir().'/sc-mail-root-'.bin2hex(random_bytes(10));
        $directory = $root.'/mailbox:state';
        mkdir($root, 0700);
        mkdir($directory, 0700);
        try {
            test_assert_throws(static fn () => SavedMailboxMetadata::publish($root, $directory, ['status'=>'active']),
                RuntimeException::class, 'unavailable');
            test_assert_same(['.', '..'], scandir($directory));
        } finally {
            rmdir($directory);
            rmdir($root);
        }
    },
    'Metadata publication does not create a missing mailbox directory' => static function (): void {
        $directory = sys_get_temp_dir().'/sc-mailbox-meta-'.bin2hex(random_bytes(10));
        test_assert_throws(static fn () => SavedMailboxMetadata::publish(sys_get_temp_dir(), $directory,['status'=>'active']), RuntimeException::class, 'unavailable');
        test_assert_same(false, file_exists($directory));
    },
];
