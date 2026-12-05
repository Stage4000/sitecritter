<?php

declare(strict_types=1);

use App\Services\BuilderReleaseAssets;
use Tests\Support\BlogReleaseMediaFixture;

require_once __DIR__ . '/BlogReleaseMediaFixture.php';

/** A real application-owned upload topology and a minimal valid single-page release. */
function builder_release_asset_snapshot(BlogReleaseMediaFixture $fixture, ?string $source = null, ?array $assets = null): array
{
    $source ??= '/uploads/service-10/photo.png';
    $assets ??= [['website_id' => 20, 'public_path' => $source]];
    return (new BuilderReleaseAssets($fixture->app))->snapshot([
        'id' => '',
        'manifestJson' => json_encode(['format' => 1, 'site' => ['website_id' => 20, 'service_id' => 10, 'customer_id' => 1],
            'pages' => [['page_id' => 1, 'revision_id' => 1, 'path' => '/']], 'redirects' => [], 'files' => []], JSON_THROW_ON_ERROR),
        'files' => ['index.html' => '<!doctype html><html><body><img src="' . htmlspecialchars($source, ENT_QUOTES, 'UTF-8') . '" alt="Synthetic image"></body></html>'],
    ], ['service' => ['id' => 10], 'website' => ['id' => 20, 'assets' => $assets]]);
}
