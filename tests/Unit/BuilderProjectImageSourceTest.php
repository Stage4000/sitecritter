<?php

declare(strict_types=1);

use App\Services\WebsiteMedia;

require_once dirname(__DIR__) . '/Support/WebsiteMediaFixture.php';

/** @return array{path:string,disk:string,bytes:string} */
function seed_builder_project_native_image(WebsiteMediaFixture $fixture, int $site, int $service, string $stored): array
{
    $directory = $fixture->root . '/uploads/service-' . $service;
    if (!is_dir($directory)) { test_assert_true(mkdir($directory, 0700, true)); }
    $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=', true);
    test_assert_true(is_string($bytes));
    $disk = $directory . '/' . $stored;
    file_put_contents($disk, $bytes);
    $path = '/uploads/service-' . $service . '/' . $stored;
    $fixture->source->db()->pdo()->prepare("INSERT INTO website_assets(website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text,created_at,updated_at)
        VALUES(?,?,?,'image/png',?,?,?,NOW(),NOW())")
        ->execute([$site,'Synthetic private source label.png',$stored,strlen($bytes),$path,'Saved description']);
    return ['path'=>$path,'disk'=>$disk,'bytes'=>$bytes];
}

return [
    'Native project image inspection returns current owned binary only and never writes' => static function (): void {
        $fixture = new WebsiteMediaFixture(getenv('SITECRITTER_MEDIA_MYSQL') === '1');
        try {
            $mine = seed_builder_project_native_image($fixture, 20, 10, str_repeat('a',40).'.png');
            $sameAccount = seed_builder_project_native_image($fixture, 21, 11, str_repeat('b',40).'.png');
            $foreign = seed_builder_project_native_image($fixture, 22, 12, str_repeat('c',40).'.png');
            $media = new WebsiteMedia($fixture->source);
            $before = $fixture->state();
            test_assert_same(['status'=>'available','bytes'=>$mine['bytes'],'mime'=>'image/png'],
                $media->originalProjectImage(1,10,7,$mine['path']));
            foreach ([$sameAccount['path'],$foreign['path'],'https://example.test/a.png','//example.test/a.png',
                '/uploads/service-10/legacy.png',$mine['path'].'?v=1','/assets/builder-demos/studio-hero-thumb.webp'] as $path) {
                test_assert_same(['status'=>'unsupported'],$media->originalProjectImage(1,10,7,$path));
            }
            test_assert_throws(static fn () => $media->originalProjectImage(2,10,8,$mine['path']),DomainException::class);
            test_assert_throws(static fn () => $media->originalProjectImage(1,10,9,$mine['path']),DomainException::class);
            test_assert_throws(static fn () => $media->originalProjectImage(1,12,7,$foreign['path']),DomainException::class);
            test_assert_same($before,$fixture->state());
            test_assert_true(!$fixture->source->db()->pdo()->inTransaction());
        } finally { $fixture->cleanup(); }
    },
    'Native project source fails closed on unbound missing ambiguous or corrupted media' => static function (): void {
        $fixture = new WebsiteMediaFixture(getenv('SITECRITTER_MEDIA_MYSQL') === '1');
        try {
            $media = new WebsiteMedia($fixture->source);
            $mine = seed_builder_project_native_image($fixture, 20, 10, str_repeat('d',40).'.png');
            $orphan = '/uploads/service-10/'.str_repeat('e',40).'.png';
            file_put_contents($fixture->root.$orphan,$mine['bytes']);
            test_assert_same(['status'=>'unavailable'],$media->originalProjectImage(1,10,7,$orphan));

            $pdo = $fixture->source->db()->pdo();
            $pdo->prepare("UPDATE website_assets SET mime_type='image/gif' WHERE public_path=?")->execute([$mine['path']]);
            test_assert_same(['status'=>'unavailable'],$media->originalProjectImage(1,10,7,$mine['path']));
            $pdo->prepare("UPDATE website_assets SET mime_type='image/png',size_bytes=size_bytes+1 WHERE public_path=?")->execute([$mine['path']]);
            test_assert_same(['status'=>'unavailable'],$media->originalProjectImage(1,10,7,$mine['path']));
            $pdo->prepare('UPDATE website_assets SET size_bytes=size_bytes-1 WHERE public_path=?')->execute([$mine['path']]);
            file_put_contents($mine['disk'],str_repeat('x',strlen($mine['bytes'])));
            test_assert_same(['status'=>'unavailable'],$media->originalProjectImage(1,10,7,$mine['path']));
            unlink($mine['disk']);
            test_assert_same(['status'=>'unavailable'],$media->originalProjectImage(1,10,7,$mine['path']));
            test_assert_true(symlink($fixture->root.$orphan,$mine['disk']));
            test_assert_same(['status'=>'unavailable'],$media->originalProjectImage(1,10,7,$mine['path']));
            unlink($mine['disk']);
            seed_builder_project_native_image($fixture, 20, 10, basename($mine['disk']));
            $before = $fixture->state();
            test_assert_same(['status'=>'unavailable'],$media->originalProjectImage(1,10,7,$mine['path']));
            test_assert_same($before,$fixture->state());
        } finally { $fixture->cleanup(); }
    },
    'Native project image inspection rechecks revoked authority and unenrolled site' => static function (): void {
        $fixture = new WebsiteMediaFixture(getenv('SITECRITTER_MEDIA_MYSQL') === '1');
        try {
            $media = new WebsiteMedia($fixture->source);
            $mine = seed_builder_project_native_image($fixture, 20, 10, str_repeat('f',40).'.png');
            $pdo = $fixture->source->db()->pdo();
            $pdo->exec('UPDATE users SET is_active=0 WHERE id=7');
            test_assert_throws(static fn () => $media->originalProjectImage(1,10,7,$mine['path']),DomainException::class);
            test_assert_true(!$pdo->inTransaction());
            $pdo->exec('UPDATE users SET is_active=1 WHERE id=7');
            $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
            test_assert_throws(static fn () => $media->originalProjectImage(1,10,7,$mine['path']),DomainException::class);
            test_assert_true(!$pdo->inTransaction());
        } finally { $fixture->cleanup(); }
    },
];
