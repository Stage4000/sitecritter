<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreCatalogPublicationFixture.php';

/** @return array<mixed> Actual controllers on disposable SQL/uploads; never live accounts or catalog data. */
function screenshot_store_catalog_screens(): array
{
    $fixture = new Tests\Support\StoreCatalogPublicationFixture();
    try {
        $base = '/services/10/store/publication';
        $render = static function (string $path, array $query = [], int $status = 200) use ($fixture): string {
            [$actual, , $html] = $fixture->dispatch('GET', $path, [], $query);
            if ($actual !== $status || strlen($html) < 100) { throw new RuntimeException('The synthetic catalog page did not render.'); }
            return $html;
        };
        $chooser = $render($base);
        $missingBuilderLink = $render($base, ['for' => 'builder-link']);
        $ids = [100, 101, 102];
        [$status, , $reviewHtml] = $fixture->dispatch('POST', $base,
            ['_csrf' => csrf_token(), 'action' => 'review', 'selected' => $ids, 'visible' => $ids, 'checked' => $ids, 'expected_revision' => '0']);
        if ($status !== 200) { throw new RuntimeException('The synthetic catalog review did not render.'); }
        $review = $fixture->service()->reviewRead(1, 10, 1, $ids, 0);
        $query = ['selected' => $ids, 'expected_revision' => 0, 'fingerprint' => $review['fingerprint'], 'selection_q' => ''];
        $preview = $render($base . '/preview', $query);
        $previewProduct = $render($base . '/preview', $query + ['screen' => 'product', 'item' => 100]);
        $photo = $review['snapshot']['products'][0]['photo'];
        if (!is_array($photo)) { throw new RuntimeException('The synthetic catalog must include its approved photo.'); }
        $privatePath = $base . '/preview/media/' . $photo['sha256'] . '.' . $photo['extension'];
        [$status, $headers, $bytes] = $fixture->dispatch('GET', $privatePath, [], $query);
        if ($status !== 200 || hash('sha256', $bytes) !== $photo['sha256']) { throw new RuntimeException('The synthetic private catalog photo did not match.'); }
        $mime = $headers['Content-Type'];
        $unavailable = $render('/services/999999/store/publication', [], 404);
        [$status] = $fixture->dispatch('POST', $base, ['_csrf' => csrf_token(), 'action' => 'publish', 'selected' => $ids,
            'expected_revision' => '0', 'fingerprint' => $review['fingerprint'], 'confirm_publish' => '1']);
        if ($status !== 303) { throw new RuntimeException('The synthetic catalog was not explicitly published.'); }
        $publishedChooser = $render($base);
        $approvedBuilderLink = $render($base, ['for' => 'builder-link']);
        $fixture->actor = null;
        $publicPath = App\Services\StoreCatalogUrls::path($review['publication']['key']);
        $index = $render($publicPath);
        $product = $render($publicPath . '/products/100');
        $storeList = $render($publicPath . '/list', ['version'=>'1', 'qty'=>[100=>'2',101=>'1'], 'choice'=>[100=>'200']]);
        if (!str_contains($storeList, 'Your merchandise estimate')) { throw new RuntimeException('The synthetic shopping list did not render.'); }
        $publicImagePath = App\Services\StoreCatalogUrls::mediaPath($review['publication']['key'], $photo['sha256'], $photo['extension']);
        [$status, $publicHeaders, $publicBytes] = $fixture->dispatch('GET', $publicImagePath);
        if ($status !== 200 || $publicBytes !== $bytes || $publicHeaders['Content-Type'] !== $mime) {
            throw new RuntimeException('The synthetic visitor catalog photo did not match the approved bytes.');
        }
        return ['routes' => [
            '/services/{id}/store/publication' => ['html' => $chooser, 'view' => 'customer/store-catalog-publication', 'role' => 'customer'],
            '/services/{id}/store/publication/preview' => ['html' => $preview, 'role' => 'customer'],
            '/store/{publicationKey}' => ['html' => $index, 'role' => 'public'],
            '/store/{publicationKey}/list' => ['html' => $storeList, 'role' => 'public'],
            '/store/{publicationKey}/products/{productId}' => ['html' => $product, 'role' => 'public'],
        ], 'states' => [
            'builder-link-unavailable' => ['html' => $missingBuilderLink, 'view' => 'customer/builder-public-store-link', 'role' => 'customer'],
            'builder-link-approved' => ['html' => $approvedBuilderLink, 'view' => 'customer/builder-public-store-link', 'role' => 'customer'],
            'review' => ['html' => $reviewHtml, 'view' => 'customer/store-catalog-publication-review', 'role' => 'customer'],
            'unavailable' => ['html' => $unavailable, 'view' => 'customer/store-catalog-publication-unavailable', 'role' => 'customer'],
            'published' => ['html' => $publishedChooser, 'view' => 'customer/store-catalog-publication', 'role' => 'customer'],
            'private-product' => ['html' => $previewProduct, 'role' => 'customer'],
        ], 'images' => [
            ['path' => $privatePath . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986), 'bytes' => $bytes, 'mime' => $mime, 'sha256' => $photo['sha256'], 'extension' => $photo['extension']],
            ['path' => $publicImagePath, 'bytes' => $bytes, 'mime' => $mime, 'sha256' => $photo['sha256'], 'extension' => $photo['extension']],
        ]];
    } finally {
        $fixture->close();
    }
}
