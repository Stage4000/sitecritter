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
    $file = $fixture->root . '/upload-' . bin2hex(random_bytes(4)) . '.png';
    file_put_contents($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=', true));
    $app = $fixture->application();
    $id = $app->builder()->uploadAsset(1, 10, ['error' => UPLOAD_ERR_OK, 'name' => 'unrelated-filename.png', 'tmp_name' => $file,
        'type' => 'image/png', 'size' => filesize($file)], $description, null);
    $query = $app->db()->pdo()->prepare('SELECT public_path FROM website_assets WHERE id = :id');
    $query->execute(['id' => $id]);
    return (string) $query->fetchColumn();
}

/** Real upload/DB/create/preview/publish, with only local synthetic image bytes. */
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
