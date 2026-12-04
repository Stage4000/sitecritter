<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/ForumPublicationFixture.php';

/** Actual owner and anonymous routes on a disposable SQL publication, with no live account or provider. */
function screenshot_forum_publication_screens(): array
{
    $fixture = new \Tests\Support\ForumPublicationFixture();
    $document = static function (array $response, string $label): string {
        if ($response[0] !== 200) {
            throw new RuntimeException('Synthetic Forum screen unavailable: ' . $label . ' (' . $response[0] . ').');
        }
        return $response[2];
    };
    try {
        $owner = '/services/10/forum/publication';
        $choose = $document($fixture->dispatch('GET', $owner), 'choose');
        $review = $document($fixture->dispatch('POST', $owner, [
            '_csrf' => csrf_token(), 'action' => 'review', 'expected_revision' => '0',
            'selected' => [], 'visible' => ['100'], 'checked' => ['100'],
        ]), 'review');
        $prepared = $fixture->service()->reviewRead(1, 10, 1, [100], 0);
        $preview = $document($fixture->dispatch('GET', $owner . '/preview', [], [
            'selected' => ['100'], 'expected_revision' => '0', 'fingerprint' => $prepared['fingerprint'],
        ]), 'preview');
        $published = $fixture->dispatch('POST', $owner, [
            '_csrf' => csrf_token(), 'action' => 'publish', 'selected' => ['100'],
            'expected_revision' => '0', 'fingerprint' => $prepared['fingerprint'], 'confirm_publish' => '1',
        ]);
        if (!in_array($published[0], [302, 303], true)) {
            throw new RuntimeException('Synthetic Forum publication was not confirmed.');
        }
        $key = $prepared['publication']['key'];
        $fixture->actor = null;
        $routes = [
            '/services/{id}/forum/publication' => ['html' => $choose, 'role' => 'customer', 'view' => 'customer/forum-publication'],
            '/services/{id}/forum/publication/preview' => ['html' => $preview, 'role' => 'customer'],
            '/community/{publicationKey}' => ['html' => $document($fixture->dispatch('GET', '/community/' . $key), 'public index'), 'role' => 'public'],
            '/community/{publicationKey}/categories/{categoryId}' => ['html' => $document($fixture->dispatch('GET', '/community/' . $key . '/categories/30'), 'public category'), 'role' => 'public'],
            '/community/{publicationKey}/threads/{threadId}' => ['html' => $document($fixture->dispatch('GET', '/community/' . $key . '/threads/100'), 'public thread'), 'role' => 'public'],
        ];
        return ['routes' => $routes, 'review' => $review];
    } finally {
        $fixture->close();
    }
}
