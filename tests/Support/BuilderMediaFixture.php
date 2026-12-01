<?php

declare(strict_types=1);

use Tests\Support\BuilderSocialLinksFixture;

require_once __DIR__ . '/BuilderSocialLinksFixture.php';

function with_builder_media_fixture(callable $test): void
{
    $fixture = new BuilderSocialLinksFixture();
    try {
        $pdo = $fixture->application()->db()->pdo();
        foreach (['original_name TEXT', 'stored_name TEXT', 'mime_type TEXT', 'size_bytes INTEGER', 'public_path TEXT', 'alt_text TEXT', 'created_at TEXT', 'updated_at TEXT'] as $column) {
            $pdo->exec('ALTER TABLE website_assets ADD COLUMN ' . $column);
        }
        $test($fixture);
    } finally {
        $fixture->cleanup();
    }
}

function upload_builder_media_fixture(BuilderSocialLinksFixture $fixture, string $description): string
{
    // Seed an already uploaded image for renderer/alternative-text tests.
    // Actual multipart upload and failure cleanup are exercised by MediaWorkspaceTest.
    $directory = $fixture->root . '/uploads/service-10';
    if (!is_dir($directory)) { mkdir($directory, 0700, true); }
    $stored = bin2hex(random_bytes(12)) . '.png';
    $file = $directory . '/' . $stored;
    file_put_contents($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=', true));
    $path = '/uploads/service-10/' . $stored;
    $query = $fixture->application()->db()->pdo()->prepare('INSERT INTO website_assets (website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text) VALUES(20,?,?,?,?,?,?)');
    $query->execute(['unrelated-filename.png',$stored,'image/png',filesize($file),$path,$description]);
    return $path;
}

/** Real DB/create/preview/publish with a seeded local synthetic image. */
function builder_media_outputs(BuilderSocialLinksFixture $fixture): array
{
    $description = 'A "quoted" & <authored> image';
    $uploaded = upload_builder_media_fixture($fixture, $description);
    $app = $fixture->application();
    $insert = $app->db()->pdo()->prepare('INSERT INTO website_assets (website_id, public_path, alt_text) VALUES (:website, :path, :alt)');
    $insert->execute(['website' => 20, 'path' => '/uploads/service-10/legacy.png', 'alt' => 'Existing authored description.']);
    $insert->execute(['website' => 20, 'path' => '/uploads/service-10/decorative.png', 'alt' => null]);
    $insert->execute(['website' => 999, 'path' => '/uploads/service-10/legacy.png', 'alt' => 'FOREIGN-ALT']);
    $pageId = $app->builder()->createPage(1, 10, ['title' => 'Media descriptions', 'slug' => '/media-descriptions',
        'hero_heading' => 'Authored hero', 'hero_body' => 'Meaningful authored page body.', 'hero_image_url' => $uploaded,
        'gallery_images' => implode("\n", [$uploaded, '/uploads/service-10/legacy.png', '/uploads/service-10/decorative.png', 'https://other.example.test/uploads/service-10/legacy.png'])], null);
    $preview = $app->builder()->previewHtml(1, 10, $pageId);
    test_assert_true(!is_file($fixture->root . '/published/media-descriptions/index.html'));
    $app->builder()->publishWebsite(1, 10, null);
    return ['page_id' => $pageId, 'uploaded' => $uploaded, 'description' => $description,
        'preview' => $preview, 'published' => $fixture->publishedHtml('media-descriptions/index.html')];
}
