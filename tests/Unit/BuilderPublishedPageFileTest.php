<?php

declare(strict_types=1);

use App\Services\BuilderPublishedPageFile;

return [
    'Atomic Builder output keeps open readers on the old complete file until their next request' => static function (): void {
        $site = sys_get_temp_dir() . '/sc-builder-file-' . bin2hex(random_bytes(10));
        mkdir($site, 0700);
        $child = $site . '/about';
        mkdir($child, 0700);
        $path = $child . '/index.html';
        $reader = null;
        try {
            file_put_contents($path, str_repeat('old', 10_000));
            chmod($path, 0640);
            $reader = fopen($path, 'rb');
            test_assert_true(is_resource($reader));
            $before = fileinode($path);
            BuilderPublishedPageFile::write($site, $child, str_repeat('new', 14_000));
            clearstatcache(true, $path);
            test_assert_true($before !== fileinode($path));
            test_assert_same(0640, fileperms($path) & 0777);
            test_assert_same(str_repeat('old', 10_000), stream_get_contents($reader));
            test_assert_same(str_repeat('new', 14_000), file_get_contents($path));
            test_assert_same([], glob($child . '/.sitecritter-page-*'));
        } finally {
            if (is_resource($reader)) { fclose($reader); }
            @unlink($path);
            rmdir($child);
            rmdir($site);
        }
    },
    'Builder output creates a regular public index at the site root with the installation umask' => static function (): void {
        $site = sys_get_temp_dir() . '/sc-builder-file-' . bin2hex(random_bytes(10));
        mkdir($site, 0700);
        $path = $site . '/index.html';
        try {
            BuilderPublishedPageFile::write($site, $site, 'new homepage');
            test_assert_same('new homepage', file_get_contents($path));
            test_assert_same(0666 & ~umask(), fileperms($path) & 0777);
        } finally {
            @unlink($path);
            rmdir($site);
        }
    },
    'Builder output refuses an unrelated directory or a non-file without replacing saved content' => static function (): void {
        $site = sys_get_temp_dir() . '/sc-builder-file-' . bin2hex(random_bytes(10));
        $other = $site . '-neighbor';
        mkdir($site, 0700);
        mkdir($other, 0700);
        $untouched = $other . '/index.html';
        file_put_contents($untouched, 'another site');
        mkdir($site . '/index.html', 0700);
        try {
            test_assert_throws(static fn () => BuilderPublishedPageFile::write($site, $other, 'new'),
                RuntimeException::class, 'outside its Builder site');
            test_assert_throws(static fn () => BuilderPublishedPageFile::write($site, $site, 'new'),
                RuntimeException::class, 'regular file');
            test_assert_same('another site', file_get_contents($untouched));
            test_assert_true(is_dir($site . '/index.html'));
            test_assert_same([], glob($site . '/.sitecritter-page-*'));
        } finally {
            @unlink($untouched);
            rmdir($other);
            rmdir($site . '/index.html');
            rmdir($site);
        }
    },
    'Builder output uses local directories without wrapper delimiters before staging' => static function (): void {
        $site = sys_get_temp_dir() . '/sc-builder-file-' . bin2hex(random_bytes(10));
        $dir = $site . '/about:history';
        mkdir($dir, 0700, true);
        try {
            test_assert_throws(static fn () => BuilderPublishedPageFile::write($site, $dir, 'page'), RuntimeException::class, 'local Builder directory');
            test_assert_same([], glob($dir . '/.sitecritter-page-*'));
            test_assert_true(!file_exists($dir . '/index.html'));
        } finally {
            rmdir($dir);
            rmdir($site);
        }
    },
    'Builder output creates and reuses validated nested page directories' => static function (): void {
        $site = sys_get_temp_dir() . '/sc-builder-file-' . bin2hex(random_bytes(10));
        mkdir($site, 0700);
        $child = $site . '/company/team';
        try {
            BuilderPublishedPageFile::writeForSlug($site, '/company/team', 'team');
            BuilderPublishedPageFile::writeForSlug($site, '/company/team', 'updated');
            BuilderPublishedPageFile::writeForSlug($site, '/', 'home');
            test_assert_same('updated', file_get_contents($child . '/index.html'));
            test_assert_same('home', file_get_contents($site . '/index.html'));
        } finally {
            @unlink($site . '/index.html');
            @unlink($child . '/index.html');
            @rmdir($child);
            @rmdir($site . '/company');
            rmdir($site);
        }
    },
    'Builder output refuses invalid page addresses and non-directory path components' => static function (): void {
        $site = sys_get_temp_dir() . '/sc-builder-file-' . bin2hex(random_bytes(10));
        mkdir($site, 0700);
        file_put_contents($site . '/company', 'existing');
        try {
            test_assert_throws(static fn () => BuilderPublishedPageFile::writeForSlug($site, '/new//page', 'page'),
                RuntimeException::class, 'canonical Builder page address');
            test_assert_throws(static fn () => BuilderPublishedPageFile::writeForSlug($site, '/company/team', 'page'),
                RuntimeException::class, 'real directory');
            test_assert_true(!is_dir($site . '/new'));
            test_assert_same('existing', file_get_contents($site . '/company'));
        } finally {
            unlink($site . '/company');
            rmdir($site);
        }
    },
];
