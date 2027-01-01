<?php

declare(strict_types=1);

use App\Services\WebsiteImageStorageAllowance;
use App\Services\WebsiteMedia;

require_once dirname(__DIR__) . '/Support/WebsiteMediaFixture.php';

return [
    'Library and private images consume one same-site allowance at the exact byte boundary' => static function (): void {
        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE website_assets(website_id INTEGER, size_bytes INTEGER);
            INSERT INTO website_assets VALUES(1,1073741815),(2,1073741824);
            CREATE TABLE website_builder_project_media(website_id INTEGER, body BLOB);
            INSERT INTO website_builder_project_media VALUES(1,zeroblob(8)),(2,zeroblob(50))');
        test_assert_throws(fn () => WebsiteImageStorageAllowance::snapshot($db, 1, 1), RuntimeException::class);
        $db->beginTransaction();
        try {
            $space = WebsiteImageStorageAllowance::snapshot($db, 1, '1');
            test_assert_same([1073741824, 1073741815, 8, 1], [$space->capacity, $space->library, $space->projects, $space->remaining()]);
            WebsiteImageStorageAllowance::assertRoom($db, 1, 1, 1, true);
            test_assert_throws(fn () => WebsiteImageStorageAllowance::assertRoom($db, 1, 1, 2), DomainException::class, 'remaining');
            $db->exec('INSERT INTO website_assets VALUES(1,1)');
            test_assert_same(0, WebsiteImageStorageAllowance::snapshot($db, 1, 1)->remaining());
            WebsiteImageStorageAllowance::assertRoom($db, 1, 1, 0);
            test_assert_throws(fn () => WebsiteImageStorageAllowance::assertRoom($db, 1, 1, 1), DomainException::class, 'full');
            test_assert_throws(fn () => WebsiteImageStorageAllowance::assertRoom($db, 1, 0, 0), DomainException::class, 'full');
            test_assert_throws(fn () => WebsiteImageStorageAllowance::assertRoom($db, 1, 1, -1), RuntimeException::class);
            foreach ([null, 'unknown', -1, PHP_INT_MAX] as $invalid) {
                test_assert_throws(fn () => WebsiteImageStorageAllowance::snapshot($db, 1, $invalid), RuntimeException::class);
            }
        } finally {
            $db->rollBack();
        }
    },
    'Only a direct authorized Media visit requests a storage snapshot and it never takes over a caller transaction' => static function (): void {
        $prior = $_SESSION ?? [];
        $_SESSION = [];
        $fixture = new WebsiteMediaFixture();
        try {
            $db = $fixture->source->db()->pdo();
            $media = new WebsiteMedia($fixture->source);
            $read = static fn () => $media->workspace(1, 10, 7, includeStorage: true);
            test_assert_same(null, $media->workspace(1, 10, 7)['imageStorage']);
            test_assert_true($read()['imageStorage'] instanceof WebsiteImageStorageAllowance);
            foreach (['customer_support_session', 'admin_customer_preview'] as $key) {
                $_SESSION[$key] = ['id' => 1];
                test_assert_same(false, $read()['showImageStorage']);
                test_assert_same(null, $read()['imageStorage']);
                unset($_SESSION[$key]);
            }
            test_assert_throws(fn () => $media->workspace(2, 10, 8, includeStorage: true), DomainException::class);
            test_assert_same(false, $db->inTransaction());
            $db->beginTransaction();
            test_assert_throws($read, RuntimeException::class);
            test_assert_true($db->inTransaction());
            $db->rollBack();
        } finally {
            $_SESSION = $prior;
            $fixture->cleanup();
        }
    },
];
