<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use Tests\Support\BlogCheckedPublicationFixture;

require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/Support/BlogCheckedPublicationFixture.php';

$fixture = new BlogCheckedPublicationFixture();
$delivery = static function (BlogCheckedPublicationFixture $fixture): array {
    try {
        $builder = $fixture->builder->selectedDelivery(1, 10);
    } catch (RuntimeException|DomainException) {
        $builder = null;
    }
    try {
        $blog = $fixture->blog->selectedDelivery(1, 10);
    } catch (RuntimeException|DomainException) {
        $blog = null;
    }
    if ($blog !== null) {
        $manifest = json_decode($blog['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        if ($manifest['builder_release_id'] !== ($builder['artifact']['id'] ?? null)) {
            $blog = null;
        }
    }
    $files = ($builder['artifact']['files'] ?? []) + ($blog['files'] ?? []);
    return ['files' => (object) array_map('base64_encode', $files), 'redirects' => (object) ($builder['redirects'] ?? [])];
};
try {
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $result = match ($input['op']) {
            'draft' => $fixture->app->blog()->saveDraft(1, 10, $input['article'] ?? null,
                ['title' => $input['title'], 'body' => $input['body'], 'asset_id' => $input['asset'] ?? null], $input['revision'], 1),
            'prepare' => $fixture->blog->prepare(1, 10, 1, $input['article'], $input['revision']),
            'select' => $fixture->blog->select(1, 10, 1, $input['article'], $input['revision'], $input['generation'], $input['id']),
            'rollback' => $fixture->blog->rollback(1, 10, 1, $input['generation'], $input['id']),
            'image' => $fixture->setImage(base64_decode(BlogCheckedPublicationFixture::PNG) . 'changed image in the synthetic upload store'),
            'hold' => $fixture->pdo->exec('UPDATE services SET parent_hold_service_id=10 WHERE id=10'),
            'delivery' => $delivery($fixture),
            default => throw new RuntimeException('Invalid fixture operation.'),
        };
        echo json_encode(['value' => $result], JSON_THROW_ON_ERROR), "\n";
    }
} finally {
    $fixture->close();
}
